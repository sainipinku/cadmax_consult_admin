<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\SuperAdmin\HodDepartmentController;
use App\Http\Controllers\SuperAdmin\RolesController;
use App\Http\Controllers\SuperAdmin\SuperAdminManageController;
use App\Http\Middleware\EnsureConstructionPermission;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Auth\MemberRoleRedirectResolver;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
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

        $this->assertContains('project.create', $adminPerms);
        $this->assertCount(177, $adminPerms);
        $this->assertCount(176, $globalSeniorPerms);
        $this->assertCount(176, $companySeniorPerms);
        $this->assertNotContains('project.create', $globalSeniorPerms);
        $this->assertNotContains('project.create', $companySeniorPerms);

        $expected = array_values(array_diff($adminPerms, ['project.create']));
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
        $this->assertNotContains('project.create', $companySeniorPerms);
        $this->assertContains('project.manage', $companySeniorPerms);
        $this->assertContains('project.view', $companySeniorPerms);
        $this->assertContains('project.edit', $companySeniorPerms);
        $this->assertContains('project.delete', $companySeniorPerms);
        $this->assertCount(176, $companySeniorPerms);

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
        $this->assertCount(176, $senior->permissions);
        $this->assertNotContains('project.create', $senior->permission_slugs);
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

        $this->assertTrue($authz->hasAnyPermission($member, ['project.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.view']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.edit']));
        $this->assertTrue($authz->hasAnyPermission($member, ['project.delete']));
        $this->assertTrue($authz->hasAnyPermission($member, ['employee.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['role.view']));
        $this->assertTrue($authz->hasAnyPermission($member, ['client.manage']));
        $this->assertTrue($authz->hasAnyPermission($member, ['billing.manage']));
        $this->assertFalse($authz->hasAnyPermission($member, ['project.create']));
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
            $this->assertFalse($authz->hasAnyPermission($member, ['project.create']));
            $this->assertTrue($authz->hasAnyPermission($member, ['project.manage']));
            $this->assertTrue($authz->hasAnyPermission($member, ['project.edit']));
            $this->assertTrue($authz->hasAnyPermission($member, ['role.view']));
            $this->assertTrue($authz->hasAnyPermission($member, ['employee.manage']));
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

        // 4. Super Admin emulation sets active_role = senior_survey_men, and EnsureConstructionPermission blocks GET & POST project.create
        $emulation = app(EmulationService::class)->startEmulation('admin', $seniorMember->id);
        $this->assertTrue($emulation['success']);
        $this->assertSame('senior_survey_men', session('active_role'));
        $this->assertSame(route('admin.dashboard'), $emulation['redirect']);

        $middleware = app(EnsureConstructionPermission::class);
        $okResponse = fn () => response('OK', 200);

        $getCreateMeta = Request::create('/admin/construction/projects/create-meta', 'GET');
        $getCreateMeta->headers->set('Accept', 'application/json');
        $this->assertSame(403, $middleware->handle($getCreateMeta, $okResponse, 'project.create')->getStatusCode());

        $postCreate = Request::create('/admin/construction/projects', 'POST');
        $postCreate->headers->set('Accept', 'application/json');
        $this->assertSame(403, $middleware->handle($postCreate, $okResponse, 'project.create')->getStatusCode());

        $getProjects = Request::create('/admin/construction/projects', 'GET');
        $this->assertSame(200, $middleware->handle($getProjects, $okResponse, 'project.view')->getStatusCode());

        $getRoles = Request::create('/super/role/list', 'GET');
        $this->assertSame(200, $middleware->handle($getRoles, $okResponse, 'role.view')->getStatusCode());
    }

    public function test_deploy_workflow_auto_runs_role_seeder(): void
    {
        $yaml = file_get_contents(base_path('.github/workflows/deploy.yml'));

        $this->assertStringContainsString('php artisan db:seed --class=PermissionSeeder --force --no-interaction', $yaml);
        $this->assertStringContainsString('php artisan db:seed --class=RoleSeeder --force --no-interaction', $yaml);
    }
}
