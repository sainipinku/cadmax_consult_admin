<?php

namespace App\Services\Construction;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\ConstructionDefaultRolePermissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class CompanyRoleProvisioningService
{
    /**
     * Core system roles that must exist for every construction company.
     *
     * @var array<string, string>
     */
    protected array $defaultTemplateRoles = [
        'project_admin' => 'Project Admin',
        'manager' => 'Manager',
        'account' => 'Account',
        'surveyor' => 'Surveyor',
        'draft_person' => 'Draft Person',
        'vehicle_driver' => 'Vehicle Driver',
        'review_approver' => 'Review Approver',
        'site_employee' => 'Site Employee',
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
        'senior_survey_men' => 'Senior Survey Men',
    ];

    /**
     * Ensure all global template construction roles (company_id = null) and core default roles exist.
     */
    protected function ensureGlobalTemplateRolesExist(): Collection
    {
        $templateRoles = ConstructionRole::whereNull('company_id')->get()->keyBy('slug');

        foreach ($this->defaultTemplateRoles as $slug => $name) {
            if (!$templateRoles->has($slug)) {
                $isSystem = !in_array($slug, ['admin'], true);
                $templateRole = ConstructionRole::firstOrCreate(
                    ['company_id' => null, 'slug' => $slug],
                    [
                        'name' => $name,
                        'description' => "System default {$name} role",
                        'is_system_role' => $isSystem,
                        'status' => 'active',
                    ]
                );
                $templateRoles->put($slug, $templateRole);
            }
        }

        // Also include any other default roles from the legacy `roles` table (never leak custom roles into global templates)
        $legacyDefaultRoles = Role::where('is_default', 1)->get();
        foreach ($legacyDefaultRoles as $legacyRole) {
            $slug = strtolower(trim($legacyRole->slug));
            $nameLower = strtolower(trim((string) $legacyRole->name));
            if (
                !in_array($slug, ['member', 'client', 'senior-survey-men', 'senior_survey_man', 'senior-survey-man'], true)
                && !in_array($nameLower, ['senior survey man', 'senior survey men'], true)
                && !$templateRoles->has($slug)
            ) {
                $templateRole = ConstructionRole::firstOrCreate(
                    ['company_id' => null, 'slug' => $slug],
                    [
                        'name' => $legacyRole->name,
                        'description' => "Template {$legacyRole->name} role",
                        'is_system_role' => false,
                        'status' => 'active',
                    ]
                );
                $templateRoles->put($slug, $templateRole);
            }
        }

        return $templateRoles;
    }

    protected function normalizeRoleSlug(string $slug): string
    {
        $normalized = strtolower(trim($slug));

        return match ($normalized) {
            'senior-survey-men',
            'senior_survey_man',
            'senior-survey-man',
            'senior survey men',
            'senior survey man' => 'senior_survey_men',
            default => $normalized,
        };
    }

