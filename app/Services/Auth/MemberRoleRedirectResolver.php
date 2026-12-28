<?php

namespace App\Services\Auth;

use App\Models\Member;

/**
 * Resolves the post-login and already-authenticated landing dashboard route
 * for Member accounts while honoring Admin / Project Admin priority over
 * specialized operational sub-roles such as Draft Person.
 */
class MemberRoleRedirectResolver
{
    public const ADMIN_SLUGS = ['super_admin', 'superadmin', 'admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'];
    public const DRAFT_SLUGS = ['draft_person', 'draft_man', 'draftsman', 'drafter', 'draftperson'];

    /**
     * Normalize legacy role IDs and alias slugs to canonical role slugs.
     */
    public function normalizeRoleToken(int|string|null $token): ?string
    {
        if ($token === null || $token === '') {
            return null;
        }

        if (is_numeric($token)) {
            return match ((int) $token) {
                2 => 'super_admin',
                9 => 'admin',
                4 => 'surveyor',
                5 => 'draft_person',
                6 => 'vehicle_driver',
                7 => 'review_approver',
                8 => 'site_employee',
                1 => 'member',
                default => null,
            };
        }

        $lower = strtolower(trim((string) $token));
        if ($lower === '') {
            return null;
        }

        return match ($lower) {
            'draft_person', 'draft_man', 'draftsman', 'drafter', 'draftperson', 'draft man', 'draft person' => 'draft_person',
            'surveyor', 'survey_man', 'survey-man', 'survey_person', 'surveyman' => 'surveyor',
            'site_employee', 'execution' => 'site_employee',
            'vehicle_driver', 'driver', 'car_driver', 'truck_driver' => 'vehicle_driver',
            'project_admin', 'project-admin' => 'project_admin',
            'senior_survey_men', 'senior-survey-men', 'senior survey men', 'senior_survey_man', 'senior-survey-man', 'senior survey man' => 'senior_survey_men',
            'super_admin', 'superadmin' => 'super_admin',
            default => $lower,
        };
    }

