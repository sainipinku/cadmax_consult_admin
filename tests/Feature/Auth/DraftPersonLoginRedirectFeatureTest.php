<?php

namespace Tests\Feature\Auth;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\SuperAdmin;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DraftPersonLoginRedirectFeatureTest extends TestCase
{
    use DatabaseTransactions;

    private function createDraftFixture(bool $withGlobalRole = true, int $projectCount = 1, bool $alsoAdmin = false): array
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $suffix = Str::lower(Str::random(6));
        $company = Company::create([
            'name' => "Draft Login Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => "SA {$suffix}",
            'email' => "sa_draft_{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'company_name' => $company->name,
            'name' => "Draft Member {$suffix}",
            'username' => "draft_{$suffix}",
            'slug' => Str::slug("draft-{$suffix}"),
            'email' => "draft_{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => $alsoAdmin ? [9, 5] : [5],
        ]);

        $draftRole = ConstructionRole::whereNull('company_id')->where('slug', 'draft_person')->firstOrFail();
        $draftPerm = Permission::where('slug', 'drafting.manage')->firstOrFail();
        $draftRole->permissions()->syncWithoutDetaching([$draftPerm->id]);

        if ($withGlobalRole) {
            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $draftRole->id,
                'project_id' => null,
                'status' => 1,
            ]);
        }

        if ($alsoAdmin) {
            $adminRole = ConstructionRole::whereNull('company_id')->where('slug', 'admin')->firstOrFail();
            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $adminRole->id,
                'project_id' => null,
                'status' => 1,
            ]);
        }

        $client = Client::create([
            'company_id' => $company->id,
            'client_code' => Client::generateUniqueClientCode(),
            'name' => "Draft Client {$suffix}",
            'phone' => '9876543210',
            'status' => 'active',
        ]);

        $projects = [];
        for ($i = 1; $i <= $projectCount; $i++) {
            $project = Project::create([
                'company_id' => $company->id,
                'client_id' => $client->id,
                'project_code' => "PRJ-D{$i}-{$suffix}",
                'name' => "Draft Project {$i} {$suffix}",
                'slug' => Str::slug("draft-prj-{$i}-{$suffix}"),
                'status' => 'active',
                'current_stage' => 'drafting_in_progress',
            ]);
            $projects[] = $project;

            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $draftRole->id,
                'project_id' => $project->id,
                'status' => 1,
            ]);
        }

        return [$member, $projects];
    }

    public function test_draft_person_login_redirects_to_role_dashboard_not_drafting_url(): void
    {
        [$member] = $this->createDraftFixture(withGlobalRole: true, projectCount: 1);

        $response = $this->post(route('super.login.verify'), [
            'identifier' => $member->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('member.construction.dashboard', ['role' => 'draft_person']));
        $this->followRedirects($response)->assertOk();

        // Revisiting /super/login or /login while authenticated stays on the role dashboard
        $this->get(route('super.login'))
            ->assertRedirect(route('member.construction.dashboard', ['role' => 'draft_person']));
        $this->get(route('login'))
            ->assertRedirect(route('member.construction.dashboard', ['role' => 'draft_person']));
    }

    public function test_dual_admin_and_draft_person_login_prioritizes_admin_dashboard(): void
    {
        [$member] = $this->createDraftFixture(withGlobalRole: true, projectCount: 1, alsoAdmin: true);

        $response = $this->post(route('super.login.verify'), [
            'identifier' => $member->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
    }

    public function test_project_scoped_multi_project_draft_person_loads_dashboard_without_403(): void
    {
        [$member] = $this->createDraftFixture(withGlobalRole: false, projectCount: 2);

        $response = $this->post(route('super.login.verify'), [
            'identifier' => $member->email,
            'password' => 'secret123',
        ]);

        $response->assertRedirect(route('member.construction.dashboard', ['role' => 'draft_person']));
        Auth::guard('admin')->user()->refresh();
        $this->followRedirects($response)->assertOk();
    }
}
