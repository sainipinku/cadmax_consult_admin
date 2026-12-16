<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\NotificationAppVersion;
use App\Models\NotificationDispatchLog;
use App\Models\NotificationRule;
use App\Models\Project;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use App\Services\Notifications\NotificationRuleService;
use App\Support\NotificationEventCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationSettingsController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        private readonly NotificationRuleService $ruleService,
        private readonly ConstructionAuthorizationService $authService,
        private readonly LifecycleAndSystemNotificationCoordinator $lifecycleCoordinator,
    ) {
    }

    public function index(Request $request): Response
    {
        $actor = $this->constructionActor();
        abort_unless($actor !== null, 401);

        $projectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        $companyId = $projectId
            ? (Project::query()->whereKey($projectId)->value('company_id') ?: $this->authService->resolveCompanyId($actor))
            : $this->authService->resolveCompanyId($actor);

        $projects = Project::query()
            ->when($companyId !== null, static fn ($q) => $q->where('company_id', $companyId))
            ->orderBy('name')
            ->get(['id', 'name', 'project_code', 'geofence_radius_meters']);

        $dispatchLogs = NotificationDispatchLog::query()
            ->latest('id')
            ->limit(50)
            ->get();

        $appVersions = NotificationAppVersion::query()
            ->latest('id')
            ->limit(10)
            ->get();

        return Inertia::render('SuperAdmin/NotificationSettings/Index', [
            'companyId' => $companyId,
            'selectedProjectId' => $projectId,
            'projects' => $projects,
            'effective' => $this->ruleService->resolveEffective($companyId ? (int) $companyId : null, $projectId),
            'defaults' => NotificationRule::DEFAULTS,
            'categories' => NotificationEventCatalog::CATEGORIES,
            'dispatchLogs' => $dispatchLogs,
            'appVersions' => $appVersions,
        ]);
    }

    public function updateRules(Request $request)
    {
        $actor = $this->constructionActor();
        abort_unless($actor !== null, 401);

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
        $companyId = $projectId
            ? (Project::query()->whereKey($projectId)->value('company_id') ?: $this->authService->resolveCompanyId($actor))
            : $this->authService->resolveCompanyId($actor);

        unset($validated['project_id']);
        $rule = $this->ruleService->upsertRule($companyId ? (int) $companyId : null, $projectId, $validated, $actor);

        return response()->json([
            'success' => true,
            'message' => 'Notification rules saved.',
            'rule' => $rule,
            'effective' => $this->ruleService->resolveEffective($companyId ? (int) $companyId : null, $projectId),
        ]);
    }

    public function broadcastAppUpdate(Request $request)
    {
        $actor = $this->constructionActor();
        abort_unless($actor !== null, 401);

        $validated = $request->validate([
            'platform' => ['nullable', 'string', 'in:all,android,ios'],
            'version_code' => ['required', 'string', 'max:32'],
            'version_name' => ['required', 'string', 'max:64'],
            'is_mandatory' => ['nullable', 'boolean'],
            'release_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $version = NotificationAppVersion::create([
            'platform' => $validated['platform'] ?? 'all',
            'version_code' => $validated['version_code'],
            'version_name' => $validated['version_name'],
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'release_notes' => $validated['release_notes'] ?? null,
            'broadcasted_at' => now(),
            'created_by_type' => $actor::class,
            'created_by_id' => $actor->getKey(),
        ]);

        $notified = $this->lifecycleCoordinator->broadcastAppUpdate($version, $actor);

        return response()->json([
            'success' => true,
            'message' => "App update notification sent to {$notified} active user(s).",
            'version' => $version,
            'notified_users' => $notified,
        ]);
    }
}
