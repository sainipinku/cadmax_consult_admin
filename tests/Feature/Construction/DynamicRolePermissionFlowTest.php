<?php

namespace Tests\Feature\Construction;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Auth\MemberRoleRedirectResolver;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Database\Seeders\AttendancePermissionSeeder;
use Database\Seeders\DrawingApprovalAssignPermissionSeeder;
use Database\Seeders\FuelPermissionSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DynamicRolePermissionFlowTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        session()->forget(['active_role', 'impersonator']);
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
        parent::tearDown();
    }

    private function seedPermissionsAndRoles(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(AttendancePermissionSeeder::class);
        $this->seed(FuelPermissionSeeder::class);
        $this->seed(DrawingApprovalAssignPermissionSeeder::class);

        Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'is_default' => 1, 'status' => 1, 'created_by' => 1]
        );
        Role::firstOrCreate(
            ['slug' => 'surveyor'],
            ['name' => 'Surveyor', 'is_default' => 1, 'status' => 1, 'created_by' => 1]
        );
    }

    private function createCompanyWithSuperAdmin(string $label): array
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "{$label} {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'is_project_owner' => 0,
            'roles' => ['super_admin'],
            'name' => "{$label} SA {$suffix}",
            'email' => "sa_{$suffix}@cadmax.test",
            'username' => "sa_{$suffix}",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id, true);

        return [$company, $superAdmin, $suffix];
    }

    public function test_clearing_senior_survey_men_permissions_does_not_auto_reset_on_role_list_reload(): void
    {
        $this->seedPermissionsAndRoles();
        [$company, $superAdmin] = $this->createCompanyWithSuperAdmin('ClearReset');

        $seniorLegacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.role.permissions.update', $seniorLegacyRole->uuid), [
                'permission_ids' => [],
            ])
            ->assertRedirect();

        $companySeniorRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->firstOrFail();

        $this->assertSame(0, DB::table('construction_role_permissions')->where('role_id', $companySeniorRole->id)->count());

        // Reload Role Management list (which invokes ensureSeniorSurveyMenProvisioned)
        $this->actingAs($superAdmin, 'superadmin')
            ->get(route('super.role.list'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($seniorLegacyRole) {
                $page->component('SuperAdmin/Roles/List');
                $roles = collect($page->toArray()['props']['roles']['data'] ?? []);
                $seniorRow = $roles->firstWhere('slug', $seniorLegacyRole->slug);
                if ($seniorRow !== null) {
                    $this->assertCount(0, $seniorRow['permissions'] ?? []);
                }
            });

        $this->assertSame(0, DB::table('construction_role_permissions')->where('role_id', $companySeniorRole->id)->count());
    }

    public function test_editing_default_role_migrates_global_assignment_ignores_stale_legacy_roles_and_redirects_to_permitted_page(): void
    {
        $this->seedPermissionsAndRoles();
        [$company, $superAdmin, $suffix] = $this->createCompanyWithSuperAdmin('MigrateCo');

        $seniorLegacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $adminLegacyRole = Role::where('slug', 'admin')->first();
        $globalSeniorRole = ConstructionRole::whereNull('company_id')->where('slug', 'senior_survey_men')->firstOrFail();

        // Create member whose assignment still points to global senior_survey_men AND has stale legacy admin role ID
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'slug' => "senior-{$suffix}",
            'name' => "Senior {$suffix}",
            'email' => "senior_{$suffix}@cadmax.test",
            'username' => "senior_{$suffix}",
            'phone' => '8' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'created_by' => $superAdmin->id,
            'roles' => array_values(array_filter([$seniorLegacyRole->id, $adminLegacyRole?->id])),
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $globalSeniorRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        $projectViewId = Permission::where('slug', 'project.view')->value('id');
        $this->assertNotNull($projectViewId);

        // Company SuperAdmin restricts senior_survey_men to ONLY project.view
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.role.permissions.update', $seniorLegacyRole->uuid), [
                'permission_ids' => [$projectViewId],
            ])
            ->assertRedirect();
        auth('superadmin')->logout();

        $companySeniorRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->firstOrFail();

        // Assignment must have been migrated to company-scoped role ID
        $this->assertTrue(
            DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->where('role_id', $companySeniorRole->id)
                ->exists()
        );
        $this->assertFalse(
            DB::table('construction_member_role_assignments')
                ->where('member_id', $member->id)
                ->where('role_id', $globalSeniorRole->id)
                ->exists()
        );

        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        $authSvc = app(ConstructionAuthorizationService::class);
        $perms = $authSvc->permissionsFor($member->fresh());
        $this->assertSame(['project.view'], $perms);

        // Verify billing and employee list are blocked with 403 while projects list works
        $this->actingAs($member->fresh(), 'admin')
            ->get(route('admin.construction.billing.index'))
            ->assertForbidden();

        $this->actingAs($member->fresh(), 'admin')
            ->get(route('super.employees.list'))
            ->assertForbidden();

        $this->actingAs($member->fresh(), 'admin')
            ->get(route('admin.construction.projects.index'))
            ->assertOk();

        // Verify login redirect chooses permitted projects page instead of 403 dashboard
        $resolved = app(MemberRoleRedirectResolver::class)->resolveForMember($member->fresh(), null, 'senior_survey_men');
        $this->assertSame(route('admin.construction.projects.index'), $resolved['url']);
    }

    public function test_non_superadmin_cannot_edit_own_role_or_higher_tier_roles(): void
    {
        $this->seedPermissionsAndRoles();
        [$company, $superAdmin, $suffix] = $this->createCompanyWithSuperAdmin('GuardCo');

        $seniorLegacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $adminLegacyRole = Role::where('slug', 'admin')->firstOrFail();
        $surveyorLegacyRole = Role::where('slug', 'surveyor')->firstOrFail();
        $companySeniorRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->firstOrFail();

        $roleAssignPermId = Permission::where('slug', 'role.assign_permissions')->value('id');
        $roleViewPermId = Permission::where('slug', 'role.view')->value('id');

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.role.permissions.update', $seniorLegacyRole->uuid), [
                'permission_ids' => [$roleViewPermId, $roleAssignPermId],
            ])
            ->assertRedirect();
        auth('superadmin')->logout();

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'slug' => "mgr-{$suffix}",
            'name' => "Manager {$suffix}",
            'email' => "mgr_{$suffix}@cadmax.test",
            'username' => "mgr_{$suffix}",
            'phone' => '7' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'created_by' => $superAdmin->id,
            'roles' => [$seniorLegacyRole->id],
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $companySeniorRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        // Cannot edit own role
        $this->actingAs($member, 'admin')
            ->post(route('super.role.permissions.update', $seniorLegacyRole->uuid), [
                'permission_ids' => [],
            ])
            ->assertForbidden();

        // Cannot edit higher-tier admin role
        $this->actingAs($member, 'admin')
            ->post(route('super.role.permissions.update', $adminLegacyRole->uuid), [
                'permission_ids' => [],
            ])
            ->assertForbidden();

        // CAN edit subordinate surveyor role in own company
        $this->actingAs($member, 'admin')
            ->post(route('super.role.permissions.update', $surveyorLegacyRole->uuid), [
                'permission_ids' => [$roleViewPermId],
            ])
            ->assertRedirect();
    }

    public function test_company_role_edit_is_isolated_to_that_company(): void
    {
        $this->seedPermissionsAndRoles();
        [$companyA, $saA] = $this->createCompanyWithSuperAdmin('IsoA');
        [$companyB, $saB] = $this->createCompanyWithSuperAdmin('IsoB');

        $accountLegacyRole = Role::where('slug', 'account')->firstOrFail();
        $billingViewId = Permission::where('slug', 'billing.view')->value('id');

        $this->actingAs($saA, 'superadmin')
            ->post(route('super.role.permissions.update', $accountLegacyRole->uuid), [
                'permission_ids' => [$billingViewId],
            ])
            ->assertRedirect();

        $roleA = ConstructionRole::where('company_id', $companyA->id)->where('slug', 'account')->firstOrFail();
        $roleB = ConstructionRole::where('company_id', $companyB->id)->where('slug', 'account')->firstOrFail();

        $this->assertSame(1, DB::table('construction_role_permissions')->where('role_id', $roleA->id)->count());
        $this->assertGreaterThan(1, DB::table('construction_role_permissions')->where('role_id', $roleB->id)->count());
    }

    public function test_member_guard_user_can_access_explicitly_permitted_super_routes_and_is_blocked_from_others(): void
    {
        $this->seedPermissionsAndRoles();
        [$company, $superAdmin, $suffix] = $this->createCompanyWithSuperAdmin('MemberRouteCo');

        $billingViewId = Permission::where('slug', 'billing.view')->value('id');
        $clientViewId = Permission::where('slug', 'client.view')->value('id');

        $customRole = ConstructionRole::create([
            'company_id' => $company->id,
            'slug' => "billing_client_{$suffix}",
            'name' => "Billing Client {$suffix}",
            'is_system_role' => false,
            'status' => 'active',
        ]);

        DB::table('construction_role_permissions')->insert([
            ['role_id' => $customRole->id, 'permission_id' => $billingViewId, 'surface' => 'both', 'created_at' => now(), 'updated_at' => now()],
            ['role_id' => $customRole->id, 'permission_id' => $clientViewId, 'surface' => 'both', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'slug' => "clerk-{$suffix}",
            'name' => "Clerk {$suffix}",
            'email' => "clerk_{$suffix}@cadmax.test",
            'username' => "clerk_{$suffix}",
            'phone' => '6' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'created_by' => $superAdmin->id,
            'roles' => [],
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $customRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        // Allowed permission-gated /super/* routes
        $this->actingAs($member, 'member')
            ->get(route('super.construction.billing.index'))
            ->assertOk();

        $this->actingAs($member, 'member')
            ->get(route('super.construction.clients.index'))
            ->assertOk();

        // Denied permission-gated /super/* route
        $this->actingAs($member, 'member')
            ->get(route('super.employees.list'))
            ->assertForbidden();

        // Non-permission-gated /super/settings route redirects member away
        $this->actingAs($member, 'member')
            ->get(route('super.settings.index'))
            ->assertRedirect(route('login'));
    }

    public function test_get_permissions_for_role_returns_real_permissions_during_superadmin_emulation(): void
    {
        $this->seedPermissionsAndRoles();
        [$company, $superAdmin, $suffix] = $this->createCompanyWithSuperAdmin('EmuCo');

        $projectViewId = Permission::where('slug', 'project.view')->value('id');
        $companyRole = ConstructionRole::create([
            'company_id' => $company->id,
            'slug' => "emu_viewer_{$suffix}",
            'name' => "Emu Viewer {$suffix}",
            'is_system_role' => false,
            'status' => 'active',
        ]);
        DB::table('construction_role_permissions')->insert([
            'role_id' => $companyRole->id,
            'permission_id' => $projectViewId,
            'surface' => 'both',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'slug' => "viewer-{$suffix}",
            'name' => "Viewer {$suffix}",
            'email' => "viewer_{$suffix}@cadmax.test",
            'username' => "viewer_{$suffix}",
            'phone' => '5' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'created_by' => $superAdmin->id,
            'roles' => [],
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $companyRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        session(['impersonator' => [
            'id' => $superAdmin->id,
            'guard' => 'superadmin',
            'role' => 'Super Admin',
        ]]);

        $perms = app(ConstructionAuthorizationService::class)->getPermissionsForRole($member, $companyRole);
        $this->assertSame(['project.view'], $perms);

        // Ensure project-scoped branch of applyProjectScope() accepts Query\Builder without TypeError
        $projectScopedPerms = app(ConstructionAuthorizationService::class)->getPermissionsForRole($member, $companyRole, 13);
        $this->assertSame(['project.view'], $projectScopedPerms);
    }
}
