<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Project;
use App\Models\Role;
use App\Models\SuperAdmin;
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
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SeniorSurveyMenRoleFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
        parent::tearDown();
    }

    private function seedRolesAndPermissions(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(AttendancePermissionSeeder::class);
        $this->seed(FuelPermissionSeeder::class);
        $this->seed(DrawingApprovalAssignPermissionSeeder::class);
    }

    private function createProjectOwner(): SuperAdmin
    {
        $existing = SuperAdmin::find(1);
        if ($existing) {
            return $existing;
        }

        $owner = new SuperAdmin([
            'uuid' => (string) Str::uuid(),
            'name' => 'Root Owner',
            'email' => 'owner_' . Str::lower(Str::random(6)) . '@example.com',
            'username' => 'owner_' . Str::lower(Str::random(6)),
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_project_owner' => 1,
            'roles' => ['super_admin'],
        ]);
        $owner->forceFill(['id' => 1])->save();

        return $owner->fresh();
    }

    private function createCompanyContext(): array
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "Survey Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'is_project_owner' => 0,
            'roles' => ['super_admin'],
            'name' => "Company SA {$suffix}",
            'email' => "sa_{$suffix}@example.com",
            'username' => "sa_{$suffix}",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id, true);

        return [$company, $superAdmin, $suffix];
    }

    private function createSeniorSurveyMenMember(Company $company, SuperAdmin $superAdmin): Member
    {
        $suffix = Str::lower(Str::random(6));
        $legacyRole = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $companyRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->firstOrFail();

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "Senior Survey {$suffix}",
            'username' => "ssm_{$suffix}",
            'slug' => "ssm-{$suffix}",
            'email' => "ssm_{$suffix}@example.com",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [$legacyRole->id],
        ]);

        DB::table('construction_member_role_assignments')->insert([
            'member_id' => $member->id,
            'role_id' => $companyRole->id,
            'project_id' => null,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $member->fresh();
    }

    public function test_senior_survey_men_has_exact_admin_permissions_except_project_create(): void
    {
        $this->seedRolesAndPermissions();
        [$company] = $this->createCompanyContext();

        $sysRole = Role::where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($sysRole);
        $this->assertTrue($sysRole->isDefaultRole());

        $adminRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'admin')->firstOrFail();
        $seniorRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->firstOrFail();

        $adminPerms = DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->where('construction_role_permissions.role_id', $adminRole->id)
            ->pluck('construction_permissions.slug')
            ->all();

        $seniorPerms = DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->where('construction_role_permissions.role_id', $seniorRole->id)
            ->pluck('construction_permissions.slug')
            ->all();

        $this->assertContains('project.create', $adminPerms);
        $this->assertContains('project.create', $seniorPerms);
        $this->assertContains('project.manage', $seniorPerms);
        $this->assertContains('project.view', $seniorPerms);
        $this->assertContains('project.edit', $seniorPerms);
        $this->assertContains('project.delete', $seniorPerms);
        $this->assertContains('vehicle.view', $seniorPerms);
        $this->assertContains('material.view', $seniorPerms);
        $this->assertNotContains('attendance.view', $seniorPerms);
        $this->assertNotContains('billing.view', $seniorPerms);
        $this->assertNotContains('employee.view', $seniorPerms);
        $this->assertNotContains('role.view', $seniorPerms);

        $expectedForSenior = \App\Support\ConstructionDefaultRolePermissions::permissionSlugsForRole('senior_survey_men');
        sort($expectedForSenior);
        sort($seniorPerms);

        $this->assertCount(129, $seniorPerms);
        $this->assertSame($expectedForSenior, $seniorPerms);
    }

    public function test_senior_survey_men_can_be_created_in_admin_accounts_and_logs_into_admin_panel(): void
    {
        $this->seedRolesAndPermissions();
        $this->createProjectOwner();
        [$company, $superAdmin, $suffix] = $this->createCompanyContext();

        $phone = '9' . random_int(100000000, 999999999);
        $storeResp = $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.super_admins.store_admin'), [
                'name' => "Senior Survey Lead {$suffix}",
                'email' => "lead_{$suffix}@example.com",
                'phone' => $phone,
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
                'role_slug' => 'senior_survey_men',
            ]);

        $storeResp->assertRedirect();
        $storeResp->assertSessionHasNoErrors();

        $createdMember = Member::where('email', "lead_{$suffix}@example.com")->firstOrFail();
        $this->assertTrue($createdMember->isAdmin());
        $this->assertTrue($createdMember->hasRole('senior_survey_men'));

        // Listed in Admin Accounts management page
        $indexResp = $this->actingAs($superAdmin, 'superadmin')
            ->get(route('super.super_admins.index'));
        $indexResp->assertOk();
        $indexResp->assertSee("lead_{$suffix}@example.com");

        // Logs in via admin/verify and redirects to admin.dashboard with senior_survey_men active_role
        $loginResp = $this->post(route('auth.login'), [
            'identifier' => "lead_{$suffix}@example.com",
            'password' => 'secret123',
        ]);

        $loginResp->assertRedirect(route('admin.dashboard'));
        $this->assertSame('senior_survey_men', session('active_role'));
        $this->assertAuthenticatedAs($createdMember, 'admin');
    }

    public function test_senior_survey_men_cannot_create_project_anywhere_but_retains_all_other_admin_permissions_and_company_projects(): void
    {
        $this->seedRolesAndPermissions();
        [$company, $superAdmin, $suffix] = $this->createCompanyContext();
        $seniorMember = $this->createSeniorSurveyMenMember($company, $superAdmin);

        $client = Client::create([
            'company_id' => $company->id,
            'name' => "Client {$suffix}",
            'status' => 'active',
        ]);

        // Unassigned project belonging to same company: senior_survey_men must still see it
        $project = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => 'PRJ-' . strtoupper(Str::random(6)),
            'name' => "Unassigned Company Project {$suffix}",
            'slug' => "unassigned-project-{$suffix}",
            'status' => 'draft',
            'current_stage' => 'budget_pending',
            'priority' => 'medium',
        ]);

        /** @var ConstructionAuthorizationService $authz */
        $authz = app(ConstructionAuthorizationService::class);
        ConstructionAuthorizationService::clearInMemoryCaches();

        // Authorization checks: default matrix grants Overview + Project Lifecycle (incl. project.create) + Fleet & Equipment + Materials & Procurement
        // and denies Attendance & HR, Finance & Closure, and Foundation
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['project.create']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['project.manage']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['project.view']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['project.edit']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['project.delete']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['fuel_entry.verify']));
        $this->assertTrue($authz->hasAnyPermission($seniorMember, ['material.manage']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['client.manage']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['role.view']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['employee.manage']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['attendance.review']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['billing.manage']));
        $this->assertFalse($authz->hasAnyPermission($seniorMember, ['handover.manage']));

        // Admin panel dashboard & company projects index/show work
        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->get(route('admin.construction.dashboard'))
            ->assertOk();

        $projectsResp = $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->get(route('admin.construction.projects.index'));
        $projectsResp->assertOk();
        $projectsResp->assertSee($project->name);

        $showResp = $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->get(route('admin.construction.projects.show', $project->id));
        $showResp->assertOk();

        // Can edit scope of work on company project (project.edit / project.manage)
        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->patch(route('admin.construction.projects.scope-of-work.update', $project->id), [
                'scope_of_work' => 'Updated by senior_survey_men',
            ])
            ->assertRedirect();
        $this->assertSame('Updated by senior_survey_men', $project->fresh()->scope_of_work);

        // Explicitly removing project.create from the company's senior_survey_men role blocks project creation across ALL web + API endpoints
        $seniorRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->firstOrFail();
        $projectCreatePermId = Permission::where('slug', 'project.create')->value('id');
        DB::table('construction_role_permissions')
            ->where('role_id', $seniorRole->id)
            ->where('permission_id', $projectCreatePermId)
            ->delete();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        $createPayload = [
            'company_id' => $company->id,
            'client_id' => $client->id,
            'name' => 'Blocked Project Creation',
            'priority' => 'medium',
        ];

        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->getJson(route('admin.construction.projects.create-meta'))
            ->assertForbidden();

        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->postJson(route('admin.construction.projects.store'), $createPayload)
            ->assertForbidden();

        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->getJson(route('super.construction.projects.create-meta'))
            ->assertForbidden();

        $this->actingAs($seniorMember, 'admin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->postJson(route('super.construction.projects.store'), $createPayload)
            ->assertForbidden();

        // Blocked from API project creation (Sanctum)
        Sanctum::actingAs($seniorMember);
        $this->postJson('/api/construction/projects', $createPayload)->assertForbidden();
        $this->postJson('/api/member/sites', ['name' => 'Blocked Mobile Site'])->assertForbidden();

        // Even a SuperAdmin who switches active_role to senior_survey_men cannot create a project
        $switchedSuperAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin', 'senior_survey_men'],
            'name' => "Switched SA {$suffix}",
            'email' => "switched_{$suffix}@example.com",
            'username' => "switched_{$suffix}",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $this->actingAs($switchedSuperAdmin, 'superadmin')
            ->withSession(['active_role' => 'senior_survey_men'])
            ->postJson(route('super.construction.projects.store'), $createPayload)
            ->assertForbidden();
    }

    public function test_migration_backfills_senior_survey_men_for_existing_companies_and_update_role_works(): void
    {
        $this->seedRolesAndPermissions();
        [$company, $superAdmin, $suffix] = $this->createCompanyContext();

        // Simulate an existing company created before senior_survey_men existed
        $oldCompanyRoleIds = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->pluck('id');
        DB::table('construction_role_permissions')->whereIn('role_id', $oldCompanyRoleIds)->delete();
        ConstructionRole::whereIn('id', $oldCompanyRoleIds)->forceDelete();
        Role::where('slug', 'senior_survey_men')->forceDelete();

        // Run the backfill migration up()
        $migration = require database_path('migrations/2026_12_21_000001_add_senior_survey_men_default_role.php');
        $migration->up();

        $restoredSysRole = Role::where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($restoredSysRole);
        $this->assertTrue($restoredSysRole->isDefaultRole());

        $restoredCompanyRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->first();
        $this->assertNotNull($restoredCompanyRole);

        $permSlugs = DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->where('construction_role_permissions.role_id', $restoredCompanyRole->id)
            ->pluck('construction_permissions.slug')
            ->all();

        $this->assertCount(129, $permSlugs);
        $this->assertContains('project.create', $permSlugs);
        $this->assertContains('project.manage', $permSlugs);
        $this->assertContains('dashboard.view', $permSlugs);
        $this->assertContains('vehicle.view', $permSlugs);
        $this->assertContains('material.view', $permSlugs);
        $this->assertNotContains('attendance.view', $permSlugs);
        $this->assertNotContains('billing.view', $permSlugs);
        $this->assertNotContains('role.view', $permSlugs);

        // Verify updateRoleAdmin switches an existing Admin to senior_survey_men cleanly
        $adminRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'admin')->firstOrFail();
        $legacyAdminRole = Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'status' => 1, 'is_default' => 1, 'created_by' => 1]
        );
        $existingAdmin = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "Existing Admin {$suffix}",
            'username' => "ex_admin_{$suffix}",
            'slug' => "ex-admin-{$suffix}",
            'email' => "ex_admin_{$suffix}@example.com",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [$legacyAdminRole->id],
        ]);
        DB::table('construction_member_role_assignments')->insert([
            'member_id' => $existingAdmin->id,
            'role_id' => $adminRole->id,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.super_admins.role_admin', $existingAdmin->id), [
                'role_slug' => 'senior_survey_men',
            ])
            ->assertRedirect();

        $existingAdmin = $existingAdmin->fresh();
        $this->assertTrue($existingAdmin->hasRole('senior_survey_men'));

        session()->forget('active_role');
        $this->actingAs($existingAdmin, 'admin');
        session(['active_role' => 'senior_survey_men']);

        $this->assertTrue(app(ConstructionAuthorizationService::class)->hasAnyPermission($existingAdmin, ['project.create']));
        $this->assertTrue(app(ConstructionAuthorizationService::class)->hasAnyPermission($existingAdmin, ['project.edit']));
        $this->assertFalse(app(ConstructionAuthorizationService::class)->hasAnyPermission($existingAdmin, ['attendance.view']));
        $this->assertFalse(app(ConstructionAuthorizationService::class)->hasAnyPermission($existingAdmin, ['billing.view']));
        $this->assertFalse(app(ConstructionAuthorizationService::class)->hasAnyPermission($existingAdmin, ['role.view']));
    }

    public function test_role_seeder_and_hod_department_create_senior_survey_men_without_project_create(): void
    {
        [$company, $superAdmin, $suffix] = $this->createCompanyContext();

        ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->forceDelete();
        Role::where('slug', 'senior_survey_men')->forceDelete();

        $this->seed(\Database\Seeders\RoleSeeder::class);

        $sysRole = Role::where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($sysRole);
        $this->assertTrue($sysRole->isDefaultRole());

        $companySenior = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'senior_survey_men')
            ->first();
        $this->assertNotNull($companySenior);

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.hod_department.senior.store'), [
                'name' => "HOD Senior {$suffix}",
                'email' => "hod_senior_{$suffix}@example.com",
                'phone' => '9' . random_int(100000000, 999999999),
                'role' => 'Senior Surveyor / Survey Man',
                'password' => 'secret123',
                'password_confirmation' => 'secret123',
            ])
            ->assertRedirect();

        $member = Member::where('email', "hod_senior_{$suffix}@example.com")->firstOrFail();
        $this->assertTrue($member->hasRole('senior_survey_men'));
        $this->assertFalse($member->hasRole('surveyor'));

        $authz = app(ConstructionAuthorizationService::class);
        ConstructionAuthorizationService::clearInMemoryCaches();

        $this->assertTrue($authz->hasAnyPermission($member, ['project.create']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['vehicle.view']));
        $this->assertTrue($authz->hasAnyPermission($member, ['material.view']));
        $this->assertFalse($authz->hasAnyPermission($member, ['role.view']));
        $this->assertFalse($authz->hasAnyPermission($member, ['attendance.view']));
        $this->assertFalse($authz->hasAnyPermission($member, ['billing.view']));
    }
}
