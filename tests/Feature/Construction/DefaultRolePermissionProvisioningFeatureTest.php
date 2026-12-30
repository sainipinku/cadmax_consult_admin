<?php

namespace Tests\Feature\Construction;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Support\ConstructionDefaultRolePermissions;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DefaultRolePermissionProvisioningFeatureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeder_and_new_super_admin_creation_provision_exact_default_role_permissions(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);

        $suffix = Str::lower(Str::random(6));
        $ownerCompany = Company::create(['name' => "Owner Co {$suffix}", 'status' => 'active']);
        $projectOwner = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $ownerCompany->id,
            'is_project_owner' => 1,
            'roles' => ['super_admin'],
            'name' => "Root Owner {$suffix}",
            'email' => "owner_{$suffix}@example.com",
            'username' => "owner_{$suffix}",
            'phone' => '9' . random_int(100000000, 999999999),
            'whatsapp_phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        // Seed an existing company with custom role permissions to verify new Super Admin creation never touches it
        $existingCompany = Company::create(['name' => "Existing Co {$suffix}", 'status' => 'active']);
        $existingRoles = app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($existingCompany->id);
        $keepPermId = (int) Permission::where('slug', 'dashboard.view')->value('id');
        foreach (['senior_survey_men', 'vehicle_driver', 'draft_person', 'admin'] as $customSlug) {
            $customRole = $existingRoles[$customSlug];
            DB::table('construction_role_permissions')->where('role_id', $customRole->id)->delete();
            DB::table('construction_role_permissions')->insert([
                'role_id' => $customRole->id,
                'permission_id' => $keepPermId,
                'surface' => 'both',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $newPhone = '9' . random_int(100000000, 999999999);
        $response = $this->actingAs($projectOwner, 'superadmin')->post('/super/super-admins/store', [
            'name' => "Tenant Admin {$suffix}",
            'email' => "tenant_{$suffix}@example.com",
            'username' => "tenant_{$suffix}",
            'phone' => $newPhone,
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'company_name' => "New Tenant Co {$suffix}",
            'company_legal_name' => "New Tenant Co {$suffix} Pvt Ltd",
            'company_email' => "co_{$suffix}@example.com",
            'company_phone' => $newPhone,
        ]);

        $response->assertRedirect();

        $newSuperAdmin = SuperAdmin::where('email', "tenant_{$suffix}@example.com")->firstOrFail();
        $newCompanyId = (int) $newSuperAdmin->company_id;
        $this->assertGreaterThan(0, $newCompanyId);

        $expectedCounts = [
            'draft_person' => 62,
            'surveyor' => 62,
            'vehicle_driver' => 62,
            'account' => 110,
            'manager' => 177,
            'project_admin' => 177,
            'admin' => 177,
            'senior_survey_men' => 129,
            'super_admin' => Permission::count(),
        ];

        foreach ($expectedCounts as $slug => $expectedCount) {
            $role = ConstructionRole::where('company_id', $newCompanyId)
                ->where('slug', $slug)
                ->first();

            $this->assertNotNull($role, "New Super Admin company must have '{$slug}' role provisioned.");

            $assignedSlugs = DB::table('construction_role_permissions')
                ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
                ->where('construction_role_permissions.role_id', $role->id)
                ->pluck('construction_permissions.slug')
                ->all();

            $this->assertCount($expectedCount, $assignedSlugs, "Unexpected permission count for '{$slug}'.");

            if ($slug !== 'super_admin') {
                $expectedSlugs = ConstructionDefaultRolePermissions::permissionSlugsForRole($slug);
                sort($assignedSlugs);
                sort($expectedSlugs);
                $this->assertSame($expectedSlugs, $assignedSlugs, "Assigned permission slugs mismatch for '{$slug}'.");
            }
        }

        // Existing company custom role permissions must remain completely untouched
        foreach (['senior_survey_men', 'vehicle_driver', 'draft_person', 'admin'] as $customSlug) {
            $remainingIds = DB::table('construction_role_permissions')
                ->where('role_id', $existingRoles[$customSlug]->id)
                ->pluck('permission_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $this->assertSame([$keepPermId], $remainingIds, "Existing company '{$customSlug}' permissions must not be modified when creating a new Super Admin.");
        }

        // System Role rows for account, manager, and senior_survey_men must exist as default roles
        foreach (['account', 'manager', 'senior_survey_men'] as $defaultSlug) {
            $sysRole = Role::where('slug', $defaultSlug)->first();
            $this->assertNotNull($sysRole);
            $this->assertTrue($sysRole->isDefaultRole());
        }
    }

    public function test_sync_global_templates_preserves_existing_company_custom_role_edits(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);

        $suffix = Str::lower(Str::random(6));
        $company = Company::create(['name' => "Existing Co {$suffix}", 'status' => 'active']);
        $provisioning = app(CompanyRoleProvisioningService::class);
        $roles = $provisioning->provisionCompanyRoles($company->id);

        $customDraftRole = $roles['draft_person'];
        $keepPermId = Permission::where('slug', 'dashboard.view')->value('id');
        DB::table('construction_role_permissions')->where('role_id', $customDraftRole->id)->delete();
        DB::table('construction_role_permissions')->insert([
            'role_id' => $customDraftRole->id,
            'permission_id' => $keepPermId,
            'surface' => 'both',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Re-running global template sync without overwrite must preserve custom edits on existing company
        $provisioning->syncGlobalTemplateRolePermissions(false);

        $remainingIds = DB::table('construction_role_permissions')
            ->where('role_id', $customDraftRole->id)
            ->pluck('permission_id')
            ->all();

        $this->assertSame([$keepPermId], $remainingIds);
    }
}
