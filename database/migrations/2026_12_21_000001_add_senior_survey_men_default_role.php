<?php

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\ConstructionDefaultRolePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('construction_roles') || ! Schema::hasTable('construction_permissions')) {
            return;
        }

        if (Schema::hasTable('roles')) {
            $existingRole = DB::table('roles')->where('slug', 'senior_survey_men')->first();
            if ($existingRole) {
                DB::table('roles')
                    ->where('id', $existingRole->id)
                    ->update([
                        'name' => 'Senior Survey Men',
                        'status' => 1,
                        'is_default' => 1,
                        'super_admin_id' => null,
                        'deleted_at' => null,
                        'updated_at' => now(),
                    ]);
            } else {
                Role::firstOrCreate(
                    ['slug' => 'senior_survey_men'],
                    [
                        'uuid' => (string) Str::uuid(),
                        'name' => 'Senior Survey Men',
                        'status' => 1,
                        'is_default' => 1,
                        'super_admin_id' => null,
                        'created_by' => 1,
                    ]
                );
            }
        }

        $now = now();
        $globalRole = ConstructionRole::withTrashed()
            ->whereNull('company_id')
            ->where('slug', 'senior_survey_men')
            ->first();

        if ($globalRole) {
            if ($globalRole->trashed()) {
                $globalRole->restore();
            }
            $globalRole->update([
                'name' => 'Senior Survey Men',
                'description' => 'Senior Survey Men administration access excluding project creation',
                'is_system_role' => true,
                'status' => 'active',
            ]);
        } else {
            $globalRole = ConstructionRole::create([
                'company_id' => null,
                'slug' => 'senior_survey_men',
                'name' => 'Senior Survey Men',
                'description' => 'Senior Survey Men administration access excluding project creation',
                'is_system_role' => true,
                'status' => 'active',
            ]);
        }

        $allowedSlugs = ConstructionDefaultRolePermissions::permissionSlugsForRole('senior_survey_men');
        $permIds = Permission::whereIn('slug', $allowedSlugs)
            ->where('slug', '!=', 'project.create')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Also include any non-tenant admin permissions already present in DB (e.g. notification/fuel/attendance) except project.create
        $dbAdminPermIds = Permission::where('slug', 'not like', 'company.%')
            ->where('slug', 'not like', 'approval_request.%')
            ->where('slug', '!=', 'project.create')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $targetPermIds = array_values(array_unique(array_merge($permIds, $dbAdminPermIds)));
        $projectCreateId = Permission::where('slug', 'project.create')->value('id');

        $syncRolePermissions = static function (int $roleId) use ($targetPermIds, $projectCreateId, $now): void {
            if (! Schema::hasTable('construction_role_permissions')) {
                return;
            }

            $existing = DB::table('construction_role_permissions')
                ->where('role_id', $roleId)
                ->pluck('permission_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $toInsert = array_diff($targetPermIds, $existing);
            if ($toInsert !== []) {
                $rows = [];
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

            if ($projectCreateId) {
                DB::table('construction_role_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', (int) $projectCreateId)
                    ->delete();
            }
        };

        $syncRolePermissions((int) $globalRole->id);

        if (Schema::hasTable('construction_companies')) {
            foreach (Company::pluck('id') as $companyId) {
                $companyRole = ConstructionRole::withTrashed()
                    ->where('company_id', (int) $companyId)
                    ->where('slug', 'senior_survey_men')
                    ->first();

                if ($companyRole) {
                    if ($companyRole->trashed()) {
                        $companyRole->restore();
                    }
                    $companyRole->update([
                        'name' => 'Senior Survey Men',
                        'is_system_role' => true,
                        'status' => 'active',
                    ]);
                } else {
                    $companyRole = ConstructionRole::create([
                        'company_id' => (int) $companyId,
                        'slug' => 'senior_survey_men',
                        'name' => 'Senior Survey Men',
                        'description' => 'Senior Survey Men administration access excluding project creation',
                        'is_system_role' => true,
                        'status' => 'active',
                    ]);
                }

                $syncRolePermissions((int) $companyRole->id);
            }
        }

        if (class_exists(CompanyRoleProvisioningService::class)) {
            ReferenceCatalogCache::forgetSystemRoles();
            ReferenceCatalogCache::forgetConstructionRoles();
            ConstructionAuthorizationService::clearInMemoryCaches();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('construction_roles')) {
            $roleIds = DB::table('construction_roles')
                ->where('slug', 'senior_survey_men')
                ->pluck('id');

            if ($roleIds->isNotEmpty() && Schema::hasTable('construction_role_permissions')) {
                DB::table('construction_role_permissions')->whereIn('role_id', $roleIds)->delete();
            }

            DB::table('construction_roles')->where('slug', 'senior_survey_men')->delete();
        }

        if (Schema::hasTable('roles')) {
            DB::table('roles')->where('slug', 'senior_survey_men')->delete();
        }
    }
};
