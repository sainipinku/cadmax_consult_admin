<?php

namespace App\Http\Controllers\Api\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\NotificationRule;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Notifications\NotificationRuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Construction Notification Rules
 */
class NotificationRuleApiController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        private readonly NotificationRuleService $ruleService,
        private readonly ConstructionAuthorizationService $authService,
    ) {
    }

    /**
     * Get Effective Notification Rules
     *
     * Returns effective company/project thresholds, cutoffs, geofence radius, and escalation rules.
     */
    public function show(Request $request): JsonResponse
    {
        $actor = $this->constructionActor();
        if (! $actor) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        $companyId = $this->resolveScopedCompanyId($actor, $projectId);

        if ($projectId !== null && ! $this->canAccessProject($actor, $projectId, $companyId)) {
            return response()->json(['success' => false, 'message' => 'Project not found or forbidden.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'company_id' => $companyId,
                'project_id' => $projectId,
                'effective' => $this->ruleService->resolveEffective($companyId, $projectId),
                'defaults' => NotificationRule::DEFAULTS,
                'company_rule' => $companyId
                    ? NotificationRule::query()->where('company_id', $companyId)->whereNull('project_id')->first()
                    : null,
                'project_rule' => $projectId
                    ? NotificationRule::query()->where('project_id', $projectId)->first()
                    : null,
            ],
        ]);
    }

    /**
     * Update Notification Rules
     *
     * Allows Admins/Supervisors to configure geofence radius, reporting cutoffs, delay thresholds, and escalations.
     */
    public function update(Request $request): JsonResponse
    {
        $actor = $this->constructionActor();
        if (! $actor) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        if (! $this->canManageRules($actor)) {
            return response()->json([
                'success' => false,
                'message' => 'Only Admins or SuperAdmins can update notification rules.',
            ], 403);
        }

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer', 'min:1'],
            'geofence_radius_meters' => ['nullable', 'integer', 'min:25', 'max:50000'],
            'gps_max_accuracy_meters' => ['nullable', 'integer', 'min:10', 'max:5000'],
            'gps_signal_lost_minutes' => ['nullable', 'integer', 'min:2', 'max:1440'],
            'gps_no_movement_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'gps_no_movement_radius_meters' => ['nullable', 'integer', 'min:5', 'max:2000'],
            'gps_unusual_speed_kmh' => ['nullable', 'integer', 'min:20', 'max:400'],
            'assignment_acceptance_timeout_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
            'task_not_started_grace_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'task_overdue_escalation_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
            'daily_report_cutoff_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'attendance_cutoff_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'approval_sla_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'approval_escalation_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'project_deadline_warning_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'project_starting_soon_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'project_inactivity_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'vehicle_doc_expiry_warning_days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'trip_delay_grace_minutes' => ['nullable', 'integer', 'min:5', 'max:1440'],
            'duplicate_cooldown_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'escalate_critical_to_admin' => ['nullable', 'boolean'],
            'email_critical_escalations' => ['nullable', 'boolean'],
            'email_admin_summaries' => ['nullable', 'boolean'],
        ]);

        $projectId = isset($validated['project_id']) ? (int) $validated['project_id'] : null;
        $companyId = $this->resolveScopedCompanyId($actor, $projectId);

        if ($projectId !== null && ! $this->canAccessProject($actor, $projectId, $companyId)) {
            return response()->json(['success' => false, 'message' => 'Project not found or forbidden.'], 403);
        }

        unset($validated['project_id']);
        $rule = $this->ruleService->upsertRule($companyId, $projectId, $validated, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Notification rules updated successfully.',
            'data' => [
                'rule' => $rule,
                'effective' => $this->ruleService->resolveEffective($companyId, $projectId),
            ],
        ]);
    }

    private function canManageRules(object $actor): bool
    {
        if ($this->isActingInNonAdminRole($actor)) {
            return false;
        }

        if ($actor instanceof SuperAdmin) {
            return true;
        }

        if ($actor instanceof Member) {
            return $this->memberHasCompanyWideAdminRole($actor);
        }

        return false;
    }

    private function resolveScopedCompanyId(object $actor, ?int $projectId): ?int
    {
        if ($projectId !== null) {
            $projectCompanyId = Project::query()->whereKey($projectId)->value('company_id');
            if ($projectCompanyId) {
                return (int) $projectCompanyId;
            }
        }

        return $this->authService->resolveCompanyId($actor);
    }

    private function canAccessProject(object $actor, int $projectId, ?int $companyId): bool
    {
        $project = Project::query()->find($projectId);
        if (! $project) {
            return false;
        }

        if ($companyId !== null && $project->company_id && (int) $project->company_id !== $companyId) {
            return false;
        }

        return true;
    }
}
