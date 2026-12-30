<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\Construction\ProjectSeniorSurveyAssignmentController;
use App\Http\Controllers\SuperAdmin\EmployeeController;
use App\Http\Controllers\SuperAdmin\HodDepartmentController;
use App\Http\Controllers\SuperAdmin\RolesController;
use App\Http\Controllers\SuperAdmin\SuperAdminManageController;
use App\Http\Middleware\EnsureConstructionPermission;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Employee;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Auth\MemberRoleRedirectResolver;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ProjectSeniorSurveyAssignmentService;
use App\Services\EmulationService;
use App\Services\Performance\ReferenceCatalogCache;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeniorSurveyMenSeederAndFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $schema = Schema::connection('sqlite');

        $schema->create('construction_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->tinyInteger('is_project_owner')->default(0);
            $table->json('roles')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable();
            $table->string('phone')->nullable();
            $table->string('whatsapp_phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        $schema->create('roles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('slug')->unique();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->boolean('is_default')->default(0);
            $table->unsignedBigInteger('super_admin_id')->nullable();
            $table->unsignedBigInteger('created_by')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('slug');
            $table->string('description')->nullable();
            $table->boolean('is_system_role')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'slug']);
        });

        $schema->create('construction_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('surface')->default('both');
            $table->timestamps();
            $table->unique(['role_id', 'permission_id']);
        });

        $schema->create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('assigned_admin_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->string('image')->nullable();
            $table->string('registration_source')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->json('roles')->nullable();
            $table->json('departments')->nullable();
            $table->json('designation')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_member_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        $schema->create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('hod_senior_surveyors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hod_member_id');
            $table->unsignedBigInteger('senior_surveyor_member_id');
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->string('name')->nullable();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('role')->default('Senior Surveyor / Survey Man');
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamp('member_created_at')->nullable();
            $table->timestamps();
            $table->unique(['hod_member_id', 'senior_surveyor_member_id']);
        });

        $schema->create('hod_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('actor_super_admin_id');
            $table->unsignedBigInteger('hod_member_id')->nullable();
            $table->string('action');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('channel')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->text('description')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        $schema->create('employees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->string('employee_id')->nullable();
            $table->string('alternate_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('status')->default('draft');
            $table->string('current_stage')->default('budget_pending');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
            $table->string('priority')->default('medium');
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->date('assigned_from')->nullable();
            $table->date('assigned_to')->nullable();
            $table->string('assignment_scope')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
        });

        $schema->create('tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('assigned_supervisor_member_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $schema->create('construction_survey_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_survey_plan_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('survey_plan_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        $schema->create('construction_vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('driver_member_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        $schema->create('construction_equipment_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    private function createExistingCompanyAndSuperAdmin(): array
    {
        $company = Company::create([
            'name' => 'New Demo',
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'is_project_owner' => 0,
            'roles' => ['super_admin'],
            'name' => 'New Demo',
            'email' => 'newdemo@gmail.com',
            'username' => 'newdemo',
            'phone' => '9876543210',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        return [$company, $superAdmin];
    }

    private function permissionSlugsForRole(int $roleId): array
    {
        $slugs = DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->where('construction_role_permissions.role_id', $roleId)
            ->pluck('construction_permissions.slug')
            ->all();
        sort($slugs);

        return $slugs;
    }

    public function test_role_seeder_alone_provisions_senior_survey_men_with_admin_minus_project_create_permissions(): void
    {
        [$company] = $this->createExistingCompanyAndSuperAdmin();

        $this->seed(RoleSeeder::class);

        $sysRole = Role::where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($sysRole);
        $this->assertTrue($sysRole->isDefaultRole());
        $this->assertSame(1, (int) $sysRole->status);
        $this->assertNull($sysRole->super_admin_id);

        $globalSenior = ConstructionRole::whereNull('company_id')->where('slug', 'senior_survey_men')->first();
        $companySenior = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->first();
        $globalAdmin = ConstructionRole::whereNull('company_id')->where('slug', 'admin')->first();

        $this->assertNotNull($globalSenior);
        $this->assertNotNull($companySenior);
        $this->assertNotNull($globalAdmin);

        $adminPerms = $this->permissionSlugsForRole($globalAdmin->id);
        $globalSeniorPerms = $this->permissionSlugsForRole($globalSenior->id);
        $companySeniorPerms = $this->permissionSlugsForRole($companySenior->id);
        $globalDriver = ConstructionRole::whereNull('company_id')->where('slug', 'vehicle_driver')->first();
        $this->assertNotNull($globalDriver);
        $globalDriverPerms = $this->permissionSlugsForRole($globalDriver->id);

        $this->assertContains('project.create', $adminPerms);
        $this->assertCount(177, $adminPerms);
        $this->assertCount(129, $globalSeniorPerms);
        $this->assertCount(129, $companySeniorPerms);
        $this->assertCount(62, $globalDriverPerms);
        $this->assertContains('project.create', $globalSeniorPerms);
        $this->assertContains('project.create', $companySeniorPerms);
        $this->assertContains('vehicle.view', $companySeniorPerms);
        $this->assertContains('material.view', $companySeniorPerms);
        $this->assertNotContains('attendance.view', $companySeniorPerms);
        $this->assertNotContains('billing.view', $companySeniorPerms);
        $this->assertNotContains('employee.view', $companySeniorPerms);
        $this->assertNotContains('role.view', $companySeniorPerms);
        $this->assertNotContains('client.view', $companySeniorPerms);
        $this->assertNotContains('vehicle.view', $globalDriverPerms);

        $expected = \App\Support\ConstructionDefaultRolePermissions::permissionSlugsForRole('senior_survey_men');
        sort($expected);
        $this->assertSame($expected, $globalSeniorPerms);
        $this->assertSame($expected, $companySeniorPerms);
    }

    public function test_permission_super_admin_and_foundation_seeders_backfill_and_restore_soft_deleted_senior_survey_men(): void
    {
        [$company] = $this->createExistingCompanyAndSuperAdmin();

        // Simulate an existing company created before senior_survey_men existed, plus a soft-deleted legacy role
        $softDeleted = Role::create([
            'slug' => 'senior_survey_men',
            'name' => 'Senior Survey Men',
            'status' => 0,
            'is_default' => 0,
            'created_by' => 1,
        ]);
        $softDeleted->delete();

        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $restoredRole = Role::where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($restoredRole);
        $this->assertFalse($restoredRole->trashed());
        $this->assertTrue($restoredRole->isDefaultRole());
        $this->assertSame(1, (int) $restoredRole->status);

        $companySenior = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->first();
        $this->assertNotNull($companySenior);

        $companySeniorPerms = $this->permissionSlugsForRole($companySenior->id);
        $this->assertContains('project.create', $companySeniorPerms);
        $this->assertContains('project.manage', $companySeniorPerms);
        $this->assertContains('project.view', $companySeniorPerms);
        $this->assertContains('project.edit', $companySeniorPerms);
        $this->assertContains('project.delete', $companySeniorPerms);
        $this->assertNotContains('attendance.view', $companySeniorPerms);
        $this->assertNotContains('billing.view', $companySeniorPerms);
        $this->assertNotContains('employee.view', $companySeniorPerms);
        $this->assertCount(129, $companySeniorPerms);

        // Verify FoundationSeeder did not overwrite company-scoped roles when updating global templates
        $this->assertSame(1, ConstructionRole::whereNull('company_id')->where('slug', 'senior_survey_men')->count());
        $this->assertSame(1, ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->count());
    }

    public function test_roles_controller_list_self_heals_missing_senior_survey_men_with_176_permissions(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(PermissionSeeder::class);
        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id, true);

        // Delete senior_survey_men everywhere to simulate stale DB before visiting Role Management
        ConstructionRole::where('slug', 'senior_survey_men')->forceDelete();
        Role::where('slug', 'senior_survey_men')->forceDelete();
        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();

        Auth::guard('superadmin')->setUser($superAdmin);
        $request = Request::create('/super/roles/list', 'GET', ['per_page' => 50]);
        $controller = app(RolesController::class);
        $inertiaResponse = $controller->list($request);

        $ref = new \ReflectionProperty($inertiaResponse, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($inertiaResponse);

        $rolesData = collect($props['roles']->items());
        $senior = $rolesData->firstWhere('slug', 'senior_survey_men');
        $admin = $rolesData->firstWhere('slug', 'admin');

        $this->assertNotNull($senior, 'RolesController@list must self-heal and return senior_survey_men');
        $this->assertTrue((bool) $senior->is_default);
        $this->assertCount(129, $senior->permissions);
        $this->assertContains('project.create', $senior->permission_slugs);
        $this->assertNotContains('attendance.view', $senior->permission_slugs);
        $this->assertNotContains('billing.view', $senior->permission_slugs);
        $this->assertNotContains('role.view', $senior->permission_slugs);
        $this->assertNotNull($admin);
        $this->assertCount(177, $admin->permissions);
        $this->assertContains('project.create', $admin->permission_slugs);
    }

    public function test_hod_department_store_senior_assigns_senior_survey_men_not_surveyor(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        Auth::guard('superadmin')->setUser($superAdmin);
        $request = Request::create('/super/hod-department/senior', 'POST', [
            'name' => 'Lead Survey Man',
            'email' => 'leadsurvey@newdemo.com',
            'phone' => '9876500001',
            'role' => 'Senior Surveyor / Survey Man',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $controller = app(HodDepartmentController::class);
        $response = $controller->storeSenior($request);
        $this->assertSame(302, $response->getStatusCode());

        $member = Member::where('email', 'leadsurvey@newdemo.com')->firstOrFail();
        $this->assertTrue($member->hasRole('senior_survey_men'));
        $this->assertFalse($member->hasRole('surveyor'));
        $this->assertStringStartsWith('senior-survey-men-', (string) $member->slug);

        $authz = app(ConstructionAuthorizationService::class);
        ConstructionAuthorizationService::clearInMemoryCaches();

        $this->assertTrue($authz->hasAnyPermission($member, ['project.create']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.view']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.edit']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.delete']));
        $this->assertTrue($authz->hasAnyPermission($member, ['vehicle.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['material.manage']));
        $this->assertFalse($authz->hasAnyPermission($member, ['employee.manage']));
        $this->assertFalse($authz->hasAnyPermission($member, ['role.view']));
        $this->assertFalse($authz->hasAnyPermission($member, ['client.manage']));
        $this->assertFalse($authz->hasAnyPermission($member, ['billing.manage']));
        $this->assertFalse($authz->hasAnyPermission($member, ['attendance.view']));
        $this->assertSame('admin_created', $member->registration_source);
        $this->assertSame((int) $superAdmin->id, (int) $member->approved_by);
        $this->assertNotNull($member->approved_at);
    }

    public function test_member_fallback_without_assignments_never_promotes_senior_survey_men_to_admin(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        $legacySeniorRole = Role::where('slug', 'senior_survey_men')->firstOrFail();

        // Case 1: numeric legacy role ID without construction_member_role_assignments
        $memberNumeric = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'Fallback Numeric',
            'username' => 'fallback_num',
            'email' => 'fallback_num@newdemo.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [$legacySeniorRole->id],
            'slug' => 'fallback-num',
        ]);

        // Case 2: string role slug without construction_member_role_assignments
        $memberString = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'Fallback String',
            'username' => 'fallback_str',
            'email' => 'fallback_str@newdemo.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => ['senior_survey_men'],
            'slug' => 'fallback-str',
        ]);

        $authz = app(ConstructionAuthorizationService::class);
        ConstructionAuthorizationService::clearInMemoryCaches();

        foreach ([$memberNumeric, $memberString] as $member) {
            $member = $member->fresh();
            $this->assertSame(['senior_survey_men'], $member->assigned_roles);
            $this->assertSame(['Senior Survey Men'], $member->assigned_role_names);
            $this->assertTrue($authz->hasAnyPermission($member, ['project.create']));
            $this->assertTrue($authz->hasAnyPermission($member, ['project.manage']));
            $this->assertTrue($authz->hasAnyPermission($member, ['project.edit']));
            $this->assertTrue($authz->hasAnyPermission($member, ['vehicle.view']));
            $this->assertTrue($authz->hasAnyPermission($member, ['material.view']));
            $this->assertFalse($authz->hasAnyPermission($member, ['role.view']));
            $this->assertFalse($authz->hasAnyPermission($member, ['employee.manage']));
            $this->assertFalse($authz->hasAnyPermission($member, ['attendance.view']));
            $this->assertFalse($authz->hasAnyPermission($member, ['billing.view']));
        }
    }

    public function test_full_end_to_end_admin_store_role_switch_login_redirect_and_emulation_flow(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        Auth::guard('superadmin')->setUser($superAdmin);
        $manageCtrl = app(SuperAdminManageController::class);

        // 1. Create via SuperAdminManageController@storeAdmin
        $storeReq = Request::create('/super/admins/store', 'POST', [
            'name' => 'Managed Senior Lead',
            'email' => 'managed_senior@newdemo.com',
            'phone' => '9876500002',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'role_slug' => 'senior_survey_men',
        ]);
        $storeResp = $manageCtrl->storeAdmin($storeReq);
        $this->assertSame(302, $storeResp->getStatusCode());

        $seniorMember = Member::where('email', 'managed_senior@newdemo.com')->firstOrFail();
        $this->assertTrue($seniorMember->hasRole('senior_survey_men'));
        $this->assertSame(['senior_survey_men'], $seniorMember->assigned_roles);

        // 2. Role switch via SuperAdminManageController@updateRoleAdmin (admin -> senior_survey_men)
        $legacyAdmin = Role::where('slug', 'admin')->firstOrFail();
        $adminMember = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'Switchable Admin',
            'username' => 'switchable_admin',
            'email' => 'switchable@newdemo.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [$legacyAdmin->id],
            'slug' => 'switchable-admin',
        ]);
        $switchReq = Request::create("/super/admins/{$adminMember->id}/role", 'POST', [
            'role_slug' => 'senior_survey_men',
        ]);
        $manageCtrl->updateRoleAdmin($switchReq, $adminMember);
        $adminMember = $adminMember->fresh();
        $this->assertTrue($adminMember->hasRole('senior_survey_men'));
        $this->assertSame(['senior_survey_men'], $adminMember->assigned_roles);

        // 3. Login redirect resolves to admin.dashboard with active_role = senior_survey_men
        $resolved = app(MemberRoleRedirectResolver::class)->resolveForMember(
            $seniorMember,
            (int) Role::where('slug', 'senior_survey_men')->value('id'),
            null,
            'super.construction.dashboard',
            treatRoleThreeAsProjectAdmin: true
        );
        $this->assertSame('senior_survey_men', $resolved['active_role']);
        $this->assertSame(route('admin.dashboard'), $resolved['url']);

        // 4. Super Admin emulation sets active_role = senior_survey_men; default matrix allows project.create/project.view and blocks Foundation (role.view)
        $emulation = app(EmulationService::class)->startEmulation('admin', $seniorMember->id);
        $this->assertTrue($emulation['success']);
        $this->assertSame('senior_survey_men', session('active_role'));
        $this->assertSame(route('admin.dashboard'), $emulation['redirect']);

        $middleware = app(EnsureConstructionPermission::class);
        $okResponse = fn () => response('OK', 200);

        $getCreateMeta = Request::create('/admin/construction/projects/create-meta', 'GET');
        $getCreateMeta->headers->set('Accept', 'application/json');
        $this->assertSame(200, $middleware->handle($getCreateMeta, $okResponse, 'project.create')->getStatusCode());

        $postCreate = Request::create('/admin/construction/projects', 'POST');
        $postCreate->headers->set('Accept', 'application/json');
        $this->assertSame(200, $middleware->handle($postCreate, $okResponse, 'project.create')->getStatusCode());

        $getProjects = Request::create('/admin/construction/projects', 'GET');
        $this->assertSame(200, $middleware->handle($getProjects, $okResponse, 'project.view')->getStatusCode());

        $getRoles = Request::create('/super/role/list', 'GET');
        $getRoles->headers->set('Accept', 'application/json');
        $this->assertSame(403, $middleware->handle($getRoles, $okResponse, 'role.view')->getStatusCode());

        // Removing project.create dynamically from the company's senior_survey_men role blocks project.create with 403
        $companySeniorRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->firstOrFail();
        $projectCreateId = Permission::where('slug', 'project.create')->value('id');
        DB::table('construction_role_permissions')
            ->where('role_id', $companySeniorRole->id)
            ->where('permission_id', $projectCreateId)
            ->delete();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();

        $this->assertSame(403, $middleware->handle($postCreate, $okResponse, 'project.create')->getStatusCode());
    }

    public function test_deploy_workflow_auto_runs_role_seeder(): void
    {
        $yaml = file_get_contents(base_path('.github/workflows/deploy.yml'));

        $this->assertStringContainsString('php artisan db:seed --class=PermissionSeeder --force --no-interaction', $yaml);
        $this->assertStringContainsString('php artisan db:seed --class=RoleSeeder --force --no-interaction', $yaml);
    }

    public function test_duplicate_senior_survey_man_alias_role_is_deduplicated_and_assignments_migrated(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        // Simulate duplicate custom/default "Senior Survey Man" (slug: senior-survey-man)
        $dupLegacyRole = Role::create([
            'slug' => 'senior-survey-man',
            'name' => 'Senior Survey Man',
            'status' => 1,
            'is_default' => 0,
            'super_admin_id' => $superAdmin->id,
            'created_by' => $superAdmin->id,
        ]);

        $dupConstructionRole = ConstructionRole::create([
            'company_id' => $company->id,
            'slug' => 'senior-survey-man',
            'name' => 'Senior Survey Man',
            'status' => 'active',
            'is_system_role' => false,
        ]);

        $vikas = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'vikas saini',
            'username' => 'vikas_saini',
            'email' => 'vikassaini@gmail.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [$dupLegacyRole->id],
            'slug' => 'vikas-saini',
        ]);

        MemberRoleAssignment::create([
            'member_id' => $vikas->id,
            'role_id' => $dupConstructionRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Showroom',
            'project_code' => 'PRJ-00014',
            'status' => 'active',
        ]);

        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $vikas->id,
            'role_id' => $dupConstructionRole->id,
            'status' => 'active',
        ]);

        // Re-running provisioning merges & force-deletes duplicates
        app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($company->id);

        $this->assertSame(0, Role::withTrashed()->where('slug', 'senior-survey-man')->count());
        $this->assertSame(0, ConstructionRole::withTrashed()->where('slug', 'senior-survey-man')->count());
        $this->assertSame(1, Role::where('slug', 'senior_survey_men')->count());
        $this->assertSame(1, ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->count());

        $canonicalLegacy = Role::where('slug', 'senior_survey_men')->firstOrFail();
        $canonicalCompany = ConstructionRole::where('company_id', $company->id)->where('slug', 'senior_survey_men')->firstOrFail();

        $vikas = $vikas->fresh();
        $this->assertSame([$canonicalLegacy->id], array_map('intval', $vikas->roles));
        $this->assertTrue(
            MemberRoleAssignment::where('member_id', $vikas->id)
                ->where('role_id', $canonicalCompany->id)
                ->whereNull('project_id')
                ->where('status', 1)
                ->exists()
        );
        $this->assertTrue(
            ProjectTeamMember::where('project_id', $project->id)
                ->where('member_id', $vikas->id)
                ->where('role_id', $canonicalCompany->id)
                ->where('status', 'active')
                ->exists()
        );
    }

    public function test_employee_management_assigns_senior_survey_men_shows_badge_and_grants_176_permissions(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        $options = collect(EmployeeController::getMemberRoleOptions($superAdmin));
        $this->assertNotNull($options->firstWhere('slug', 'senior_survey_men'));
        $this->assertNull($options->firstWhere('slug', 'senior-survey-man'));

        $vikas = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'vikas saini',
            'username' => 'vikas_saini',
            'email' => 'vikassaini@gmail.com',
            'phone' => '9521343377',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [1],
            'slug' => 'vikas-saini',
        ]);

        Employee::create([
            'uuid' => (string) Str::uuid(),
            'member_id' => $vikas->id,
            'employee_id' => 'EMP-000635',
        ]);

        $controller = app(EmployeeController::class);
        $controller->syncMemberRoles($vikas->id, ['senior_survey_men']);

        $vikas = $vikas->fresh();
        $this->assertTrue($vikas->hasRole('senior_survey_men'));

        $authz = app(ConstructionAuthorizationService::class);
        ConstructionAuthorizationService::clearInMemoryCaches();
        $perms = $authz->permissionsFor($vikas);
        $this->assertCount(129, $perms);
        $this->assertContains('project.create', $perms);
        $this->assertContains('project.manage', $perms);
        $this->assertContains('vehicle.view', $perms);
        $this->assertContains('material.view', $perms);
        $this->assertNotContains('role.view', $perms);
        $this->assertNotContains('employee.manage', $perms);
        $this->assertNotContains('attendance.view', $perms);
        $this->assertNotContains('billing.view', $perms);

        // Verify EmployeeController@index displays Senior Survey Men badge
        Auth::guard('superadmin')->setUser($superAdmin);
        $inertiaResponse = $controller->index(Request::create('/super/employees/list', 'GET'));
        $ref = new \ReflectionProperty($inertiaResponse, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($inertiaResponse);
        $empRow = collect($props['employees']->items())->first();
        $this->assertNotNull($empRow);
        $this->assertContains('senior_survey_men', $empRow->member->assigned_roles);
        $this->assertContains('Senior Survey Men', $empRow->member->assigned_role_names);
    }

    public function test_one_senior_survey_men_auto_assigns_all_projects_and_two_enables_manual_assignment_and_scoping(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        $p1 = Project::create(['company_id' => $company->id, 'name' => 'Showroom', 'project_code' => 'PRJ-00014', 'status' => 'active']);
        $p2 = Project::create(['company_id' => $company->id, 'name' => 'Home Construction', 'project_code' => 'PRJ-00013', 'status' => 'active']);

        $vikas = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'Vikas Saini',
            'username' => 'vikas_saini',
            'email' => 'vikassaini@gmail.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [1],
            'slug' => 'vikas-saini',
        ]);

        $empCtrl = app(EmployeeController::class);
        $empCtrl->syncMemberRoles($vikas->id, ['senior_survey_men']);

        $svc = app(ProjectSeniorSurveyAssignmentService::class);
        $authz = app(ConstructionAuthorizationService::class);

        // With 1 Senior Survey Men: existing projects auto-assigned to Vikas
        $enriched = $svc->enrichProjectsCollection(Project::where('company_id', $company->id)->get(), $superAdmin);
        foreach ($enriched as $proj) {
            $this->assertSame(1, $proj->company_senior_survey_men_count);
            $this->assertSame('Vikas Saini', $proj->assigned_senior_survey_man['name'] ?? null);
        }

        // Newly created project also auto-assigns to sole Senior Survey Men
        $p3 = Project::create(['company_id' => $company->id, 'name' => 'Metro Survey', 'project_code' => 'PRJ-00015', 'status' => 'active']);
        $svc->reconcileProjectOnCreate($p3, $superAdmin);
        $assignedP3 = $svc->getAssignedSeniorSurveyMenForProjects([$p3->id], $company->id)[$p3->id];
        $this->assertCount(1, $assignedP3);
        $this->assertSame('Vikas Saini', $assignedP3[0]['name']);

        // Add 2nd Senior Survey Men (Anil Yadav)
        $anil = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'Anil Yadav',
            'username' => 'anil_yadav',
            'email' => 'anil@gmail.com',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [1],
            'slug' => 'anil-yadav',
        ]);
        $empCtrl->syncMemberRoles($anil->id, ['senior_survey_men']);

        // With 2 Senior Survey Men: new project starts unassigned
        $p4 = Project::create(['company_id' => $company->id, 'name' => 'Ajmer Metro', 'project_code' => 'PRJ-00016', 'status' => 'active']);
        $svc->reconcileProjectOnCreate($p4, $superAdmin);
        $this->assertSame([], $svc->getAssignedSeniorSurveyMenForProjects([$p4->id], $company->id)[$p4->id]);

        // SuperAdmin manually assigns P1 -> Vikas and P4 -> Anil via controller
        Auth::guard('superadmin')->setUser($superAdmin);
        $assignCtrl = app(ProjectSeniorSurveyAssignmentController::class);

        $req1 = Request::create("/super/construction/projects/{$p1->id}/assign-senior-survey", 'POST', ['member_id' => $vikas->id]);
        $req1->headers->set('Accept', 'application/json');
        $resp1 = $assignCtrl->store($req1, $p1);
        $this->assertSame(200, $resp1->getStatusCode());

        $req4 = Request::create("/super/construction/projects/{$p4->id}/assign-senior-survey", 'POST', ['member_id' => $anil->id]);
        $req4->headers->set('Accept', 'application/json');
        $resp4 = $assignCtrl->store($req4, $p4);
        $this->assertSame(200, $resp4->getStatusCode());

        $this->assertSame('Vikas Saini', $svc->getAssignedSeniorSurveyMenForProjects([$p1->id], $company->id)[$p1->id][0]['name']);
        $this->assertSame('Anil Yadav', $svc->getAssignedSeniorSurveyMenForProjects([$p4->id], $company->id)[$p4->id][0]['name']);

        // Reassign P4 -> Vikas replaces Anil cleanly on P4
        $req4Reassign = Request::create("/super/construction/projects/{$p4->id}/assign-senior-survey", 'POST', ['member_id' => $vikas->id]);
        $req4Reassign->headers->set('Accept', 'application/json');
        $assignCtrl->store($req4Reassign, $p4);
        $assignedP4After = $svc->getAssignedSeniorSurveyMenForProjects([$p4->id], $company->id)[$p4->id];
        $this->assertCount(1, $assignedP4After);
        $this->assertSame('Vikas Saini', $assignedP4After[0]['name']);

        // Reassign P4 back to Anil so Vikas & Anil each own distinct projects and verify scoping
        $svc->assignToProject($p2, $vikas->id, $superAdmin, true, false);
        $svc->assignToProject($p3, $vikas->id, $superAdmin, true, false);
        $svc->assignToProject($p4, $anil->id, $superAdmin, true, false);

        ConstructionAuthorizationService::clearInMemoryCaches();
        $vikasProjectIds = $authz->getProjects($vikas->fresh())->pluck('id')->map(fn ($id) => (int) $id)->all();
        $anilProjectIds = $authz->getProjects($anil->fresh())->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->assertContains($p1->id, $vikasProjectIds);
        $this->assertNotContains($p4->id, $vikasProjectIds);
        $this->assertSame([$p4->id], $anilProjectIds);

        // Senior Survey Men themselves CANNOT call assign-senior-survey (403)
        Auth::guard('superadmin')->logout();
        Auth::guard('admin')->setUser($vikas->fresh());
        session(['active_role' => 'senior_survey_men']);

        $this->assertFalse($svc->canManageSeniorSurveyAssignment($vikas->fresh(), $p1));
    }

    public function test_polluted_super_admin_assignment_is_cleaned_and_employee_remove_role_works(): void
    {
        [$company, $superAdmin] = $this->createExistingCompanyAndSuperAdmin();
        $this->seed(RoleSeeder::class);

        $superAdminCRole = ConstructionRole::whereNull('company_id')->where('slug', 'super_admin')->firstOrFail();

        // Genuine SuperAdmin mirror member
        $genuineSaMember = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'GoRun',
            'username' => 'gorun',
            'email' => $superAdmin->email,
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [Role::where('slug', 'super_admin')->value('id')],
            'slug' => 'super-admin',
        ]);
        MemberRoleAssignment::create([
            'member_id' => $genuineSaMember->id,
            'role_id' => $superAdminCRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        // Regular employee who previously had roles = [1] (Member) and got polluted super_admin assignment
        $vikas = Member::create([
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => 'vikas saini',
            'username' => 'vikas_saini',
            'email' => 'vikassaini@gmail.com',
            'phone' => '9521343377',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [1],
            'slug' => 'vikas-saini',
        ]);
        $vikasEmp = Employee::create([
            'uuid' => (string) Str::uuid(),
            'member_id' => $vikas->id,
            'employee_id' => 'EMP-000635',
        ]);
        MemberRoleAssignment::create([
            'member_id' => $vikas->id,
            'role_id' => $superAdminCRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Showroom',
            'project_code' => 'PRJ-00014',
            'status' => 'active',
        ]);

        $empCtrl = app(EmployeeController::class);
        $empCtrl->syncMemberRoles($vikas->id, ['senior_survey_men']);

        // Polluted super_admin assignment must be removed on Vikas, kept on GoRun
        $this->assertFalse(
            MemberRoleAssignment::where('member_id', $vikas->id)->where('role_id', $superAdminCRole->id)->exists()
        );
        $this->assertTrue(
            MemberRoleAssignment::where('member_id', $genuineSaMember->id)->where('role_id', $superAdminCRole->id)->exists()
        );

        Auth::guard('superadmin')->setUser($superAdmin);
        $indexResp = $empCtrl->index(Request::create('/super/employees/list', 'GET'));
        $ref = new \ReflectionProperty($indexResp, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($indexResp);
        $vikasRow = collect($props['employees']->items())->firstWhere('id', $vikasEmp->id);

        $this->assertNotNull($vikasRow);
        $serialized = $vikasRow->member->toArray();
        $this->assertSame(['Senior Survey Men'], $serialized['assigned_role_names']);
        $this->assertSame('senior_survey_men', $serialized['assigned_role_items'][0]['slug']);
        $this->assertTrue($serialized['assigned_role_items'][0]['removable']);

        // Remove Senior Survey Men directly via removeRole endpoint
        $removeReq = Request::create("/super/employees/remove-role/{$vikasEmp->uuid}", 'POST', [
            'role_slug' => 'senior_survey_men',
            'role_name' => 'Senior Survey Men',
        ]);
        $removeReq->headers->set('Accept', 'application/json');
        $removeResp = $empCtrl->removeRole($removeReq, $vikasEmp->uuid);
        $this->assertSame(200, $removeResp->getStatusCode());

        $vikas = $vikas->fresh();
        $this->assertFalse($vikas->hasRole('senior_survey_men'));
        $this->assertSame(
            [],
            app(ProjectSeniorSurveyAssignmentService::class)->getAssignedSeniorSurveyMenForProjects([$project->id], $company->id)[$project->id]
        );
    }

    public function test_product_super_admin_sees_and_manages_all_company_senior_surveyors_in_hod_department(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        $goRunCompany = Company::create(['name' => 'GoRun', 'status' => 'active']);
        $buildCorpCompany = Company::create(['name' => 'BuildCorp', 'status' => 'active']);

        $productOwner = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => null,
            'is_project_owner' => 1,
            'roles' => ['super_admin'],
            'name' => 'Super Admin',
            'email' => 'superadmin@gmail.com',
            'username' => 'superadmin',
            'phone' => '9999999999',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $goRunAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $goRunCompany->id,
            'is_project_owner' => 0,
            'roles' => ['super_admin'],
            'name' => 'GoRun',
            'email' => 'gorun@gmail.com',
            'username' => 'gorun',
            'phone' => '9888888888',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $buildCorpAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $buildCorpCompany->id,
            'is_project_owner' => 0,
            'roles' => ['super_admin'],
            'name' => 'BuildCorp Admin',
            'email' => 'buildcorp@gmail.com',
            'username' => 'buildcorp',
            'phone' => '9777777777',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($goRunCompany->id);
        app(CompanyRoleProvisioningService::class)->ensureSeniorSurveyMenProvisioned($buildCorpCompany->id);

        $hodCtrl = app(HodDepartmentController::class);
        $empCtrl = app(EmployeeController::class);

        // 1. GoRun creates Ajay Saini via HodDepartmentController@storeSenior
        Auth::guard('superadmin')->setUser($goRunAdmin);
        $hodCtrl->storeSenior(Request::create('/super/hod-department/senior', 'POST', [
            'name' => 'Ajay Saini',
            'email' => 'ajay@gmail.com',
            'phone' => '9521333411',
            'role' => 'Senior Surveyor / Survey Man',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]));

        // 2. GoRun assigns Senior Survey Men to existing employee vikas saini
        $vikas = Member::create([
            'created_by' => $goRunAdmin->id,
            'company_name' => $goRunCompany->name,
            'name' => 'vikas saini',
            'username' => 'vikassaini',
            'email' => 'vikassaini@gmail.com',
            'phone' => '9521343377',
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [1],
            'slug' => 'vikas-saini',
        ]);
        $vikasEmp = Employee::create([
            'uuid' => (string) Str::uuid(),
            'member_id' => $vikas->id,
            'employee_id' => 'EMP-000635',
        ]);
        $empCtrl->syncMemberRoles($vikas->id, ['senior_survey_men']);

        // 3. BuildCorp creates its own Senior Surveyor
        Auth::guard('superadmin')->setUser($buildCorpAdmin);
        $hodCtrl->storeSenior(Request::create('/super/hod-department/senior', 'POST', [
            'name' => 'Rohan Mehta',
            'email' => 'rohan@buildcorp.test',
            'phone' => '9111111111',
            'role' => 'Senior Surveyor / Survey Man',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]));
        $buildCorpSenior = Member::where('email', 'rohan@buildcorp.test')->firstOrFail();

        $extractProps = static function ($inertiaResponse): array {
            $ref = new \ReflectionProperty($inertiaResponse, 'props');
            $ref->setAccessible(true);
            return $ref->getValue($inertiaResponse);
        };

        // 4. GoRun sees only GoRun's 2 Senior Surveyors and cannot modify BuildCorp's
        Auth::guard('superadmin')->setUser($goRunAdmin);
        $goRunProps = $extractProps($hodCtrl->index(Request::create('/super/hod-department', 'GET')));
        $goRunNames = collect($goRunProps['seniorSurveyors'])->pluck('name')->sort()->values()->all();
        $this->assertSame(['Ajay Saini', 'vikas saini'], $goRunNames);
        $this->assertFalse($goRunProps['isProjectOwner']);
        foreach ($goRunProps['seniorSurveyors'] as $row) {
            $this->assertSame('GoRun', $row->resolved_company_name);
        }

        try {
            $hodCtrl->toggleSeniorStatus($buildCorpSenior);
            $this->fail('GoRun SuperAdmin must not toggle BuildCorp Senior Surveyor.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // 5. Product Super Admin (with company_id = null) sees ALL 3 Senior Surveyors with real company names
        Auth::guard('superadmin')->setUser($productOwner);
        $ownerProps = $extractProps($hodCtrl->index(Request::create('/super/hod-department', 'GET')));
        $this->assertTrue($ownerProps['isProjectOwner']);
        $this->assertCount(2, $ownerProps['companies']);

        $byEmail = collect($ownerProps['seniorSurveyors'])->keyBy('email');
        $this->assertCount(3, $byEmail);
        $this->assertSame('GoRun', $byEmail['ajay@gmail.com']->resolved_company_name);
        $this->assertSame($goRunCompany->id, $byEmail['ajay@gmail.com']->resolved_company_id);
        $this->assertSame('GoRun', $byEmail['vikassaini@gmail.com']->resolved_company_name);
        $this->assertSame('BuildCorp', $byEmail['rohan@buildcorp.test']->resolved_company_name);

        // Even if Product Super Admin has a company_id pointing to BuildCorp, it still sees all companies
        $productOwnerWithCompany = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $buildCorpCompany->id,
            'roles' => ['super_admin'],
            'name' => 'Root Owner With Company',
            'email' => 'owner2@gmail.com',
            'username' => 'owner2',
            'phone' => '9666666666',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);
        $productOwnerWithCompany->forceFill(['is_project_owner' => 1])->save();
        $productOwnerWithCompany = $productOwnerWithCompany->fresh();
        Auth::guard('superadmin')->setUser($productOwnerWithCompany);
        $owner2Props = $extractProps($hodCtrl->index(Request::create('/super/hod-department', 'GET')));
        $this->assertCount(3, $owner2Props['seniorSurveyors']);

        // 6. Product Super Admin creates, updates, toggles status, and removes a Senior Surveyor under GoRun
        Auth::guard('superadmin')->setUser($productOwner);
        $hodCtrl->storeSenior(Request::create('/super/hod-department/senior', 'POST', [
            'company_id' => $goRunCompany->id,
            'name' => 'Owner Created Senior',
            'email' => 'owner.senior@gorun.test',
            'phone' => '9444444444',
            'role' => 'Senior Surveyor / Survey Man',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]));
        $ownerCreated = Member::where('email', 'owner.senior@gorun.test')->firstOrFail();
        $this->assertSame('GoRun', $ownerCreated->company_name);
        $this->assertSame($goRunAdmin->id, (int) $ownerCreated->created_by);

        // GoRun also sees the Senior Surveyor created for GoRun by Product Super Admin
        Auth::guard('superadmin')->setUser($goRunAdmin);
        $goRunPropsAfter = $extractProps($hodCtrl->index(Request::create('/super/hod-department', 'GET')));
        $this->assertTrue(collect($goRunPropsAfter['seniorSurveyors'])->pluck('email')->contains('owner.senior@gorun.test'));

        Auth::guard('superadmin')->setUser($productOwner);
        $hodCtrl->updateSenior(Request::create("/super/hod-department/senior/{$ownerCreated->id}", 'PUT', [
            'name' => 'Owner Updated Senior',
            'email' => 'owner.senior@gorun.test',
            'phone' => '9444444445',
            'role' => 'Senior Surveyor / Survey Man',
        ]), $ownerCreated);
        $this->assertSame('Owner Updated Senior', $ownerCreated->fresh()->name);

        $hodCtrl->toggleSeniorStatus($ownerCreated->fresh());
        $this->assertSame(0, (int) $ownerCreated->fresh()->status);

        $hodCtrl->removeSenior($ownerCreated->fresh());
        $this->assertNull(Member::find($ownerCreated->id));
        $this->assertFalse(DB::table('hod_senior_surveyors')->where('senior_surveyor_member_id', $ownerCreated->id)->exists());

        // 7. Removing Senior Survey Men role via EmployeeController@removeRole removes vikas from HOD listing
        Auth::guard('superadmin')->setUser($goRunAdmin);
        $removeReq = Request::create("/super/employees/remove-role/{$vikasEmp->uuid}", 'POST', [
            'role_slug' => 'senior_survey_men',
            'role_name' => 'Senior Survey Men',
        ]);
        $removeReq->headers->set('Accept', 'application/json');
        $empCtrl->removeRole($removeReq, $vikasEmp->uuid);

        $this->assertFalse(DB::table('hod_senior_surveyors')->where('senior_surveyor_member_id', $vikas->id)->exists());

        Auth::guard('superadmin')->setUser($productOwner);
        $ownerPropsFinal = $extractProps($hodCtrl->index(Request::create('/super/hod-department', 'GET')));
        $finalEmails = collect($ownerPropsFinal['seniorSurveyors'])->pluck('email')->sort()->values()->all();
        $this->assertSame(['ajay@gmail.com', 'rohan@buildcorp.test'], $finalEmails);
    }
}
