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
                return [
                    'active_role' => $normalizedSession,
                    'url' => $this->routeForSlug($normalizedSession, $defaultRouteName),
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

            return [
                'active_role' => $adminSlug,
                'url' => route('admin.dashboard'),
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
            return [
                'active_role' => $primaryRole,
                'url' => $this->routeForSlug($primaryRole, $defaultRouteName),
            ];
        }

        $fallbackUrl = $defaultRouteName ? route($defaultRouteName) : route('member.dashboard');

        return [
            'active_role' => $primaryRole,
            'url' => $fallbackUrl,
        ];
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
