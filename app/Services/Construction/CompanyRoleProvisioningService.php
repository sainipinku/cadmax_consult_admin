<?php

namespace App\Services\Construction;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\ConstructionDefaultRolePermissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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

        // Also include any other default roles from the legacy `roles` table
        $legacyDefaultRoles = Role::where('is_default', 1)->orWhere('status', 1)->get();
        foreach ($legacyDefaultRoles as $legacyRole) {
            $slug = strtolower(trim($legacyRole->slug));
            if (!in_array($slug, ['member', 'client'], true) && !$templateRoles->has($slug)) {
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

    /**
     * Resolve expected permission IDs for a role from the canonical matrix / DB permissions.
     *
     * @param array<string, int> $permIdBySlug
     * @return array<int, int>
     */
    protected function resolveMatrixPermissionIdsForRole(string $slug, array $permIdBySlug = []): array
    {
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

        if (in_array($slug, ['project_admin', 'admin'], true)) {
            $corePermIds = $this->coreAdminPermissionsQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
            return array_values(array_unique(array_merge($corePermIds, $matrixPermIds)));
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
        foreach ([
            'account' => 'Account',
            'manager' => 'Manager',
            'senior_survey_men' => 'Senior Survey Men',
        ] as $slug => $name) {
            Role::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'status' => 1,
                    'is_default' => 1,
                    'super_admin_id' => null,
                    'created_by' => 1,
                ]
            );
        }

        if ($syncExistingCompanies) {
            foreach (Company::pluck('id') as $companyId) {
                $this->syncCompanyDefaultRoles((int) $companyId, true);
            }
        }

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

        // 3. Sync all senior_survey_men roles (same non-tenant permissions as admin, strictly excluding project.create)
        $seniorSurveyRoles = ConstructionRole::where('slug', 'senior_survey_men')->get();
        if ($seniorSurveyRoles->isNotEmpty()) {
            $projectCreateId = Permission::where('slug', 'project.create')->value('id');
            $seniorPermIds = $projectCreateId
                ? array_values(array_diff($coreAdminPermIds, [(int) $projectCreateId]))
                : $coreAdminPermIds;

            foreach ($seniorSurveyRoles as $role) {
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

        \App\Services\Performance\ReferenceCatalogCache::forgetConstructionRoles();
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

