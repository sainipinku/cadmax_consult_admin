<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Services\Construction\CompanyRoleProvisioningService;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NewProjectQuickPopupFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private function actingOnlyAs($user, string $guard)
    {
        foreach (['superadmin', 'admin', 'member', 'web'] as $g) {
            if (auth()->guard($g)->check()) {
                auth()->guard($g)->logout();
            }
        }
        session()->flush();

        return $this->actingAs($user, $guard);
    }

    public function test_super_admin_and_admin_can_fetch_create_meta_and_create_project_from_popup(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $suffix = Str::random(5);
        $company = Company::create(['name' => "Popup Co {$suffix}", 'status' => 'active']);
        $client = Client::create([
            'company_id' => $company->id,
            'name' => "Popup Client {$suffix}",
            'client_code' => "CLI-{$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => "Super Popup {$suffix}",
            'email' => "superpopup-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);
        app(CompanyRoleProvisioningService::class)->syncAllSuperAdminAndAdminPermissions();

        // 1. SuperAdmin create-meta JSON works cleanly
        $this->actingOnlyAs($superAdmin, 'superadmin')
            ->getJson(route('super.construction.projects.create-meta'))
            ->assertOk()
            ->assertJsonPath('user_company_id', $company->id)
            ->assertJsonStructure(['companies', 'clients', 'user_company_id', 'next_project_code']);

        // 2. SuperAdmin stores project & redirects to super.construction.projects.show
        $superResponse = $this->actingOnlyAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.store'), [
                'company_id' => $company->id,
                'client_id' => $client->id,
                'name' => "Super Popup Project {$suffix}",
                'priority' => 'medium',
            ]);

        $superProject = Project::where('name', "Super Popup Project {$suffix}")->firstOrFail();
        $superResponse->assertRedirect(route('super.construction.projects.show', $superProject));

        // 3. Company/Project Admin with project.create permission fetches admin create-meta & creates project
        $projectAdminSysRole = Role::firstOrCreate(
            ['slug' => 'project_admin'],
            ['name' => 'Project Admin', 'status' => 1, 'is_default' => 1, 'created_by' => 1]
        );
        $adminMember = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_id' => $company->id,
            'name' => "Admin Popup {$suffix}",
            'username' => "admin_popup_{$suffix}",
            'slug' => "admin-popup-{$suffix}",
            'email' => "adminpopup-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
            'is_admin' => true,
            'company_name' => $company->name,
            'roles' => [$projectAdminSysRole->id],
        ]);

        $projectAdminRole = ConstructionRole::where('company_id', $company->id)
            ->where('slug', 'project_admin')
            ->firstOrFail();

        $createPerm = Permission::where('slug', 'project.create')->firstOrFail();
        DB::table('construction_role_permissions')->insertOrIgnore([
            'role_id' => $projectAdminRole->id,
            'permission_id' => $createPerm->id,
        ]);

        MemberRoleAssignment::firstOrCreate([
            'member_id' => $adminMember->id,
            'role_id' => $projectAdminRole->id,
        ], [
            'status' => 1,
        ]);

        $this->actingOnlyAs($adminMember, 'admin')
            ->get(route('admin.construction.projects.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Construction/Projects/Index')
                ->where('user_company_id', $company->id)
                ->has('companies')
                ->has('clients')
            );

        $this->actingOnlyAs($adminMember, 'admin')
            ->getJson(route('admin.construction.projects.create-meta'))
            ->assertOk()
            ->assertJsonPath('user_company_id', $company->id);

        $adminResponse = $this->actingOnlyAs($adminMember, 'admin')
            ->post(route('admin.construction.projects.store'), [
                'company_id' => $company->id,
                'client_id' => $client->id,
                'name' => "Admin Popup Project {$suffix}",
                'priority' => 'high',
            ]);

        $adminProject = Project::where('name', "Admin Popup Project {$suffix}")->firstOrFail();
        $adminResponse->assertRedirect(route('admin.construction.projects.show', $adminProject));

        $this->actingOnlyAs($adminMember, 'admin')
            ->get(route('admin.construction.projects.show', $adminProject))
            ->assertOk();

        // Scoped project_admin member (without company-wide admin role) must also see their newly created project immediately
        $scopedMember = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_id' => $company->id,
            'name' => "Scoped Creator {$suffix}",
            'username' => "scoped_creator_{$suffix}",
            'slug' => "scoped-creator-{$suffix}",
            'email' => "scopedcreator-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
        ]);

        $surveyorRole = ConstructionRole::firstOrCreate(
            ['slug' => 'surveyor', 'company_id' => $company->id],
            ['name' => 'Surveyor', 'is_system_role' => true, 'status' => 'active']
        );
        DB::table('construction_role_permissions')->insertOrIgnore([
            'role_id' => $surveyorRole->id,
            'permission_id' => $createPerm->id,
        ]);
        $viewPerm = Permission::where('slug', 'project.view')->firstOrFail();
        DB::table('construction_role_permissions')->insertOrIgnore([
            'role_id' => $surveyorRole->id,
            'permission_id' => $viewPerm->id,
        ]);
        MemberRoleAssignment::create([
            'member_id' => $scopedMember->id,
            'role_id' => $surveyorRole->id,
            'status' => 1,
        ]);

        $scopedResponse = $this->actingOnlyAs($scopedMember, 'admin')
            ->post(route('admin.construction.projects.store'), [
                'company_id' => $company->id,
                'client_id' => $client->id,
                'name' => "Scoped Popup Project {$suffix}",
                'priority' => 'medium',
            ]);

        $scopedProject = Project::where('name', "Scoped Popup Project {$suffix}")->firstOrFail();
        $scopedResponse->assertRedirect(route('admin.construction.projects.show', $scopedProject));

        $this->assertTrue(
            ProjectTeamMember::where('project_id', $scopedProject->id)
                ->where('member_id', $scopedMember->id)
                ->exists()
        );

        $this->actingOnlyAs($scopedMember, 'admin')
            ->get(route('admin.construction.projects.show', $scopedProject))
            ->assertOk();
    }

    public function test_admin_without_project_create_permission_receives_403_on_admin_create_meta_and_store(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $suffix = Str::random(5);
        $company = Company::create(['name' => "Restricted Popup Co {$suffix}", 'status' => 'active']);
        $role = ConstructionRole::firstOrCreate(
            ['slug' => 'surveyor', 'company_id' => $company->id],
            ['name' => 'Surveyor', 'is_system_role' => true, 'status' => 'active']
        );
        $createPerm = Permission::where('slug', 'project.create')->firstOrFail();
        DB::table('construction_role_permissions')
            ->where('role_id', $role->id)
            ->where('permission_id', $createPerm->id)
            ->delete();

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => "No Create Admin {$suffix}",
            'username' => "nocreate_{$suffix}",
            'slug' => "no-create-{$suffix}",
            'email' => "nocreate-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => Member::STATUS_ACTIVE,
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $role->id,
            'status' => 1,
        ]);

        $this->actingOnlyAs($member, 'admin')
            ->getJson(route('admin.construction.projects.create-meta'))
            ->assertStatus(403);

        $this->actingOnlyAs($member, 'admin')
            ->postJson(route('admin.construction.projects.store'), [
                'company_id' => $company->id,
                'name' => 'Blocked Project',
                'priority' => 'medium',
            ])
            ->assertStatus(403);
    }
}