    /**
     * Return accepted role slug aliases for a canonical or alias role slug.
     *
     * @return array<int, string>
     */
    public function aliasesForSlug(string $slug): array
    {
        $canonical = $this->normalizeRoleToken($slug) ?? strtolower(trim($slug));

        return match ($canonical) {
            'draft_person' => ['draft_person', 'draft_man', 'draftsman', 'drafter', 'draftperson'],
            'surveyor' => ['surveyor', 'survey_man', 'survey-man', 'survey_person'],
            'vehicle_driver' => ['vehicle_driver', 'driver'],
            'site_employee' => ['site_employee', 'execution'],
            'project_admin' => ['project_admin', 'project-admin'],
            'senior_survey_men' => ['senior_survey_men', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'],
            default => [$canonical],
        };
    }

    /**
     * Resolve target landing URL and session active_role for a Member.
     *
     * @return array{active_role: ?string, url: string}
     */
    public function resolveForMember(
        Member $member,
        ?int $fallbackRoleId = null,
        ?string $preferredSessionRole = null,
        ?string $defaultRouteName = null,
        bool $treatRoleThreeAsProjectAdmin = true
    ): array {
        $assignedRaw = $member->assigned_roles ?? [];
        $rawRoles = is_array($member->roles) ? $member->roles : [];

        $normalizedAssigned = array_values(array_filter(array_map(
            fn ($item) => $this->normalizeRoleToken($item),
            is_array($assignedRaw) ? $assignedRaw : []
        )));

        $normalizedRoleIds = array_values(array_filter(array_map(function ($item) use ($treatRoleThreeAsProjectAdmin) {
            if (is_numeric($item) && (int) $item === 3) {
                return $treatRoleThreeAsProjectAdmin ? 'project_admin' : 'member';
            }
            return $this->normalizeRoleToken($item);
        }, $rawRoles)));

        $allHeldRoles = array_values(array_unique(array_merge($normalizedAssigned, $normalizedRoleIds)));

        $hasAdminPrivilege = in_array(strtolower(trim((string) ($member->slug ?? ''))), ['admin', 'super-admin', 'super_admin'], true)
            || !empty(array_intersect($allHeldRoles, self::ADMIN_SLUGS))
            || $this->hasPreloadedAdminFlag($member);

        if ($preferredSessionRole !== null && trim($preferredSessionRole) !== '') {
            $normalizedSession = $this->normalizeRoleToken($preferredSessionRole);
            if ($normalizedSession !== null && (
                in_array($normalizedSession, $allHeldRoles, true)
                || ($hasAdminPrivilege && in_array($normalizedSession, self::ADMIN_SLUGS, true))
            )) {
                $sessionUrl = $this->routeForSlug($normalizedSession, $defaultRouteName);
                $isAdminPanel = in_array($normalizedSession, self::ADMIN_SLUGS, true);
                return [
                    'active_role' => $normalizedSession,
                    'url' => $this->resolvePermittedLandingUrl($member, $sessionUrl, $isAdminPanel, $normalizedSession),
                ];
            }
        }

        if ($hasAdminPrivilege) {
            if (in_array('senior_survey_men', $allHeldRoles, true) && !in_array('admin', $allHeldRoles, true) && !in_array('project_admin', $allHeldRoles, true)) {
                $adminSlug = 'senior_survey_men';
            } elseif (in_array('project_admin', $allHeldRoles, true) && !in_array('admin', $allHeldRoles, true)) {
                $adminSlug = 'project_admin';
            } else {
                $adminSlug = 'admin';
            }

            $defaultUrl = route('admin.dashboard');
            return [
                'active_role' => $adminSlug,
                'url' => $this->resolvePermittedLandingUrl($member, $defaultUrl, true, $adminSlug),
            ];
        }

        $fallbackSlug = $fallbackRoleId === 3
            ? ($treatRoleThreeAsProjectAdmin ? 'project_admin' : 'member')
            : $this->normalizeRoleToken($fallbackRoleId);

        $primaryRole = ($normalizedAssigned[0] ?? null);
        if ($primaryRole === 'member' && !empty($normalizedRoleIds)) {
            $nonMemberFromIds = collect($normalizedRoleIds)->first(fn ($slug) => $slug !== 'member');
            if ($nonMemberFromIds) {
                $primaryRole = $nonMemberFromIds;
            }
        }
        $primaryRole = $primaryRole ?? ($normalizedRoleIds[0] ?? $fallbackSlug);

        if ($primaryRole !== null && $primaryRole !== 'member') {
            $defaultUrl = $this->routeForSlug($primaryRole, $defaultRouteName);
            $isAdminPanel = in_array($primaryRole, self::ADMIN_SLUGS, true);
            return [
                'active_role' => $primaryRole,
                'url' => $this->resolvePermittedLandingUrl($member, $defaultUrl, $isAdminPanel, $primaryRole),
            ];
        }

        $fallbackUrl = $defaultRouteName ? route($defaultRouteName) : route('member.dashboard');

        return [
            'active_role' => $primaryRole,
            'url' => $this->resolvePermittedLandingUrl($member, $fallbackUrl, false, $primaryRole),
        ];
    }

    /**
     * Redirect the member to their preferred landing URL if permitted, otherwise to the
     * first ERP route they have permission to access, falling back to their profile page.
     */
    public function resolvePermittedLandingUrl(
        Member $member,
        string $defaultUrl,
        bool $isAdminPanel,
        ?string $activeRoleSlug = null
    ): string {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('construction_permissions')
                || \App\Models\Permission::query()->doesntExist()
            ) {
                return $defaultUrl;
            }

            $authSvc = app(\App\Services\Construction\ConstructionAuthorizationService::class);
            if ($authSvc->isProjectOwner($member)) {
                return $defaultUrl;
            }

            $previousRole = session('active_role');
            if ($activeRoleSlug !== null && $activeRoleSlug !== '') {
                session(['active_role' => $activeRoleSlug]);
                \App\Services\Construction\ConstructionAuthorizationService::clearInMemoryCaches();
            }

            try {
                $userPerms = $authSvc->permissionsFor($member);
                if (empty($userPerms)) {
                    return $this->safeProfileFallbackUrl($isAdminPanel, $defaultUrl);
                }

                $defaultRoutePerms = $this->requiredPermissionsForLandingUrl($defaultUrl);
                if ($defaultRoutePerms === [] || $authSvc->matchesAnyPermission($userPerms, $defaultRoutePerms)) {
                    return $defaultUrl;
                }

                $candidates = $isAdminPanel
                    ? [
                        ['admin.construction.dashboard', ['dashboard.view']],
                        ['admin.construction.projects.index', ['project.view', 'project.manage']],
                        ['admin.construction.attendance.index', ['attendance.view', 'attendance.review', 'attendance.details', 'attendance.manage']],
                        ['admin.construction.vehicles.index', ['vehicle_tracking.view', 'vehicle_tracking.manage', 'vehicle_assignment.manage']],
                        ['admin.construction.fuel.index', ['fuel_entry.view', 'fuel_entry.verify', 'fuel_entry.details']],
                        ['admin.construction.equipment.index', ['equipment_tracking.view', 'equipment_tracking.manage', 'equipment_allocation.manage', 'equipment_usage.manage']],
                        ['admin.construction.billing.index', ['billing.view', 'billing.manage', 'billing_invoice.manage', 'billing_payment.manage']],
                        ['admin.construction.handover.index', ['handover.view', 'handover.manage', 'project_closure.manage']],
                        ['super.construction.clients.index', ['client.view', 'client.manage']],
                        ['super.employees.list', ['employee.view', 'employee.manage']],
                        ['super.vehicles.list', ['vehicle.view', 'vehicle.manage']],
                        ['super.equipment.categories.list', ['equipment_category.view', 'equipment_category.manage']],
                        ['super.equipment.list', ['equipment.view', 'equipment.manage']],
                        ['super.audit_logs.index', ['audit_log.view', 'audit_log.manage', 'activity_log.view']],
                        ['super.role.list', ['role.view', 'role.manage', 'role.assign_permissions', 'role.create', 'role.edit']],
                    ]
                    : [
                        ['member.construction.dashboard', ['dashboard.view']],
                        ['member.construction.projects.index', ['project.view', 'project.manage', 'drafting.manage']],
                        ['member.construction.execution.index', ['execution_task.manage', 'dpr.manage', 'attendance.manage', 'drafting.manage']],
                        ['member.construction.attendance.index', ['attendance.view', 'attendance.review', 'attendance.details', 'attendance.manage', 'attendance.mark']],
                        ['member.construction.vehicles.index', ['vehicle_tracking.view', 'vehicle_tracking.manage', 'vehicle.view', 'vehicle.manage']],
                        ['member.construction.equipment.index', ['equipment_tracking.view', 'equipment_tracking.manage', 'equipment_allocation.manage', 'equipment_usage.manage', 'equipment.view', 'equipment.manage']],
                        ['member.construction.handover.index', ['handover.view', 'handover.manage', 'project_closure.manage']],
                        ['super.construction.billing.index', ['billing.view', 'billing.manage', 'billing_invoice.manage', 'billing_payment.manage']],
                        ['super.construction.clients.index', ['client.view', 'client.manage']],
                        ['super.employees.list', ['employee.view', 'employee.manage']],
                        ['super.vehicles.list', ['vehicle.view', 'vehicle.manage']],
                        ['super.construction.fuel.index', ['fuel_entry.view', 'fuel_entry.verify', 'fuel_entry.details']],
                        ['super.equipment.categories.list', ['equipment_category.view', 'equipment_category.manage']],
                        ['super.equipment.list', ['equipment.view', 'equipment.manage']],
                        ['super.audit_logs.index', ['audit_log.view', 'audit_log.manage', 'activity_log.view']],
                        ['super.role.list', ['role.view', 'role.manage', 'role.assign_permissions', 'role.create', 'role.edit']],
                    ];

                foreach ($candidates as [$routeName, $requiredPerms]) {
                    if ($authSvc->matchesAnyPermission($userPerms, $requiredPerms)) {
                        try {
                            return route($routeName);
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                }

                return $this->safeProfileFallbackUrl($isAdminPanel, $defaultUrl);
            } finally {
                if ($activeRoleSlug !== null && $activeRoleSlug !== '') {
                    if ($previousRole === null) {
                        session()->forget('active_role');
                    } else {
                        session(['active_role' => $previousRole]);
                    }
                    \App\Services\Construction\ConstructionAuthorizationService::clearInMemoryCaches();
                }
            }
        } catch (\Throwable) {
            return $defaultUrl;
        }
    }

    /**
     * @return array<int, string>
     */
    private function requiredPermissionsForLandingUrl(string $url): array
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?? '');

