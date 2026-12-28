<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Project;
use App\Models\SurveyVisit;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\NotificationRuleService;
use App\Services\Notifications\RecipientResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Member Location & GPS Telemetry
 */
class LocationTelemetryController extends Controller
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
        private readonly NotificationRuleService $ruleService,
    ) {
    }

    /**
     * Report Location-Sharing Session Started / Stopped
     */
    public function trackingState(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:started,stopped'],
            'project_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $project = $this->resolveActiveProject($member, $validated['project_id'] ?? null);
        $eventKey = $validated['status'] === 'stopped' ? 'tracking_stopped' : 'tracking_started';

        if ($eventKey === 'tracking_started') {
            $targets = $this->recipients->resolveTaskOversightRecipients($project, null, $member);
        } else {
            $targets = $this->recipients->resolveSupervisors($project, null, $member);
            if ($project) {
                $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
                if (! empty($rules['escalate_critical_to_admin'])) {
                    $targets = $targets->merge($this->recipients->resolveAdmins($project, null, true, $member));
                }
            }
        }

        $this->dispatcher->dispatch(
            $eventKey,
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Field Duty',
                'company_id' => $project?->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
                'reason' => $validated['reason'] ?? null,
                'last_latitude' => $member->latitude,
                'last_longitude' => $member->longitude,
                'last_received_at' => $member->location_captured_at?->toIso8601String(),
            ],
            $member,
            [
                'dedupe_key' => "{$eventKey}:member:{$member->id}:" . now()->format('Y-m-d-H'),
                'cooldown_minutes' => 10,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "Tracking {$validated['status']} event recorded.",
        ]);
    }

    /**
     * Report Device Location Unavailable (Permission Denied / GPS Disabled)
     */
    public function locationStatus(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:unavailable,permission_denied,gps_disabled,restored'],
            'project_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($validated['status'] === 'restored') {
            return response()->json(['success' => true, 'message' => 'Location status restored.']);
        }

        $project = $this->resolveActiveProject($member, $validated['project_id'] ?? null);
        $targets = collect([$member]);

        if ($project) {
            $targets = $targets->merge($this->recipients->resolveSupervisors($project, null, $member));
        }

        $reasonText = $validated['reason'] ?? str_replace('_', ' ', $validated['status']);

        $this->dispatcher->dispatch(
            'location_unavailable',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Field Duty',
                'company_id' => $project?->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
                'reason' => $reasonText,
                'last_latitude' => $member->latitude,
                'last_longitude' => $member->longitude,
                'last_received_at' => $member->location_captured_at?->toIso8601String(),
            ],
            $member,
            [
                'allow_self' => true,
                'dedupe_key' => "location_unavailable:member:{$member->id}",
                'cooldown_minutes' => 15,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Location availability status recorded.',
        ]);
    }

    private function resolveActiveProject(Member $member, ?int $projectId): ?Project
    {
        if ($projectId) {
            return Project::query()->find($projectId);
        }

        $visitProjectId = SurveyVisit::query()
            ->where('checked_in_by_member_id', $member->id)
            ->whereNull('check_out_at')
            ->latest('id')
            ->value('project_id');

        return $visitProjectId ? Project::query()->find($visitProjectId) : null;
    }
}