    /**
     * Resolve expected permission IDs for a role from the canonical matrix / DB permissions.
     *
     * @param array<string, int> $permIdBySlug
     * @return array<int, int>
     */
    protected function resolveMatrixPermissionIdsForRole(string $slug, array $permIdBySlug = []): array
    {
        $slug = $this->normalizeRoleSlug($slug);

        if (in_array($slug, ['super_admin', 'superadmin'], true)) {
            return Permission::pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $lookup = $permIdBySlug ?: Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();
        $matrixPermIds = [];
        foreach (ConstructionDefaultRolePermissions::permissionSlugsForRole($slug) as $permSlug) {
            if (isset($lookup[$permSlug])) {
                $matrixPermIds[] = (int) $lookup[$permSlug];
            }
        }

        if (in_array($slug, ['project_admin', 'admin', 'senior_survey_men'], true)) {
            $corePermIds = $this->coreAdminPermissionsQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $matrixPermIds = array_values(array_unique(array_merge($corePermIds, $matrixPermIds)));
        }

        $excludedSlugs = ConstructionDefaultRolePermissions::excludedPermissionSlugsForRole($slug);
        if ($excludedSlugs !== []) {
            $excludedIds = array_values(array_filter(array_map(
                static fn (string $exSlug): ?int => isset($lookup[$exSlug]) ? (int) $lookup[$exSlug] : null,
                $excludedSlugs
            )));
            if ($excludedIds !== []) {
                $matrixPermIds = array_values(array_diff($matrixPermIds, $excludedIds));
            }
        }

        return array_values(array_unique($matrixPermIds));
    }

    /**
     * Resolve permission IDs matching Admin (for the given company if populated, else canonical matrix)
     * strictly excluding project.create.
     *
     * @param array<string, int> $permIdBySlug
     * @return array<int, int>
     */
    public function resolveAdminMinusProjectCreatePermissionIds(?int $companyId = null, array $permIdBySlug = []): array
    {
        $lookup = $permIdBySlug ?: Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();
        $targetIds = $this->resolveMatrixPermissionIdsForRole('senior_survey_men', $lookup);

        if ($companyId !== null) {
            $companyAdminRole = ConstructionRole::where('company_id', $companyId)
                ->where('slug', 'admin')
                ->first()
                ?? ConstructionRole::where('company_id', $companyId)
                    ->where('slug', 'project_admin')
                    ->first();

            if ($companyAdminRole) {
                $companyAdminPermIds = DB::table('construction_role_permissions')
                    ->where('role_id', $companyAdminRole->id)
                    ->pluck('permission_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                if ($companyAdminPermIds !== []) {
                    $targetIds = $companyAdminPermIds;
                }
            }
        }

        $projectCreateId = isset($lookup['project.create'])
            ? (int) $lookup['project.create']
            : (Permission::where('slug', 'project.create')->value('id') ?: null);

        if ($projectCreateId) {
            $targetIds = array_values(array_diff($targetIds, [(int) $projectCreateId]));
        }

        return array_values(array_unique(array_map('intval', $targetIds)));
    }

    /**
     * Ensure the default `senior_survey_men` role exists in `roles` and `construction_roles`
     * (global template + target/all companies) with Admin permissions strictly excluding `project.create`.
     */
    public function ensureSeniorSurveyMenProvisioned(
        ?int $companyId = null,
        bool $syncAllCompanies = false,
        bool $overwritePermissions = false
    ): void {
        $dirty = false;
        $creatorId = SuperAdmin::value('id') ?: 1;
        $permIdBySlug = Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();
        $hasPermissions = $permIdBySlug !== [];

        // 1. Ensure system `roles` table entry exists and is active/default
        $legacyRole = Role::withTrashed()->where('slug', 'senior_survey_men')->first();
        if ($legacyRole) {
            $needsUpdate = $legacyRole->trashed()
                || !$legacyRole->is_default
                || (int) $legacyRole->status !== 1
                || $legacyRole->super_admin_id !== null
                || $legacyRole->name !== 'Senior Survey Men';

            if ($legacyRole->trashed()) {
                $legacyRole->restore();
                $dirty = true;
            }
            if ($needsUpdate) {
                $legacyRole->update([
                    'name' => 'Senior Survey Men',
                    'status' => 1,
                    'is_default' => 1,
                    'super_admin_id' => null,
                ]);
                $dirty = true;
            }
        } else {
            $legacyRole = Role::create([
                'slug' => 'senior_survey_men',
                'name' => 'Senior Survey Men',
                'status' => 1,
                'is_default' => 1,
                'super_admin_id' => null,
                'created_by' => $creatorId,
            ]);
            $dirty = true;
        }

        // 2. Ensure global template ConstructionRole (company_id = null)
        $globalRole = ConstructionRole::withTrashed()
            ->whereNull('company_id')
            ->where('slug', 'senior_survey_men')
            ->first();

        $globalCreated = false;
        if ($globalRole) {
            if ($globalRole->trashed()) {
                $globalRole->restore();
                $dirty = true;
            }
            if ($globalRole->name !== 'Senior Survey Men' || !$globalRole->is_system_role || $globalRole->status !== 'active') {
                $globalRole->update([
                    'name' => 'Senior Survey Men',
                    'description' => 'Senior Survey Men administration access excluding project creation',
                    'is_system_role' => true,
                    'status' => 'active',
                ]);
                $dirty = true;
            }
        } else {
            $globalRole = ConstructionRole::create([
                'company_id' => null,
                'slug' => 'senior_survey_men',
                'name' => 'Senior Survey Men',
                'description' => 'Senior Survey Men administration access excluding project creation',
                'is_system_role' => true,
                'status' => 'active',
            ]);
            $globalCreated = true;
            $dirty = true;
        }

        if ($hasPermissions) {
            $globalPermCount = DB::table('construction_role_permissions')
                ->where('role_id', $globalRole->id)
                ->count();

            if ($globalCreated || $globalPermCount === 0 || $overwritePermissions) {
                $globalTargetIds = $this->resolveAdminMinusProjectCreatePermissionIds(null, $permIdBySlug);
                $this->attachRolePermissions($globalRole->id, $globalTargetIds, true);
                $dirty = true;
            }
        }

        // 3. Ensure company-scoped ConstructionRole rows
        $targetCompanyIds = $syncAllCompanies
            ? Company::pluck('id')->map(fn ($id) => (int) $id)->all()
            : ($companyId !== null ? [(int) $companyId] : []);

        foreach (array_values(array_unique(array_filter($targetCompanyIds))) as $targetCompanyId) {
            $companyRole = ConstructionRole::withTrashed()
                ->where('company_id', $targetCompanyId)
                ->where('slug', 'senior_survey_men')
                ->first();

            $companyCreated = false;
            if ($companyRole) {
                if ($companyRole->trashed()) {
                    $companyRole->restore();
                    $dirty = true;
                }
                if ($companyRole->name !== 'Senior Survey Men' || !$companyRole->is_system_role || $companyRole->status !== 'active') {
                    $companyRole->update([
                        'name' => 'Senior Survey Men',
                        'description' => 'Senior Survey Men administration access excluding project creation',
                        'is_system_role' => true,
                        'status' => 'active',
                    ]);
                    $dirty = true;
                }
            } else {
                $companyRole = ConstructionRole::create([
                    'company_id' => $targetCompanyId,
                    'slug' => 'senior_survey_men',
                    'name' => 'Senior Survey Men',
                    'description' => 'Senior Survey Men administration access excluding project creation',
                    'is_system_role' => true,
                    'status' => 'active',
                ]);
                $companyCreated = true;
                $dirty = true;
            }

            if ($hasPermissions) {
                $companyPermCount = DB::table('construction_role_permissions')
                    ->where('role_id', $companyRole->id)
                    ->count();

                if ($companyCreated || $companyPermCount === 0 || $overwritePermissions) {
                    $companyTargetIds = $this->resolveAdminMinusProjectCreatePermissionIds($targetCompanyId, $permIdBySlug);
                    $this->attachRolePermissions($companyRole->id, $companyTargetIds, true);
                    $dirty = true;
                }
            }
        }

        // 4. Merge & remove duplicate alias roles (e.g. "Senior Survey Man" / senior-survey-man)
        if ($this->deduplicateSeniorSurveyMenAliases($legacyRole, $globalRole)) {
            $dirty = true;
        }

        // 5. Clean up polluted super_admin assignments previously created by roles containing ID 1 (Member)
        if ($this->cleanupPollutedSuperAdminAssignments()) {
            $dirty = true;
        }

        if ($dirty) {
            ReferenceCatalogCache::forgetSystemRoles();
            ReferenceCatalogCache::forgetConstructionRoles();
            ConstructionAuthorizationService::clearInMemoryCaches();
        }
    }

    /**
     * Remove stray `super_admin` construction_member_role_assignments inserted onto regular Members
     * by the legacy seeder bug that matched `roles` JSON containing ID 1 (Member).
     */
    public function cleanupPollutedSuperAdminAssignments(): bool
    {
        if (!Schema::hasTable('construction_member_role_assignments') || !Schema::hasTable('members')) {
            return false;
        }

        $superAdminCRoleIds = ConstructionRole::withTrashed()
            ->whereIn('slug', ['super_admin', 'superadmin'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($superAdminCRoleIds === []) {
            return false;
        }

        $assignments = DB::table('construction_member_role_assignments')
            ->whereIn('role_id', $superAdminCRoleIds)
            ->where('status', 1)
            ->get(['id', 'member_id']);

        if ($assignments->isEmpty()) {
            return false;
        }

        $superAdminEmails = Schema::hasTable('super_admins')
            ? SuperAdmin::whereNotNull('email')
                ->pluck('email')
                ->map(fn ($e) => strtolower(trim((string) $e)))
                ->flip()
                ->all()
            : [];

        $genuineSuperLegacyIds = Schema::hasTable('roles')
            ? Role::withTrashed()
                ->whereIn('slug', ['super_admin', 'superadmin'])
                ->where('slug', '!=', 'member')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->reject(fn (int $id) => $id === 1)
                ->values()
                ->all()
            : [];

        $memberIds = $assignments->pluck('member_id')->map(fn ($id) => (int) $id)->unique()->all();
        $membersById = Member::withTrashed()
            ->whereIn('id', $memberIds)
            ->get(['id', 'slug', 'email', 'roles', 'designation'])
            ->keyBy('id');

        $dirty = false;
        foreach ($assignments as $assignment) {
            $member = $membersById->get((int) $assignment->member_id);
            if (!$member) {
                continue;
            }

            $slugLower = strtolower(trim((string) ($member->slug ?? '')));
            $emailLower = strtolower(trim((string) ($member->email ?? '')));
            $rawRoles = $member->getRawOriginal('roles');
            $roles = is_array($rawRoles) ? $rawRoles : (json_decode((string) ($rawRoles ?? ''), true) ?: []);
            $designation = $member->designation;
            $designationStr = strtolower(is_array($designation) ? implode(' ', $designation) : (string) ($designation ?? ''));

            $isGenuineSuperAdmin = in_array($slugLower, ['super-admin', 'super_admin', 'superadmin'], true)
                || ($emailLower !== '' && isset($superAdminEmails[$emailLower]))
                || in_array('super_admin', $roles, true)
                || in_array('superadmin', $roles, true)
                || str_contains($designationStr, 'super admin');

            if (!$isGenuineSuperAdmin && $genuineSuperLegacyIds !== []) {
                foreach ($roles as $r) {
                    if (is_numeric($r) && in_array((int) $r, $genuineSuperLegacyIds, true)) {
                        $isGenuineSuperAdmin = true;
                        break;
                    }
                }
            }

            if (!$isGenuineSuperAdmin) {
                DB::table('construction_member_role_assignments')
                    ->where('id', $assignment->id)
                    ->delete();
                Member::clearInstanceCacheForMember((int) $member->id);
                $dirty = true;
            }
        }

        return $dirty;
    }

    /**
     * Merge any duplicate "Senior Survey Man" / alias roles into the canonical `senior_survey_men` role
     * and force-delete the duplicates so Role Management always shows exactly ONE default Senior Survey Men role.
     */
    public function deduplicateSeniorSurveyMenAliases(Role $canonicalLegacyRole, ConstructionRole $canonicalGlobalRole): bool
    {
        $dirty = false;
        $aliasSlugs = ['senior-survey-men', 'senior_survey_man', 'senior-survey-man'];
        $aliasNames = ['senior survey man', 'senior survey men'];
        $permIdBySlug = Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();

        $dupConstructionRoles = ConstructionRole::withTrashed()
            ->where('slug', '!=', 'senior_survey_men')
            ->where(function ($q) use ($aliasSlugs, $aliasNames) {
                $q->whereIn(DB::raw('LOWER(slug)'), $aliasSlugs)
                  ->orWhereIn(DB::raw('LOWER(TRIM(name))'), $aliasNames);
            })
            ->get();

        foreach ($dupConstructionRoles as $dupCRole) {
            $targetCRole = $canonicalGlobalRole;
            if ($dupCRole->company_id !== null) {
                $targetCompanyId = (int) $dupCRole->company_id;
                $targetCRole = ConstructionRole::withTrashed()
                    ->where('company_id', $targetCompanyId)
                    ->where('slug', 'senior_survey_men')
                    ->first();

                if ($targetCRole && $targetCRole->trashed()) {
                    $targetCRole->restore();
                }

                if (!$targetCRole) {
                    $targetCRole = ConstructionRole::create([
                        'company_id' => $targetCompanyId,
                        'slug' => 'senior_survey_men',
                        'name' => 'Senior Survey Men',
                        'description' => 'Senior Survey Men administration access excluding project creation',
                        'is_system_role' => true,
                        'status' => 'active',
                    ]);
                }

                if ($permIdBySlug !== [] && DB::table('construction_role_permissions')->where('role_id', $targetCRole->id)->count() === 0) {
                    $targetIds = $this->resolveAdminMinusProjectCreatePermissionIds($targetCompanyId, $permIdBySlug);
                    $this->attachRolePermissions($targetCRole->id, $targetIds, true);
                }
            }

            if (Schema::hasTable('construction_member_role_assignments')) {
                $dupAssignments = DB::table('construction_member_role_assignments')
                    ->where('role_id', $dupCRole->id)
                    ->get();

                foreach ($dupAssignments as $assignment) {
                    $existingQuery = DB::table('construction_member_role_assignments')
                        ->where('member_id', $assignment->member_id)
                        ->where('role_id', $targetCRole->id);
                    if ($assignment->project_id === null) {
                        $existingQuery->whereNull('project_id');
                    } else {
                        $existingQuery->where('project_id', $assignment->project_id);
                    }
                    $existing = $existingQuery->first();

                    if ($existing) {
                        if ((int) $assignment->status === 1 && (int) $existing->status !== 1) {
                            DB::table('construction_member_role_assignments')
                                ->where('id', $existing->id)
                                ->update(['status' => 1, 'updated_at' => now()]);
                        }
                        DB::table('construction_member_role_assignments')->where('id', $assignment->id)->delete();
                    } else {
                        DB::table('construction_member_role_assignments')
                            ->where('id', $assignment->id)
                            ->update(['role_id' => $targetCRole->id, 'updated_at' => now()]);
                    }
                }
            }

            if (Schema::hasTable('construction_project_team_members')) {
                $dupTeamRows = DB::table('construction_project_team_members')
                    ->where('role_id', $dupCRole->id)
                    ->get();

                foreach ($dupTeamRows as $teamRow) {
                    $existingTeam = DB::table('construction_project_team_members')
                        ->where('project_id', $teamRow->project_id)
                        ->where('member_id', $teamRow->member_id)
                        ->where('role_id', $targetCRole->id)
                        ->first();

                    if ($existingTeam) {
                        if ($teamRow->status === 'active' && $existingTeam->status !== 'active') {
                            DB::table('construction_project_team_members')
                                ->where('id', $existingTeam->id)
                                ->update(['status' => 'active', 'updated_at' => now()]);
                        }
                        DB::table('construction_project_team_members')->where('id', $teamRow->id)->delete();
                    } else {
                        DB::table('construction_project_team_members')
                            ->where('id', $teamRow->id)
                            ->update(['role_id' => $targetCRole->id, 'updated_at' => now()]);
                    }
                }
            }

            DB::table('construction_role_permissions')->where('role_id', $dupCRole->id)->delete();
            $dupCRole->forceDelete();
            $dirty = true;
        }

        $dupLegacyRoles = Role::withTrashed()
            ->where('slug', '!=', 'senior_survey_men')
            ->where(function ($q) use ($aliasSlugs, $aliasNames) {
                $q->whereIn(DB::raw('LOWER(slug)'), $aliasSlugs)
                  ->orWhereIn(DB::raw('LOWER(TRIM(name))'), $aliasNames);
            })
            ->get();

        if ($dupLegacyRoles->isNotEmpty()) {
            $dupLegacyIds = $dupLegacyRoles->pluck('id')->map(fn ($id) => (int) $id)->all();

            if (Schema::hasTable('members')) {
                $members = Member::withTrashed()->get(['id', 'roles', 'created_by', 'company_name']);
                foreach ($members as $member) {
                    $rawRoles = $member->roles;
                    if (!is_array($rawRoles) || $rawRoles === []) {
                        continue;
                    }

                    $changed = false;
                    $updatedRoles = [];
                    foreach ($rawRoles as $entry) {
                        if (is_numeric($entry) && in_array((int) $entry, $dupLegacyIds, true)) {
                            $updatedRoles[] = (int) $canonicalLegacyRole->id;
                            $changed = true;
                        } elseif (is_string($entry) && in_array(strtolower(trim($entry)), array_merge($aliasSlugs, $aliasNames), true)) {
                            $updatedRoles[] = (int) $canonicalLegacyRole->id;
                            $changed = true;
                        } else {
                            $updatedRoles[] = $entry;
                        }
                    }

                    if ($changed) {
                        $updatedRoles = array_values(array_unique($updatedRoles, SORT_REGULAR));
                        $member->forceFill(['roles' => $updatedRoles])->saveQuietly();
                        Member::clearInstanceCacheForMember((int) $member->id);

                        if (Schema::hasTable('construction_member_role_assignments')) {
                            $memberCompanyId = null;
                            if ($member->created_by) {
                                $memberCompanyId = SuperAdmin::where('id', $member->created_by)->value('company_id');
                            }
                            if (!$memberCompanyId && !empty($member->company_name)) {
                                $memberCompanyId = Company::where('name', $member->company_name)->value('id');
                            }

                            $targetCRoleForMember = $memberCompanyId
                                ? (ConstructionRole::where('company_id', (int) $memberCompanyId)->where('slug', 'senior_survey_men')->first() ?? $canonicalGlobalRole)
                                : $canonicalGlobalRole;

                            $existingNullAssign = DB::table('construction_member_role_assignments')
                                ->where('member_id', $member->id)
                                ->where('role_id', $targetCRoleForMember->id)
                                ->whereNull('project_id')
                                ->first();

                            if ($existingNullAssign) {
                                if ((int) $existingNullAssign->status !== 1) {
                                    DB::table('construction_member_role_assignments')
                                        ->where('id', $existingNullAssign->id)
                                        ->update(['status' => 1, 'updated_at' => now()]);
                                }
                            } else {
                                DB::table('construction_member_role_assignments')->insert([
                                    'member_id' => $member->id,
                                    'role_id' => $targetCRoleForMember->id,
                                    'project_id' => null,
                                    'status' => 1,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                            }
                        }
                    }
                }
            }

            foreach ($dupLegacyRoles as $dupLegacyRole) {
                $dupLegacyRole->forceDelete();
                $dirty = true;
            }
        }

        return $dirty;
    }

    /**
     * Insert missing permission rows cleanly into construction_role_permissions.
     *
     * @param array<int, int> $permissionIds
     */
    protected function attachRolePermissions(int $roleId, array $permissionIds, bool $replaceAll = false): void
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $permissionIds)));
        $existingIds = DB::table('construction_role_permissions')
            ->where('role_id', $roleId)
            ->pluck('permission_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($replaceAll) {
            $toRemove = array_diff($existingIds, $normalizedIds);
            if (!empty($toRemove)) {
                DB::table('construction_role_permissions')
                    ->where('role_id', $roleId)
                    ->whereIn('permission_id', $toRemove)
                    ->delete();
            }
        }

        $toInsert = array_diff($normalizedIds, $existingIds);
        if (!empty($toInsert)) {
            $rows = [];
            $now = now();
            foreach ($toInsert as $permId) {
                $rows[] = [
                    'role_id' => $roleId,
                    'permission_id' => $permId,
                    'surface' => 'both',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('construction_role_permissions')->insert($rows);
        }
    }

    /**
     * Provision and clone all system template roles and their permissions for a specific company.
     *
     * @param int $companyId
     * @return array<string, ConstructionRole>
     */
    public function provisionCompanyRoles(int $companyId, bool $overwriteExisting = false): array
    {
        $provisionedRoles = [];
        $templateRoles = $this->ensureGlobalTemplateRolesExist();
        $permIdBySlug = Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();

        // Clone each template role for the target company
        foreach ($templateRoles as $slug => $templateRole) {
            $companyRole = ConstructionRole::firstOrCreate(
                [
                    'company_id' => $companyId,
                    'slug' => $templateRole->slug,
                ],
                [
                    'name' => $templateRole->name,
                    'description' => $templateRole->description,
                    'is_system_role' => $templateRole->is_system_role,
                    'status' => 'active',
                ]
            );

            $existingPermissionIds = DB::table('construction_role_permissions')
                ->where('role_id', $companyRole->id)
                ->pluck('permission_id')
                ->all();

            $isElevatedRole = in_array($slug, ['super_admin', 'superadmin', 'project_admin', 'admin'], true);

            // Preserve custom permission adjustments made on already-existing company roles unless overwrite requested
            $shouldPopulate = $overwriteExisting
                || $companyRole->wasRecentlyCreated
                || $existingPermissionIds === []
                || $isElevatedRole;

            if ($shouldPopulate) {
                if (ConstructionDefaultRolePermissions::hasDefaultMatrixForRole($slug)) {
                    $targetPermissionIds = $this->resolveMatrixPermissionIdsForRole($slug, $permIdBySlug);
                } else {
                    $targetPermissionIds = DB::table('construction_role_permissions')
                        ->where('role_id', $templateRole->id)
                        ->pluck('permission_id')
                        ->all();
                }

                if ($isElevatedRole && !$overwriteExisting) {
                    $templateFallbackIds = DB::table('construction_role_permissions')
                        ->where('role_id', $templateRole->id)
                        ->pluck('permission_id')
                        ->all();
                    $targetPermissionIds = array_values(array_unique(array_merge($targetPermissionIds, $templateFallbackIds)));
                }

                $this->attachRolePermissions(
                    $companyRole->id,
                    $targetPermissionIds,
                    $overwriteExisting && !$isElevatedRole
                );
            }

            $provisionedRoles[$slug] = $companyRole;
        }

        Log::info("[CompanyRoleProvisioningService] Successfully provisioned " . count($provisionedRoles) . " roles for company ID {$companyId}");
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        return $provisionedRoles;
    }

    /**
     * Synchronize global template roles (company_id = null) and system default role rows
     * to match the canonical default matrix, optionally overwriting existing company defaults.
     */
    public function syncGlobalTemplateRolePermissions(bool $syncExistingCompanies = false): void
    {
        $templateRoles = $this->ensureGlobalTemplateRolesExist();
        $permIdBySlug = Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();

        foreach ($templateRoles as $slug => $templateRole) {
            if (!ConstructionDefaultRolePermissions::hasDefaultMatrixForRole($slug)) {
                continue;
            }

            $targetIds = $this->resolveMatrixPermissionIdsForRole($slug, $permIdBySlug);
            $this->attachRolePermissions($templateRole->id, $targetIds, true);
        }

        // Ensure default roles exist cleanly in `roles` table for Role Management visibility
        $creatorId = SuperAdmin::value('id') ?: 1;
        foreach ([
            'account' => 'Account',
            'manager' => 'Manager',
            'senior_survey_men' => 'Senior Survey Men',
        ] as $slug => $name) {
            $legacyRole = Role::withTrashed()->where('slug', $slug)->first();
            if ($legacyRole) {
                if ($legacyRole->trashed()) {
                    $legacyRole->restore();
                }
                if (!$legacyRole->is_default || (int) $legacyRole->status !== 1 || $legacyRole->super_admin_id !== null) {
                    $legacyRole->update([
                        'name' => $name,
                        'status' => 1,
                        'is_default' => 1,
                        'super_admin_id' => null,
                    ]);
                }
            } else {
                Role::create([
                    'slug' => $slug,
                    'name' => $name,
                    'status' => 1,
                    'is_default' => 1,
                    'super_admin_id' => null,
                    'created_by' => $creatorId,
                ]);
            }
        }

        // Backfill missing senior_survey_men roles across existing companies (preserving custom edits unless overwriting)
        $this->ensureSeniorSurveyMenProvisioned(null, syncAllCompanies: true, overwritePermissions: $syncExistingCompanies);

        if ($syncExistingCompanies) {
            foreach (Company::pluck('id') as $companyId) {
                $this->syncCompanyDefaultRoles((int) $companyId, true);
            }
        }

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    /**
     * Synchronize default role permissions for one company against the canonical matrix.
     *
     * @return array<string, ConstructionRole>
     */
    public function syncCompanyDefaultRoles(int $companyId, bool $overwriteExisting = true): array
    {
        return $this->provisionCompanyRoles($companyId, $overwriteExisting);
    }

    /**
     * Synchronize and backfill all permissions to every Super Admin and Admin role across all companies.
     */
    public function syncAllSuperAdminAndAdminPermissions(): void
    {
        $allPermissions = Permission::all();
        $allPermIds = $allPermissions->pluck('id')->toArray();

        // 1. Sync all super_admin roles (both global and company-scoped)
        $superAdminRoles = ConstructionRole::whereIn('slug', ['super_admin', 'superadmin'])->get();
        foreach ($superAdminRoles as $role) {
            foreach ($allPermIds as $permId) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permId],
                    ['surface' => 'both', 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        // 2. Sync all admin & project_admin roles (both global and company-scoped)
        $adminRoles = ConstructionRole::whereIn('slug', ['admin', 'project_admin'])->get();
        $coreAdminPermIds = $this->coreAdminPermissionsQuery()->pluck('id')->toArray();
        $templatePermsBySlug = [];
        foreach (['admin', 'project_admin'] as $adminSlug) {
            $globalTemplate = ConstructionRole::whereNull('company_id')->where('slug', $adminSlug)->first();
            $templatePermsBySlug[$adminSlug] = $globalTemplate
                ? DB::table('construction_role_permissions')
                    ->where('role_id', $globalTemplate->id)
                    ->pluck('permission_id')
                    ->toArray()
                : [];
        }

        foreach ($adminRoles as $role) {
            $permIdsForRole = array_values(array_unique(array_merge(
                $coreAdminPermIds,
                $templatePermsBySlug[$role->slug] ?? []
            )));

            foreach ($permIdsForRole as $permId) {
                DB::table('construction_role_permissions')->updateOrInsert(
                    ['role_id' => $role->id, 'permission_id' => $permId],
                    ['surface' => 'both', 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        // 3. Ensure & sync all senior_survey_men roles (same permissions as admin, strictly excluding project.create)
        $this->ensureSeniorSurveyMenProvisioned(null, syncAllCompanies: true, overwritePermissions: false);
        $seniorSurveyRoles = ConstructionRole::where('slug', 'senior_survey_men')->get();
        if ($seniorSurveyRoles->isNotEmpty()) {
            $permIdBySlug = Permission::pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();
            $projectCreateId = $permIdBySlug['project.create'] ?? Permission::where('slug', 'project.create')->value('id');

            foreach ($seniorSurveyRoles as $role) {
                $seniorPermIds = $this->resolveAdminMinusProjectCreatePermissionIds(
                    $role->company_id !== null ? (int) $role->company_id : null,
                    $permIdBySlug
                );
                if ($seniorPermIds === []) {
                    $seniorPermIds = $projectCreateId
                        ? array_values(array_diff($coreAdminPermIds, [(int) $projectCreateId]))
                        : $coreAdminPermIds;
                }

                foreach ($seniorPermIds as $permId) {
                    DB::table('construction_role_permissions')->updateOrInsert(
                        ['role_id' => $role->id, 'permission_id' => $permId],
                        ['surface' => 'both', 'created_at' => now(), 'updated_at' => now()]
                    );
                }

                if ($projectCreateId) {
                    DB::table('construction_role_permissions')
                        ->where('role_id', $role->id)
                        ->where('permission_id', (int) $projectCreateId)
                        ->delete();
                }
            }
        }

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    /**
     * Query builder for all tenant-safe admin and project_admin permissions.
     */
    protected function coreAdminPermissionsQuery()
    {
        return Permission::where(function ($q) {
            $q->where('slug', 'like', 'fuel_entry.%')
              ->orWhere('slug', 'like', 'attendance.%')
              ->orWhere('slug', 'like', 'project.%')
              ->orWhere('slug', 'like', 'project_team.%')
              ->orWhere('slug', 'like', 'project_budget.%')
              ->orWhere('slug', 'like', 'project_closure.%')
              ->orWhere('slug', 'like', 'vehicle.%')
              ->orWhere('slug', 'like', 'vehicle_assignment.%')
              ->orWhere('slug', 'like', 'vehicle_tracking.%')
              ->orWhere('slug', 'like', 'dashboard.%')
              ->orWhere('slug', 'like', 'audit_log.%')
              ->orWhere('slug', 'like', 'activity_log.%')
              ->orWhere('slug', 'like', 'super_admin.%')
              ->orWhere('slug', 'like', 'employee.%')
              ->orWhere('slug', 'like', 'client.%')
              ->orWhere('slug', 'like', 'role.%')
              ->orWhere('slug', 'like', 'survey%')
              ->orWhere('slug', 'like', 'drafting.%')
              ->orWhere('slug', 'like', 'drawing_approval.%')
              ->orWhere('slug', 'like', 'execution%')
              ->orWhere('slug', 'like', 'task.%')
              ->orWhere('slug', 'like', 'dpr.%')
              ->orWhere('slug', 'like', 'equipment%')
              ->orWhere('slug', 'like', 'vendor.%')
              ->orWhere('slug', 'like', 'material%')
              ->orWhere('slug', 'like', 'purchase_%')
              ->orWhere('slug', 'like', 'billing%')
              ->orWhere('slug', 'like', 'handover.%')
              ->orWhere('slug', 'like', 'document.%')
              ->orWhereIn('slug', [
                  'drawing_approval.assign_admin',
                  'drawing_approval.view',
                  'drawing_approval.approve',
              ]);
        })->where('slug', 'not like', 'company.%')
          ->where('slug', 'not like', 'approval_request.%');
    }

    /**
     * Backfill all existing companies that do not yet have scoped construction roles.
     *
     * @return array<int, int> [company_id => roles_count]
     */
    public function backfillAllCompanies(): array
    {
        $companies = Company::all();
        $results = [];

        foreach ($companies as $company) {
            $roles = $this->provisionCompanyRoles($company->id);
            $results[$company->id] = count($roles);
        }

        return $results;
    }
}

