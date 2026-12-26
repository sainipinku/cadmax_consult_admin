<?php

namespace App\Services\Construction;

use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ConstructionAuthorizationService
{
    public static function clearInMemoryCaches(): void
    {
        try {
            $ref = ReferenceCatalogCache::instance();
            $ref->clearLocalSlot('auth_perms');
            $ref->clearLocalSlot('auth_projects');
        } catch (\Throwable) {
        }
    }
    public function resolveActor(?Request $request = null): ?Model
    {
        foreach (['superadmin', 'admin', 'member', 'callingteam'] as $guard) {
            if (Auth::guard($guard)->check()) {
                /** @var Model $user */
                $user = Auth::guard($guard)->user();

                return $user;
            }
        }

        $requestUser = $request?->user();

        return $requestUser instanceof Model ? $requestUser : null;
    }

    public function isProjectOwner(?Model $actor = null): bool
    {
        $actor = $actor ?? $this->resolveActor();

        if (!$actor) {
            return false;
        }

        if (session()->has('impersonator')) {
            if ($actor instanceof SuperAdmin) {
                return (int) $actor->id === 1 || (string) $actor->id === '1' || (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1);
            }
            if ($actor instanceof Member) {
                return isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1;
            }
            return false;
        }

        if ($actor instanceof SuperAdmin) {
            $activeRoleSlug = session('active_role') ?? request()?->query('role');
            if ($activeRoleSlug && !in_array($activeRoleSlug, ['super_admin', 'superadmin', 'crm_super_admin', 'project_owner'])) {
                return false;
            }

            return (int) $actor->id === 1 || (string) $actor->id === '1' || (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) || empty($actor->company_id);
        }

        if ($actor instanceof Member) {
            $activeRoleSlug = session('active_role') ?? request()?->query('role');
            if ($activeRoleSlug && !in_array($activeRoleSlug, ['super_admin', 'superadmin', 'admin', 'project_admin'])) {
                return false;
            }

            return isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1;
        }

        return false;
    }

    public function isProjectOwnerOrSuperAdminEmulating(?Model $actor = null): bool
    {
        // 1. Check if an impersonator is present
        if (session()->has('impersonator')) {
            $impersonator = session('impersonator');
            $guard = $impersonator['guard'] ?? null;
            $role = strtolower((string) ($impersonator['role'] ?? ''));

            if ($guard === 'superadmin' || str_contains($role, 'super admin') || str_contains($role, 'superadmin')) {
                return true;
            }

            if (!empty($impersonator['id'])) {
                $superAdmin = SuperAdmin::find($impersonator['id']);
                if ($superAdmin) {
                    return true;
                }
            }
        }

        // 2. Direct project owner check on actor model
        if ($actor instanceof SuperAdmin) {
            $activeRoleSlug = session('active_role') ?? request()?->query('role');
            if ($activeRoleSlug && !in_array($activeRoleSlug, ['super_admin', 'superadmin', 'crm_super_admin', 'project_owner'])) {
                return false;
            }

            return (int) $actor->id === 1 || (string) $actor->id === '1' || (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) || empty($actor->company_id);
        }

        if ($actor instanceof Member) {
            $activeRoleSlug = session('active_role') ?? request()?->query('role');
            if ($activeRoleSlug && !in_array($activeRoleSlug, ['super_admin', 'superadmin', 'admin', 'project_admin'])) {
                return false;
            }

            if (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get all effective construction permissions for the actor.
     *
     * MemberRoleAssignment.status:
     * 1 = active
     * 0 = inactive
     *
     * @return array<int, string>
     */
    public function permissionsFor(
        ?Model $actor,
        ?int $projectId = null
    ): array {
        if (!$actor) {
            return [];
        }

        $ref = ReferenceCatalogCache::instance();
        $authVer = $ref->authGlobalVersion();
        $dashVer = $ref->constructionDashboardVersion();
        $companyId = $this->resolveCompanyId($actor);
        $activeRole = strtolower(trim((string) (session('active_role') ?? request()?->query('role') ?? '')));
        $rawRolesHash = $actor instanceof Member
            ? md5(json_encode($actor->getRawOriginal('roles') ?? $actor->roles ?? []))
            : md5(json_encode($actor->roles ?? []));
        $isOwnerFlag = (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) ? 1 : 0;

        $memoKey = implode('|', [
            $authVer,
            $dashVer,
            $actor->getMorphClass(),
            (string) $actor->getKey(),
            (string) ($companyId ?? 0),
            (string) ($projectId ?? 'all'),
            $activeRole,
            $rawRolesHash,
            (string) $isOwnerFlag,
        ]);

        return $ref->memo('auth_perms', $memoKey, function () use ($actor, $projectId, $companyId, $memoKey): array {
            $redisKey = 'perf:auth:perms:' . md5($memoKey);

            try {
                return Cache::remember($redisKey, 600, fn () => $this->computePermissionsFor($actor, $projectId, $companyId));
            } catch (\Throwable) {
                return $this->computePermissionsFor($actor, $projectId, $companyId);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    protected function computePermissionsFor(
        Model $actor,
        ?int $projectId,
        ?int $companyId
    ): array {

        // 1. SuperAdmin checks
        if ($actor instanceof SuperAdmin) {
            $isRoot = (int) $actor->id === 1 || (string) $actor->id === '1' || (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) || empty($actor->company_id);

            $activeRoleSlug = session('active_role') ?? request()?->query('role');
            if ($activeRoleSlug) {
                $activeRoleSlug = strtolower(trim($activeRoleSlug));
            }

            $isRestrictedRole = $activeRoleSlug && !in_array($activeRoleSlug, ['super_admin', 'superadmin', 'crm_super_admin', 'admin', 'project_admin'], true);

            // Any Super Admin without an active restricted worker role has full permissions
            if (!$isRestrictedRole) {
                return Permission::query()
                    ->orderBy('slug')
                    ->pluck('slug')
                    ->all();
            }

            // Check if active role is set in session or request query
            if ($activeRoleSlug) {
                $activeCRole = null;
                if ($companyId) {
                    $activeCRole = ConstructionRole::where('company_id', $companyId)
                        ->where(fn($q) => $q->where('slug', $activeRoleSlug)->orWhere('name', $activeRoleSlug))
                        ->first();
                }
                if (!$activeCRole) {
                    $activeCRole = ConstructionRole::whereNull('company_id')
                        ->where(fn($q) => $q->where('slug', $activeRoleSlug)->orWhere('name', $activeRoleSlug))
                        ->first();
                }
                if (!$activeCRole) {
                    $activeCRole = ConstructionRole::where('slug', $activeRoleSlug)->orWhere('name', $activeRoleSlug)->first();
                }

                if ($activeCRole) {
                    return Permission::query()
                        ->join('construction_role_permissions', 'construction_role_permissions.permission_id', '=', 'construction_permissions.id')
                        ->where('construction_role_permissions.role_id', $activeCRole->id)
                        ->distinct()
                        ->orderBy('construction_permissions.slug')
                        ->pluck('construction_permissions.slug')
                        ->all();
                }
            }

            if ($isRoot) {
                return Permission::query()
                    ->orderBy('slug')
                    ->pluck('slug')
                    ->all();
            }

            // Otherwise, resolve role from actor->roles
            $roleSlugs = [];
            if (!empty($actor->roles) && is_array($actor->roles)) {
                foreach ($actor->roles as $r) {
                    if (is_string($r)) {
                        $roleSlugs[] = strtolower(trim($r));
                    }
                }
            }
            if (empty($roleSlugs)) {
                $roleSlugs = ['super_admin'];
            }

            if (!empty($roleSlugs)) {
                $roleIds = [];
                if ($companyId) {
                    $roleIds = ConstructionRole::where('company_id', $companyId)
                        ->where(fn($q) => $q->whereIn('slug', $roleSlugs)->orWhereIn('name', $roleSlugs))
                        ->pluck('id')
                        ->toArray();
                }
                if (empty($roleIds)) {
                    $roleIds = ConstructionRole::whereNull('company_id')
                        ->where(fn($q) => $q->whereIn('slug', $roleSlugs)->orWhereIn('name', $roleSlugs))
                        ->pluck('id')
                        ->toArray();
                }
                if (empty($roleIds)) {
                    $roleIds = ConstructionRole::whereIn('slug', $roleSlugs)
                        ->orWhereIn('name', $roleSlugs)
                        ->pluck('id')
                        ->toArray();
                }

                if (!empty($roleIds)) {
                    $perms = Permission::query()
                        ->join('construction_role_permissions', 'construction_role_permissions.permission_id', '=', 'construction_permissions.id')
                        ->whereIn('construction_role_permissions.role_id', $roleIds)
                        ->distinct()
                        ->orderBy('construction_permissions.slug')
                        ->pluck('construction_permissions.slug')
                        ->all();

                    if (!empty($perms)) {
                        return $perms;
                    }
                }

                if (in_array('super_admin', $roleSlugs, true) || in_array('superadmin', $roleSlugs, true)) {
                    return Permission::query()
                        ->orderBy('slug')
                        ->pluck('slug')
                        ->all();
                }
            }

            if ($isRoot) {
                return Permission::query()
                    ->orderBy('slug')
                    ->pluck('slug')
                    ->all();
            }

            return [];
        }

        // 3. Member checks
        if ($actor instanceof Member) {
            if (isset($actor->is_project_owner) && (int) $actor->is_project_owner === 1) {
                return Permission::query()
                    ->orderBy('slug')
                    ->pluck('slug')
                    ->all();
            }
        }

        $activeRoleSlug = strtolower(trim((string) (session('active_role') ?? request()?->query('role') ?? '')));
        if ($activeRoleSlug !== '') {
            $activeRoleSlug = $this->normalizeRoleSlugForPermissions($activeRoleSlug);
        }

        $heldSlugs = [];
        $hasActiveAssignments = false;

        if ($actor instanceof Member) {
            $assignmentRows = DB::table('construction_member_role_assignments')
                ->join('construction_roles', 'construction_roles.id', '=', 'construction_member_role_assignments.role_id')
                ->where('construction_member_role_assignments.member_id', $actor->getKey())
                ->where('construction_member_role_assignments.status', 1)
                ->where('construction_roles.status', 'active')
                ->whereNull('construction_roles.deleted_at')
                ->when($projectId !== null, function ($q) use ($projectId) {
                    $q->where(function ($pq) use ($projectId) {
                        $pq->where('construction_member_role_assignments.project_id', $projectId)
                           ->orWhereNull('construction_member_role_assignments.project_id');
                    });
                })
                ->get(['construction_roles.id', 'construction_roles.slug']);

            if ($assignmentRows->isNotEmpty()) {
                $hasActiveAssignments = true;
                foreach ($assignmentRows as $row) {
                    if (!empty($row->slug)) {
                        $heldSlugs[] = $this->normalizeRoleSlugForPermissions((string) $row->slug);
                    }
                }
            }

            // Only include draft_person from drafting job assignments when acting without a different active role
            if ($activeRoleSlug === '' || $activeRoleSlug === 'draft_person') {
                $hasDraftingJob = DB::table('construction_drafting_jobs')
                    ->where('assigned_to_member_id', $actor->getKey())
                    ->when($projectId !== null, fn ($q) => $q->where('project_id', $projectId))
                    ->exists();
                if ($hasDraftingJob) {
                    $heldSlugs[] = 'draft_person';
                }
            }

            // Fall back to assigned_roles / legacy members.roles JSON ONLY when no active DB assignments exist
            if (!$hasActiveAssignments) {
                if (!empty($actor->assigned_roles)) {
                    foreach ((array) $actor->assigned_roles as $r) {
                        if (is_string($r) && trim($r) !== '') {
                            $heldSlugs[] = $this->normalizeRoleSlugForPermissions($r);
                        }
                    }
                }

                if (!empty($actor->roles) && is_array($actor->roles)) {
                    $sysRolesById = ReferenceCatalogCache::instance()->systemRoles()['by_id'] ?? [];
                    foreach ($actor->roles as $r) {
                        if (is_numeric($r)) {
                            $legacySlug = $sysRolesById[(int) $r]['slug'] ?? null;
                            if ($legacySlug) {
                                $heldSlugs[] = $this->normalizeRoleSlugForPermissions($legacySlug);
                            }
                        } elseif (is_string($r) && trim($r) !== '') {
                            $heldSlugs[] = $this->normalizeRoleSlugForPermissions($r);
                        }
                    }
                }
            }
        } elseif ($activeRoleSlug !== '') {
            $heldSlugs[] = $activeRoleSlug;
        }

        $heldSlugs = array_values(array_unique(array_filter($heldSlugs)));

        // Active-role isolation: when acting under a specific held role, evaluate ONLY that role's permissions
        if ($activeRoleSlug !== '' && in_array($activeRoleSlug, $heldSlugs, true)) {
            $effectiveSlugs = [$activeRoleSlug];
        } else {
            $effectiveSlugs = $heldSlugs;
        }

        $allRoleIds = $this->resolveScopedRoleIdsBySlugs($effectiveSlugs, $companyId);

        // Keep legacy empty-role fallback ONLY when no held role slugs exist at all
        // (never override a real resolved role that intentionally has 0 permissions).
        if (empty($effectiveSlugs) && empty($allRoleIds)) {
            if ($actor instanceof Member && $actor->hasRole('senior_survey_men')) {
                $seniorIds = $this->resolveScopedRoleIdsBySlugs(['senior_survey_men'], $companyId);
                if (!empty($seniorIds)) {
                    $allRoleIds = $seniorIds;
                }
            } elseif ($actor instanceof Member && ($actor->slug === 'admin' || $actor->slug === 'super-admin' || $actor->isAdmin())) {
                $adminIds = $this->resolveScopedRoleIdsBySlugs(['project_admin', 'admin', 'super_admin'], $companyId);
                if (!empty($adminIds)) {
                    $allRoleIds = [reset($adminIds)];
                }
            }
        }

        $permissions = [];
        if (!empty($allRoleIds)) {
            $permissions = Permission::query()
                ->join('construction_role_permissions', 'construction_role_permissions.permission_id', '=', 'construction_permissions.id')
                ->whereIn('construction_role_permissions.role_id', $allRoleIds)
                ->distinct()
                ->orderBy('construction_permissions.slug')
                ->pluck('construction_permissions.slug')
                ->all();
        }
        return $permissions;
    }

    private function normalizeRoleSlugForPermissions(string $slug): string
    {
        $normalized = strtolower(trim($slug));

        return match ($normalized) {
            'senior-survey-men',
            'senior_survey_man',
            'senior-survey-man',
            'senior survey men',
            'senior survey man' => 'senior_survey_men',
            'project-admin' => 'project_admin',
            'survey_man',
            'survey-man',
            'survey_person',
            'surveyman' => 'surveyor',
            'draft_man',
            'draftsman',
            'drafter',
            'draftperson' => 'draft_person',
            'driver',
            'car_driver',
            'truck_driver' => 'vehicle_driver',
            default => $normalized,
        };
    }

    /**
     * Resolve alias slugs for a canonical role slug.
     *
     * @return array<int, string>
     */
    private function roleSlugAliases(string $canonicalSlug): array
    {
        return match ($canonicalSlug) {
            'senior_survey_men' => ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'],
            'project_admin' => ['project_admin', 'project-admin'],
            'surveyor' => ['surveyor', 'survey_man', 'survey-man', 'survey_person', 'surveyman'],
            'draft_person' => ['draft_person', 'draft_man', 'draftsman', 'drafter', 'draftperson'],
            'vehicle_driver' => ['vehicle_driver', 'driver', 'car_driver', 'truck_driver'],
            default => [$canonicalSlug],
        };
    }

    /**
     * Resolve one active ConstructionRole ID per slug, strictly preferring company-scoped
     * overrides over global templates (never unioning both for the same slug).
     *
     * @param  array<int, string>  $slugs
     * @return array<int, int>
     */
    private function resolveScopedRoleIdsBySlugs(array $slugs, ?int $companyId): array
    {
        $resolved = [];
        $uniqueSlugs = array_values(array_unique(array_filter(array_map(
            fn ($s) => $this->normalizeRoleSlugForPermissions((string) $s),
            $slugs
        ))));

        foreach ($uniqueSlugs as $canonicalSlug) {
            $aliases = $this->roleSlugAliases($canonicalSlug);
            $matchedId = null;

            if ($companyId !== null) {
                $matchedId = ConstructionRole::where('company_id', $companyId)
                    ->where('status', 'active')
                    ->whereIn('slug', $aliases)
                    ->orderBy('id')
                    ->value('id');
            }

            if ($matchedId === null) {
                $matchedId = ConstructionRole::whereNull('company_id')
                    ->where('status', 'active')
                    ->whereIn('slug', $aliases)
                    ->orderBy('id')
                    ->value('id');
            }

            if ($matchedId === null) {
                $matchedId = ConstructionRole::where('status', 'active')
                    ->where(function ($q) use ($aliases, $canonicalSlug) {
                        $q->whereIn('slug', $aliases)->orWhere('name', $canonicalSlug);
                    })
                    ->orderBy('id')
                    ->value('id');
            }

            if ($matchedId !== null) {
                $resolved[] = (int) $matchedId;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Check whether the actor has at least one requested permission.
     *
     * @param array<int, string> $permissions
     */
    public function hasAnyPermission(
        ?Model $actor,
        array $permissions,
        ?int $projectId = null
    ): bool {
        if ($this->isProjectOwner($actor)) {
            return true;
        }

        if (!$actor || empty($permissions)) {
            return false;
        }

        $flatPermissions = [];
        foreach ($permissions as $p) {
            foreach (explode(',', (string) $p) as $sub) {
                $sub = trim($sub);
                if ($sub !== '') {
                    $flatPermissions[] = $sub;
                }
            }
        }
        $permissions = !empty($flatPermissions) ? $flatPermissions : $permissions;

        $userPerms = $this->permissionsFor($actor, $projectId);

        if (empty($userPerms)) {
            if ($actor instanceof SuperAdmin && (empty($actor->roles) || in_array('super_admin', (array) $actor->roles)) && Permission::count() === 0) {
                return true;
            }
            return false;
        }

        if (in_array('*', $userPerms, true)) {
            return true;
        }

        return $this->matchesAnyPermission($userPerms, $permissions);
    }

    /**
     * Determine whether any required permission matches the granted permission slugs,
     * expanding module .manage permissions to standard module actions and defined aliases.
     */
    public function matchesAnyPermission(array $userPerms, array $requiredPermissions): bool
    {
        if (in_array('*', $userPerms, true)) {
            return true;
        }

        $permissionAliases = [
            'drawing_approval.manage' => ['drafting.manage', 'document.manage'],
            'drafting.manage' => ['drawing_approval.manage', 'document.manage'],
            'survey_plan.manage' => ['survey.manage'],
            'survey.manage' => ['survey_plan.manage'],
            'vehicle_tracking.manage' => ['vehicle.manage', 'vehicle_assignment.manage'],
            'vehicle.manage' => ['vehicle_tracking.manage'],
            'equipment_category.manage' => ['equipment.manage'],
            'equipment.manage' => ['equipment_category.manage', 'equipment_usage.manage', 'equipment_allocation.manage', 'equipment_tracking.manage'],
            'equipment_tracking.manage' => ['equipment.manage', 'equipment_allocation.manage', 'equipment_usage.manage'],
            'equipment_allocation.manage' => ['equipment_tracking.manage', 'equipment.manage'],
            'equipment_usage.manage' => ['equipment_tracking.manage', 'equipment.manage'],
            'billing.manage' => ['billing_invoice.manage', 'billing_payment.manage'],
            'billing_invoice.manage' => ['billing.manage'],
            'billing_payment.manage' => ['billing.manage'],
            'handover.manage' => ['project_closure.manage'],
            'project_closure.manage' => ['handover.manage'],
            'execution.manage' => ['execution_task.manage', 'task.manage'],
            'execution_task.manage' => ['execution.manage', 'task.manage'],
            'task.manage' => ['execution.manage', 'execution_task.manage'],
            'execution.edit' => ['execution.manage', 'execution_task.manage', 'task.manage'],
            'execution.create' => ['execution.manage', 'execution_task.manage', 'task.manage'],
            'execution.delete' => ['execution.manage', 'execution_task.manage', 'task.manage'],
            'execution.task.update' => ['execution.manage', 'execution_task.manage', 'task.manage'],
            'role.create' => ['role.manage'],
            'role.edit' => ['role.manage'],
            'role.delete' => ['role.manage'],
            'role.assign_permissions' => ['role.manage'],

            // View aliases (view permissions alias each other, never elevating to manage)
            'execution.task.view' => ['execution.view', 'task.view'],
            'execution.view' => ['execution.task.view', 'task.view'],
            'survey_plan.view' => ['survey.view'],
            'survey.view' => ['survey_plan.view'],
            'vehicle_tracking.view' => ['vehicle.view'],
            'vehicle.view' => ['vehicle_tracking.view'],
            'equipment_tracking.view' => ['equipment.view'],
            'equipment.view' => ['equipment_tracking.view'],
            'drafting.view' => ['drawing_approval.view', 'document.view'],
            'drawing_approval.view' => ['drafting.view', 'document.view'],
            'billing.view' => ['billing_invoice.view', 'billing_payment.view'],
            'handover.view' => ['project_closure.view'],
        ];

        $manageableSuffixes = [
            '.view',
            '.create',
            '.edit',
            '.delete',
            '.update',
            '.mark',
            '.submit',
            '.approve',
            '.reject',
            '.review',
            '.details',
            '.export',
            '.map_view',
            '.change_password',
            '.emulate',
            '.task.view',
            '.task.update',
            '.trip.start',
            '.trip.end',
            '.location.update',
        ];

        $matchesManage = static function (string $perm) use ($userPerms, $manageableSuffixes): bool {
            // Creating a new project requires explicit project.create; project.manage must not grant it
            // so senior_survey_men can manage projects without being able to create new projects.
            if ($perm === 'project.create') {
                return false;
            }
            $dotPos = strpos($perm, '.');
            if ($dotPos === false) {
                return false;
            }
            $module = substr($perm, 0, $dotPos);
            $suffix = substr($perm, $dotPos);

            return in_array($suffix, $manageableSuffixes, true)
                && in_array("{$module}.manage", $userPerms, true);
        };

        foreach ($requiredPermissions as $reqPerm) {
            if (in_array($reqPerm, $userPerms, true) || $matchesManage($reqPerm)) {
                return true;
            }

            $aliases = $permissionAliases[$reqPerm] ?? [];
            foreach ($aliases as $alias) {
                if (in_array($alias, $userPerms, true)) {
                    return true;
                }
                if (str_ends_with($alias, '.view') && $matchesManage($alias)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function can(
        Member $member,
        string $permission,
        ?Project $project = null
    ): bool {
        return $this->hasAnyPermission(
            $member,
            [$permission],
            $project?->getKey()
        );
    }

    /**
     * Get active roles for the member.
     *
     * MemberRoleAssignment.status:
     * 1 = active
     * 0 = inactive
     */
    public function getRoles(
        Member $member,
        ?int $projectId = null
    ): Collection {
        $query = ConstructionRole::query()
            ->join(
                'construction_member_role_assignments',
                'construction_member_role_assignments.role_id',
                '=',
                'construction_roles.id'
            )
            ->where(
                'construction_member_role_assignments.member_id',
                $member->getKey()
            )
            ->where(
                'construction_member_role_assignments.status',
                1
            )
            ->where(
                'construction_roles.status',
                'active'
            )
            ->whereNull('construction_roles.deleted_at')
            ->distinct();

        $this->applyProjectScope($query, $projectId);

        return $query->get(['construction_roles.*']);
    }

    /**
     * Get active global roles (project_id IS NULL).
     *
     * MemberRoleAssignment.status:
     * 1 = active
     * 0 = inactive
     */
   public function getGlobalRoles(Member $member): Collection
{
    return ConstructionRole::query()
        ->whereHas('assignments', function ($query) use ($member) {
            $query
                ->where('member_id', $member->getKey())
                ->where('status', 1)
                ->whereNull('project_id');
        })
        ->where('status', 'active')
        ->whereNull('deleted_at')
        ->get();
}
    /**
     * Get projects accessible through active role assignments
     * or active project-team membership.
     */
    public function getProjects(Member $member): Collection
    {
        if (isset($member->is_project_owner) && (int) $member->is_project_owner === 1) {
            return Project::latest()->get();
        }

        $companyId = null;
        if ($member->created_by) {
            $creator = SuperAdmin::find($member->created_by);
            if ($creator && $creator->company_id) {
                $companyId = $creator->company_id;
            }
        }

        if ($member->isAdmin()) {
            if ($companyId) {
                $activeRoleSlug = strtolower(trim((string) (session('active_role') ?? request()?->query('role') ?? '')));
                $isSeniorSurveyActor = in_array($activeRoleSlug, ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'], true)
                    || (
                        $member->hasRole('senior_survey_men')
                        && !$member->hasRole('admin')
                        && !$member->hasRole('project_admin')
                        && !$member->hasRole('super_admin')
                    );

                if ($isSeniorSurveyActor) {
                    $seniorSvc = app(ProjectSeniorSurveyAssignmentService::class);
                    $seniorSvc->reconcileCompanyProjects((int) $companyId);
                    $candidates = $seniorSvc->getCompanySeniorSurveyMen((int) $companyId);

                    if (count($candidates) >= 2) {
                        $assignedIds = $this->resolveAssignedProjectIdsForMember((int) $member->getKey());
                        if ($assignedIds === []) {
                            return new Collection();
                        }

                        return Project::where('company_id', $companyId)
                            ->whereIn('id', $assignedIds)
                            ->latest()
                            ->get();
                    }
                }

                return Project::where('company_id', $companyId)->latest()->get();
            }
            return Project::all();
        }

        $ref = ReferenceCatalogCache::instance();
        $authVer = $ref->authGlobalVersion();
        $dashVer = $ref->constructionDashboardVersion();
        $memberId = (int) $member->getKey();
        $cacheKey = "perf:auth:member_project_ids:{$authVer}:{$dashVer}:{$memberId}";

        $projectIds = $ref->memo('auth_projects', (string) $memberId, function () use ($cacheKey, $memberId): array {
            try {
                return Cache::remember($cacheKey, 300, fn () => $this->resolveAssignedProjectIdsForMember($memberId));
            } catch (\Throwable) {
                return $this->resolveAssignedProjectIdsForMember($memberId);
            }
        });

        if (!empty($projectIds)) {
            return Project::query()
                ->whereIn('id', $projectIds)
                ->latest()
                ->get();
        }

        return new Collection();
    }

    /**
     * Resolve all distinct project IDs accessible to a field/non-admin member.
     *
     * @return array<int, int>
     */
    protected function resolveAssignedProjectIdsForMember(int $memberId): array
    {
        return DB::table('construction_member_role_assignments')
            ->where('member_id', $memberId)
            ->where('status', 1)
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->merge(
                ProjectTeamMember::query()
                    ->where('member_id', $memberId)
                    ->where(function ($q) {
                        $q->whereNull('status')->orWhere('status', '!=', 'inactive');
                    })
                    ->pluck('project_id')
            )
            ->merge(
                \App\Models\ExecutionTask::where('supervisor_member_id', $memberId)
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                DB::table('construction_execution_task_assignees')
                    ->where('member_id', $memberId)
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                DB::table('task_assignments')
                    ->where('assigned_to', $memberId)
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                \App\Models\Task::where(function ($q) use ($memberId) {
                    $q->where('member_id', $memberId)
                      ->orWhere('assigned_supervisor_member_id', $memberId);
                })
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                DB::table('construction_survey_plan_members')
                    ->join('construction_survey_plans', 'construction_survey_plans.id', '=', 'construction_survey_plan_members.survey_plan_id')
                    ->where('construction_survey_plan_members.member_id', $memberId)
                    ->whereNotNull('construction_survey_plans.project_id')
                    ->pluck('construction_survey_plans.project_id')
            )
            ->merge(
                DB::table('construction_drafting_jobs')
                    ->where('assigned_to_member_id', $memberId)
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                \App\Models\VehicleAssignment::where('driver_member_id', $memberId)
                    ->where('status', 'active')
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->merge(
                DB::table('construction_equipment_allocations')
                    ->where('assigned_to_member_id', $memberId)
                    ->where('status', 'active')
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            )
            ->unique()
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function getPermissions(
        Member $member,
        ?int $projectId = null
    ): array {
        return $this->permissionsFor(
            $member,
            $projectId
        );
    }

    /**
     * Get permissions for one specific active member role.
     *
     * MemberRoleAssignment.status:
     * 1 = active
     * 0 = inactive
     *
     * @return array<int, string>
     */
    public function getPermissionsForRole(
        Member $member,
        ConstructionRole $role,
        ?int $projectId = null
    ): array {
        $canonicalSlug = $this->normalizeRoleSlugForPermissions((string) $role->slug);
        $aliases = $this->roleSlugAliases($canonicalSlug);
        $companyId = $this->resolveCompanyId($member);

        // Verify the member holds an active assignment for this role (or company/global counterpart of the same slug)
        $hasAssignmentQuery = DB::table('construction_member_role_assignments')
            ->join('construction_roles', 'construction_roles.id', '=', 'construction_member_role_assignments.role_id')
            ->where('construction_member_role_assignments.member_id', $member->getKey())
            ->where('construction_member_role_assignments.status', 1)
            ->where('construction_roles.status', 'active')
            ->whereNull('construction_roles.deleted_at')
            ->whereIn('construction_roles.slug', $aliases);

        $this->applyProjectScope($hasAssignmentQuery, $projectId);

        if (!$hasAssignmentQuery->exists()) {
            return [];
        }

        // Always evaluate permissions from the company-scoped override if one exists
        $scopedRoleIds = $this->resolveScopedRoleIdsBySlugs([$canonicalSlug], $companyId);
        $effectiveRoleId = $scopedRoleIds[0] ?? $role->getKey();

        return Permission::query()
            ->select('construction_permissions.slug')
            ->join(
                'construction_role_permissions',
                'construction_role_permissions.permission_id',
                '=',
                'construction_permissions.id'
            )
            ->join(
                'construction_roles',
                'construction_roles.id',
                '=',
                'construction_role_permissions.role_id'
            )
            ->where('construction_role_permissions.role_id', $effectiveRoleId)
            ->where('construction_roles.status', 'active')
            ->whereNull('construction_roles.deleted_at')
            ->distinct()
            ->orderBy('construction_permissions.slug')
            ->pluck('construction_permissions.slug')
            ->all();
    }

    public function resolveActiveRole(
        Member $member,
        ?string $requestedRole,
        ?int $projectId = null
    ): ?ConstructionRole {
        $roles = $this->getRoles(
            $member,
            $projectId
        );

        if ($requestedRole === null) {
            return $roles->count() === 1
                ? $roles->first()
                : null;
        }

        return $roles
            ->where('slug', $requestedRole)
            ->first();
    }

    /**
     * Project-scoped checks include both project-specific role assignments
     * and global company role assignments (project_id IS NULL).
     */
    private function applyProjectScope(
        Builder|\Illuminate\Database\Query\Builder $query,
        ?int $projectId
    ): void {
        if ($projectId === null) {
            return;
        }

        $query->where(function (Builder|\Illuminate\Database\Query\Builder $subQuery) use ($projectId) {
            $subQuery->where('construction_member_role_assignments.project_id', $projectId)
                     ->orWhereNull('construction_member_role_assignments.project_id');
        });
    }

    public function inferProjectId(Request $request): ?int
    {
        $projectId = $request->integer('project_id');

        if ($projectId > 0) {
            return $projectId;
        }

        foreach (
            $request->route()?->parameters() ?? []
            as $paramKey => $parameter
        ) {
            if ($parameter instanceof Model) {
                if (
                    $parameter->getTable()
                    === 'construction_projects'
                ) {
                    return (int) $parameter->getKey();
                }

                $relatedProjectId =
                    $parameter->getAttribute('project_id');

                if ($relatedProjectId !== null) {
                    return (int) $relatedProjectId;
                }
            } elseif (is_numeric($parameter)) {
                if (in_array($paramKey, ['project', 'projectId', 'project_id'], true)) {
                    return (int) $parameter;
                }
                if (in_array($paramKey, ['surveyPlan', 'survey_plan'], true)) {
                    $pid = DB::table('construction_survey_plans')->where('id', $parameter)->value('project_id');
                    if ($pid) {
                        return (int) $pid;
                    }
                }
                if (in_array($paramKey, ['task', 'taskId', 'task_id'], true)) {
                    $pid = DB::table('tasks')->where('id', $parameter)->value('project_id')
                        ?? DB::table('construction_tasks')->where('id', $parameter)->value('project_id');
                    if ($pid) {
                        return (int) $pid;
                    }
                }
            }
        }

        return null;
    }

    public function resolveCompanyId(?Model $actor): ?int
    {
        if (!$actor) {
            return null;
        }

        if ($actor instanceof SuperAdmin) {
            return $actor->company_id ? (int) $actor->company_id : null;
        }

        if ($actor instanceof Member) {
            if (!empty($actor->company_id)) {
                return (int) $actor->company_id;
            }
            if ($actor->created_by) {
                $creator = SuperAdmin::find($actor->created_by);
                if ($creator && $creator->company_id) {
                    return (int) $creator->company_id;
                }
            }
            if (!empty($actor->company_name)) {
                $comp = \App\Models\Company::where('name', $actor->company_name)
                    ->orWhere('legal_name', $actor->company_name)
                    ->first();
                if ($comp) {
                    return (int) $comp->id;
                }
            }
        }

        return null;
    }
}