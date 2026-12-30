<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\SuperAdmin\SuperAdminManageController;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Permission;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use App\Support\ConstructionDefaultRolePermissions;
use Database\Seeders\AttendancePermissionSeeder;
use Database\Seeders\DrawingApprovalAssignPermissionSeeder;
use Database\Seeders\FuelPermissionSeeder;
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

class NewSuperAdminDefaultPermissionsUnitTest extends TestCase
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
            $table->string('gst_number')->nullable();
            $table->text('address')->nullable();
            $table->string('status')->default('active');
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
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
            $table->string('profile_image')->nullable();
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
            $table->string('company_name')->nullable();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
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

        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    protected function tearDown(): void
    {
        Auth::guard('superadmin')->logout();
        ReferenceCatalogCache::forgetSystemRoles();
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
        parent::tearDown();
    }

    private function permissionSlugsForRoleId(int $roleId): array
    {
        $slugs = DB::table('construction_role_permissions')
            ->join('construction_permissions', 'construction_permissions.id', '=', 'construction_role_permissions.permission_id')
            ->where('construction_role_permissions.role_id', $roleId)
            ->pluck('construction_permissions.slug')
            ->all();
        sort($slugs);

        return $slugs;
    }

    public function test_new_super_admin_receives_exact_sheet_matrix_and_existing_companies_are_untouched(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);

        $ownerCompany = Company::create(['name' => 'Root Owner Co', 'status' => 'active']);
        $projectOwner = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $ownerCompany->id,
            'is_project_owner' => 1,
            'roles' => ['super_admin'],
            'name' => 'Root Owner',
            'email' => 'owner@cadmax.test',
            'username' => 'root_owner',
            'phone' => '9999999999',
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        // Create an existing company with custom-edited role permissions
        $existingCompany = Company::create(['name' => 'Existing Tenant Co', 'status' => 'active']);
        $existingRoles = app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($existingCompany->id);
        $keepPermId = (int) Permission::where('slug', 'dashboard.view')->value('id');
        foreach (['senior_survey_men', 'vehicle_driver', 'draft_person', 'admin'] as $slug) {
            DB::table('construction_role_permissions')->where('role_id', $existingRoles[$slug]->id)->delete();
            DB::table('construction_role_permissions')->insert([
                'role_id' => $existingRoles[$slug]->id,
                'permission_id' => $keepPermId,
                'surface' => 'both',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Create a brand new Super Admin via SuperAdminManageController::storeSuperAdmin()
        Auth::guard('superadmin')->setUser($projectOwner);
        $request = Request::create('/super/super-admins/store', 'POST', [
            'name' => 'New Tenant SuperAdmin',
            'email' => 'newtenant@cadmax.test',
            'username' => 'newtenant',
            'phone' => '9876543210',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'company_name' => 'New Tenant Constructions',
            'company_legal_name' => 'New Tenant Constructions Pvt Ltd',
            'company_email' => 'info@newtenant.test',
            'company_phone' => '9876543211',
        ]);

        $response = app(SuperAdminManageController::class)->storeSuperAdmin($request);
        $this->assertSame(302, $response->getStatusCode());

        $newSuperAdmin = SuperAdmin::where('email', 'newtenant@cadmax.test')->firstOrFail();
        $newCompanyId = (int) $newSuperAdmin->company_id;
        $this->assertGreaterThan(0, $newCompanyId);

        // 1. Verify EVERY default role on the newly created company matches the exact spreadsheet matrix
        $expectedCounts = [
            'draft_person' => 62,
            'surveyor' => 62,
            'vehicle_driver' => 62,
            'account' => 110,
            'senior_survey_men' => 129,
            'manager' => 177,
            'project_admin' => 177,
            'admin' => 177,
            'super_admin' => Permission::count(),
        ];

        $this->assertSame(179, Permission::count());

        foreach ($expectedCounts as $slug => $expectedCount) {
            $role = ConstructionRole::where('company_id', $newCompanyId)
                ->where('slug', $slug)
                ->first();
            $this->assertNotNull($role, "New Super Admin company missing '{$slug}' role.");

            $assignedSlugs = $this->permissionSlugsForRoleId($role->id);
            $this->assertCount($expectedCount, $assignedSlugs, "Unexpected permission count for '{$slug}'.");

            if ($slug !== 'super_admin') {
                $expectedSlugs = ConstructionDefaultRolePermissions::permissionSlugsForRole($slug);
                sort($expectedSlugs);
                $this->assertSame($expectedSlugs, $assignedSlugs, "Assigned slugs mismatch for '{$slug}'.");
            }
        }

        // Spot-check key sheet rules on new company
        $newDriverSlugs = $this->permissionSlugsForRoleId(
            ConstructionRole::where('company_id', $newCompanyId)->where('slug', 'vehicle_driver')->value('id')
        );
        $this->assertNotContains('vehicle.view', $newDriverSlugs);
        $this->assertNotContains('fuel_entry.view', $newDriverSlugs);
        $this->assertContains('dashboard.view', $newDriverSlugs);
        $this->assertContains('project.create', $newDriverSlugs);

        $newSeniorSlugs = $this->permissionSlugsForRoleId(
            ConstructionRole::where('company_id', $newCompanyId)->where('slug', 'senior_survey_men')->value('id')
        );
        $this->assertContains('project.create', $newSeniorSlugs);
        $this->assertContains('vehicle.view', $newSeniorSlugs);
        $this->assertContains('material.view', $newSeniorSlugs);
        $this->assertNotContains('attendance.view', $newSeniorSlugs);
        $this->assertNotContains('billing.view', $newSeniorSlugs);
        $this->assertNotContains('employee.view', $newSeniorSlugs);
        $this->assertNotContains('role.view', $newSeniorSlugs);

        // 2. Existing company custom permissions must remain completely untouched after creating a new Super Admin
        foreach (['senior_survey_men', 'vehicle_driver', 'draft_person', 'admin'] as $slug) {
            $this->assertSame(
                ['dashboard.view'],
                $this->permissionSlugsForRoleId($existingRoles[$slug]->id),
                "Creating a new Super Admin must not modify existing company '{$slug}' permissions."
            );
        }

        // 3. Re-running deployment seeders must NOT overwrite existing company senior_survey_men / vehicle_driver / draft_person
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(AttendancePermissionSeeder::class);
        $this->seed(FuelPermissionSeeder::class);
        $this->seed(DrawingApprovalAssignPermissionSeeder::class);
        $this->seed(RoleSeeder::class);

        foreach (['senior_survey_men', 'vehicle_driver', 'draft_person'] as $slug) {
            $this->assertSame(
                ['dashboard.view'],
                $this->permissionSlugsForRoleId($existingRoles[$slug]->id),
                "Re-running seeders must preserve existing company custom '{$slug}' permissions."
            );
        }

        // Global templates stay cleanly synced to exact sheet counts after all seeders run
        foreach (['draft_person' => 62, 'surveyor' => 62, 'vehicle_driver' => 62, 'account' => 110, 'senior_survey_men' => 129, 'manager' => 177, 'project_admin' => 177, 'admin' => 177] as $slug => $count) {
            $globalRoleId = ConstructionRole::whereNull('company_id')->where('slug', $slug)->value('id');
            $this->assertNotNull($globalRoleId, "Global template missing '{$slug}'.");
            $this->assertCount($count, $this->permissionSlugsForRoleId($globalRoleId), "Global template '{$slug}' count drifted after seeders.");
        }
    }
}