        return match (true) {
            str_contains($path, '/admin/dashboard'),
            str_contains($path, '/admin/construction/dashboard'),
            str_contains($path, '/member/dashboard'),
            str_contains($path, '/member/construction/dashboard') => ['dashboard.view'],
            str_contains($path, '/member/construction/execution') => ['execution_task.manage', 'dpr.manage', 'attendance.manage', 'drafting.manage'],
            str_contains($path, '/member/construction/vehicles') => ['vehicle_tracking.view', 'vehicle_tracking.manage', 'vehicle.view', 'vehicle.manage'],
            str_contains($path, '/member/construction/projects') => ['project.view', 'project.manage', 'dashboard.view', 'drafting.manage', 'execution_task.manage', 'dpr.manage', 'attendance.manage'],
            str_contains($path, '/admin/construction/projects') => ['project.view', 'project.manage'],
            default => [],
        };
    }

    private function safeProfileFallbackUrl(bool $isAdminPanel, string $defaultUrl): string
    {
        $profileRoute = $isAdminPanel ? 'admin.profile' : 'member.profile';
        try {
            return route($profileRoute);
        } catch (\Throwable) {
            return $defaultUrl;
        }
    }

    public function routeForSlug(string $normalizedSlug, ?string $defaultRouteName = null): string
    {
        return match ($normalizedSlug) {
            'surveyor' => route('member.construction.dashboard', ['role' => 'surveyor']),
            'site_employee' => route('member.construction.execution.index'),
            'vehicle_driver' => route('member.construction.vehicles.index'),
            'draft_person' => route('member.construction.projects.index'),
            'admin', 'project_admin', 'senior_survey_men', 'super_admin' => route('admin.dashboard'),
            'member' => $defaultRouteName ? route($defaultRouteName) : route('member.construction.dashboard', ['role' => 'member']),
            default => route('member.construction.dashboard', ['role' => $normalizedSlug]),
        };
    }

    private function hasPreloadedAdminFlag(Member $member): bool
    {
        $rawAttrs = $member->getAttributes();
        if (array_key_exists('is_admin', $rawAttrs)) {
            return (bool) $rawAttrs['is_admin'];
        }

        return false;
    }
}
