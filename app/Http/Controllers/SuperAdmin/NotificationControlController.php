<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Member;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Services\Construction\ConstructionActivityService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Notifications\ProjectNotificationSettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationControlController extends Controller
{
    use ResolvesConstructionActor;

    /**
     * Render SuperAdmin / Company-wide ("All Projects") and per-project dynamic notification controls.
     */
    public function index(
        Request $request,
        ConstructionAuthorizationService $authService,
        ProjectNotificationSettingService $notificationSettingService
    ): Response {
        $actor = $this->constructionActor();
        abort_if(! $actor, 403, 'Unauthorized.');

        $isActingNonAdmin = $this->isActingInNonAdminRole($actor);
        $isProjectOwner = $this->isProjectOwner($actor);
        $isUnrestrictedSuperAdmin = ($actor instanceof SuperAdmin) && ! $isActingNonAdmin;
        $isFullAdmin = $this->isFullAdminActor($actor);

        $canManage = ($isProjectOwner && ! $isActingNonAdmin)
            || $isUnrestrictedSuperAdmin
            || $authService->hasAnyPermission($actor, ['notification.manage']);

        $ownCompanyIds = $this->resolveActorCompanyIds($actor);

        $companies = $ownCompanyIds->isNotEmpty()
            ? Company::query()->whereIn('id', $ownCompanyIds)->orderBy('name')->get(['id', 'name', 'legal_name'])
            : collect();

        $accessibleProjectIds = $this->getAccessibleProjectIds($actor)
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        $projects = $accessibleProjectIds->isNotEmpty()
            ? Project::query()
                ->whereIn('id', $accessibleProjectIds)
                ->orderBy('name')
                ->get(['id', 'company_id', 'project_code', 'name', 'status'])
            : collect();

        $canManageAllProjects = $isUnrestrictedSuperAdmin
            || ($isProjectOwner && ! $isActingNonAdmin)
            || $isFullAdmin
            || ($actor instanceof Member && $authService->hasAnyPermission($actor, ['notification.manage', 'notification.view'], null));

        $requestedScope = trim((string) $request->input('scope', ''));
        $requestedCompanyId = $request->filled('company_id') ? (int) $request->input('company_id') : null;
        $requestedProjectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;

        $scopeType = 'all_projects';
        $selectedCompanyId = null;
        $selectedProjectId = null;
        $scopeLabel = 'All Projects (SuperAdmin Default)';

        if ($requestedScope === 'project' || ($requestedScope === '' && $requestedProjectId)) {
            $project = $this->ensureProjectAccess((int) $requestedProjectId, $actor);
            $scopeType = 'project';
            $selectedProjectId = (int) $project->id;
            $selectedCompanyId = $project->company_id ? (int) $project->company_id : null;
            $scopeLabel = "Project: {$project->name}";
            $matrix = $notificationSettingService->getProjectMatrix($project);
        } elseif ($requestedScope === 'company' && $requestedCompanyId) {
            abort_unless($canManageAllProjects || $ownCompanyIds->contains($requestedCompanyId), 403, 'Unauthorized.');
            $company = $this->ensureCompanyAccess($requestedCompanyId, $actor);
            $scopeType = 'company';
            $selectedCompanyId = (int) $company->id;
            $scopeLabel = "All Projects — {$company->name}";
            $matrix = $notificationSettingService->getCompanyMatrix((int) $company->id);
        } elseif (! $canManageAllProjects && $projects->isNotEmpty()) {
            $fallbackProject = $projects->first();
            $scopeType = 'project';
            $selectedProjectId = (int) $fallbackProject->id;
            $selectedCompanyId = $fallbackProject->company_id ? (int) $fallbackProject->company_id : null;
            $scopeLabel = "Project: {$fallbackProject->name}";
            $matrix = $notificationSettingService->getProjectMatrix($fallbackProject);
        } else {
            $primaryCompanyId = $this->resolvePrimaryCompanyId($actor, $ownCompanyIds);
            $selectedCompanyId = $primaryCompanyId;
            $matrix = $notificationSettingService->getCompanyMatrix($primaryCompanyId);
        }

        return Inertia::render('SuperAdmin/Notifications/Settings', [
            'notificationSettingsData' => $matrix,
            'scopeType' => $scopeType,
            'selectedCompanyId' => $selectedCompanyId,
            'selectedProjectId' => $selectedProjectId,
            'scopeLabel' => $scopeLabel,
            'companies' => $companies->values(),
            'projects' => $projects->values(),
            'projectCount' => $projects->count(),
            'canManage' => $canManage,
            'canManageAllProjects' => $canManageAllProjects,
            'isProjectOwner' => $isProjectOwner,
        ]);
    }

    /**
     * Save SuperAdmin / Company-wide ("All Projects") or specific project notification toggles.
     */
    public function update(
        Request $request,
        ConstructionAuthorizationService $authService,
        ConstructionActivityService $activityService,
        ProjectNotificationSettingService $notificationSettingService
    ) {
        $actor = $this->constructionActor();
        abort_if(! $actor, 403, 'Unauthorized.');

        $validated = $request->validate([
            'scope_type' => ['required', 'in:all_projects,company,project'],
            'company_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'settings' => ['required', 'array'],
            'settings.*' => ['required', 'boolean'],
        ]);

        $scopeType = (string) $validated['scope_type'];
        $settingsMap = $validated['settings'];

        $isActingNonAdmin = $this->isActingInNonAdminRole($actor);
        $isProjectOwner = $this->isProjectOwner($actor);
        $isUnrestrictedSuperAdmin = ($actor instanceof SuperAdmin) && ! $isActingNonAdmin;
        $isFullAdmin = $this->isFullAdminActor($actor);

        if ($scopeType === 'project') {
            $project = $this->ensureProjectAccess((int) ($validated['project_id'] ?? 0), $actor);
            $canManageProject = ($isProjectOwner && ! $isActingNonAdmin)
                || $isUnrestrictedSuperAdmin
                || $isFullAdmin
                || $authService->hasAnyPermission($actor, ['notification.manage', 'project.edit', 'project.manage'], (int) $project->id);
            abort_unless($canManageProject, 403, 'Unauthorized.');

            $updatedMatrix = $notificationSettingService->syncProjectSettings($project, $settingsMap, $actor);

            $activityService->log(
                module: 'project',
                action: 'updated_notification_settings',
                actor: $actor,
                reference: $project,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: [
                    'scope_type' => 'project',
                    'project_code' => $project->project_code,
                    'enabled_count' => $updatedMatrix['enabled_count'] ?? 0,
                    'total_count' => $updatedMatrix['total_count'] ?? 0,
                ],
                request: $request
            );

            $message = "Notification settings updated for project {$project->name}.";
        } elseif ($scopeType === 'company') {
            $canManageCompany = ($isProjectOwner && ! $isActingNonAdmin)
                || $isUnrestrictedSuperAdmin
                || $authService->hasAnyPermission($actor, ['notification.manage']);
            abort_unless($canManageCompany, 403, 'Unauthorized.');

            $company = $this->ensureCompanyAccess((int) ($validated['company_id'] ?? 0), $actor);
            $updatedMatrix = $notificationSettingService->syncCompanySettings(
                (int) $company->id,
                $settingsMap,
                $actor,
                true
            );

            $activityService->log(
                module: 'notification',
                action: 'updated_company_notification_settings',
                actor: $actor,
                reference: $company,
                companyId: (int) $company->id,
                meta: [
                    'scope_type' => 'company',
                    'company_name' => $company->name,
                    'enabled_count' => $updatedMatrix['enabled_count'] ?? 0,
                    'total_count' => $updatedMatrix['total_count'] ?? 0,
                ],
                request: $request
            );

            $message = "Notification settings updated for all projects in {$company->name}.";
        } else {
            $canManageAll = ($isProjectOwner && ! $isActingNonAdmin)
                || $isUnrestrictedSuperAdmin
                || ($isFullAdmin && $authService->hasAnyPermission($actor, ['notification.manage']))
                || ($actor instanceof Member && $authService->hasAnyPermission($actor, ['notification.manage'], null));
            abort_unless($canManageAll, 403, 'Unauthorized.');

            $ownCompanyIds = $this->resolveActorCompanyIds($actor);

            $accessibleProjectIds = $this->getAccessibleProjectIds($actor)
                ->map(static fn ($id): int => (int) $id)
                ->filter(static fn (int $id): bool => $id > 0)
                ->unique()
                ->values();

            if ($ownCompanyIds->isNotEmpty()) {
                $primaryCompanyId = $this->resolvePrimaryCompanyId($actor, $ownCompanyIds);
                $updatedMatrix = null;

                foreach ($ownCompanyIds as $companyId) {
                    $result = $notificationSettingService->syncCompanySettings(
                        (int) $companyId,
                        $settingsMap,
                        $actor,
                        true
                    );
                    if ((int) $companyId === (int) $primaryCompanyId) {
                        $updatedMatrix = $result;
                    }
                }

                $nullCompanyProjectIds = $accessibleProjectIds->isNotEmpty()
                    ? Project::query()->whereIn('id', $accessibleProjectIds)->whereNull('company_id')->pluck('id')->all()
                    : [];

                if ($nullCompanyProjectIds !== [] && $isProjectOwner) {
                    $notificationSettingService->syncCompanySettings(
                        null,
                        $settingsMap,
                        $actor,
                        true,
                        $nullCompanyProjectIds
                    );
                }

                $updatedMatrix ??= $notificationSettingService->getCompanyMatrix($primaryCompanyId);
            } elseif ($isProjectOwner || $isUnrestrictedSuperAdmin) {
                $primaryCompanyId = null;
                $updatedMatrix = $notificationSettingService->syncCompanySettings(
                    null,
                    $settingsMap,
                    $actor,
                    true,
                    $accessibleProjectIds->all()
                );
            } else {
                $primaryCompanyId = null;
                $updatedMatrix = null;
                $projectsToSync = $accessibleProjectIds->isNotEmpty()
                    ? Project::query()->whereIn('id', $accessibleProjectIds)->get()
                    : collect();
                foreach ($projectsToSync as $proj) {
                    $updatedMatrix = $notificationSettingService->syncProjectSettings($proj, $settingsMap, $actor);
                }
                $updatedMatrix ??= $notificationSettingService->getCompanyMatrix(null);
            }

            $activityService->log(
                module: 'notification',
                action: 'updated_superadmin_notification_settings',
                actor: $actor,
                companyId: $primaryCompanyId,
                meta: [
                    'scope_type' => 'all_projects',
                    'company_ids' => $ownCompanyIds->all(),
                    'enabled_count' => $updatedMatrix['enabled_count'] ?? 0,
                    'total_count' => $updatedMatrix['total_count'] ?? 0,
                ],
                request: $request
            );

            $message = 'SuperAdmin notification settings updated for all projects.';
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'notificationSettingsData' => $updatedMatrix,
            ]);
        }

        return back()->with('success', $message);
    }

    private function resolveActorCompanyIds(Model $actor): \Illuminate\Support\Collection
    {
        $ids = $this->getOwnedCompanyIds($actor)
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            $fallbackCompanyId = $this->getAccessibleCompanyId($actor);
            if ($fallbackCompanyId) {
                $ids = collect([(int) $fallbackCompanyId]);
            }
        }

        return $ids;
    }

    private function resolvePrimaryCompanyId(Model $actor, \Illuminate\Support\Collection $ownCompanyIds): ?int
    {
        if (! empty($actor->company_id) && $ownCompanyIds->contains((int) $actor->company_id)) {
            return (int) $actor->company_id;
        }

        if ($ownCompanyIds->isNotEmpty()) {
            return (int) $ownCompanyIds->first();
        }

        return $this->getAccessibleCompanyId($actor);
    }
}
