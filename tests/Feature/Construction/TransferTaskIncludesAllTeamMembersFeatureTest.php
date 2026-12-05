<?php

namespace Tests\Feature\Construction;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Role;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Services\Construction\CompanyRoleProvisioningService;
use Database\Seeders\Construction\FoundationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SuperAdminPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class TransferTaskIncludesAllTeamMembersFeatureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_project_show_includes_custom_draft_person_in_team_members_and_transfer_accepts_them(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(SuperAdminPermissionSeeder::class);
        $this->seed(FoundationSeeder::class);

        $company = Company::create([
            'name' => 'Transfer Dropdown Co ' . Str::upper(Str::random(4)),
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => ['super_admin'],
            'name' => 'Company Owner',
            'email' => 'owner-td-' . Str::lower(Str::random(5)) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
            'status' => 1,
        ]);

        app(CompanyRoleProvisioningService::class)->provisionCompanyRoles($company->id);
        app(CompanyRoleProvisioningService::class)->syncAllSuperAdminAndAdminPermissions();

        $draftRole = ConstructionRole::create([
            'company_id' => $company->id,
            'name' => 'Draft Person 22',
            'slug' => 'draft_person_22',
            'is_system_role' => false,
            'status' => 'active',
        ]);
        $surveyRole = ConstructionRole::where('company_id', $company->id)->where('slug', 'surveyor')->firstOrFail();

        $draftSysRole = Role::firstOrCreate(['slug' => 'draft_person'], ['name' => 'Draft Person', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);
        $surveySysRole = Role::firstOrCreate(['slug' => 'surveyor'], ['name' => 'Surveyor', 'status' => 1, 'is_default' => 1, 'created_by' => 1]);

        $makeMember = function (string $name, Role $sysRole, ConstructionRole $cRole) use ($company, $superAdmin): Member {
            $token = Str::lower(Str::random(5));
            $member = Member::create([
                'uuid' => (string) Str::uuid(),
                'created_by' => $superAdmin->id,
                'company_name' => $company->name,
                'name' => $name,
                'username' => Str::slug($name) . '_' . $token,
                'slug' => Str::slug($name) . '-' . $token,
                'email' => Str::slug($name) . "-{$token}@example.com",
                'phone' => (string) random_int(7000000000, 9999999999),
                'password' => Hash::make('password123'),
                'status' => 1,
                'roles' => [$sysRole->id],
            ]);

            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $cRole->id,
                'project_id' => null,
                'status' => 1,
            ]);

            return $member;
        };

        $draftPerson = $makeMember('Abhishek Tiwari', $draftSysRole, $draftRole);
        $surveyor = $makeMember('Anil Yadav', $surveySysRole, $surveyRole);

        $client = Client::create([
            'company_id' => $company->id,
            'client_code' => 'CL-' . Str::upper(Str::random(5)),
            'name' => 'Client TD',
            'status' => 'active',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => 'PRJ-' . Str::upper(Str::random(5)),
            'name' => 'Transfer Dropdown Project',
            'slug' => 'td-proj-' . Str::lower(Str::random(5)),
            'status' => 'active',
        ]);

        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $draftPerson->id,
            'role_id' => $draftRole->id,
            'assignment_scope' => 'Drafting and revisions',
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $surveyor->id,
            'role_id' => $surveyRole->id,
            'assignment_scope' => 'Field survey execution',
            'status' => 'active',
        ]);

        $plan = ExecutionPlan::create([
            'project_id' => $project->id,
            'plan_code' => 'EXP-' . $project->id . '-1',
            'title' => 'Execution Plan',
            'status' => 'active',
        ]);

        $unifiedTask = Task::create([
            'project_id' => $project->id,
            'task_code' => 'TSK-00020',
            'title' => 'sejeeebe',
            'status' => 'planned',
            'priority' => 'medium',
        ]);

        ExecutionTask::create([
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'task_code' => 'TSK-00020',
            'title' => 'sejeeebe',
            'status' => 'planned',
            'priority' => 'medium',
        ]);

        $showResponse = $this->actingAs($superAdmin, 'superadmin')
            ->get(route('super.construction.projects.show', $project->id));
        $showResponse->assertOk();

        $teamMembersProp = collect($showResponse->inertiaProps('project.team_members'));
        $memberIdsInTeam = $teamMembersProp->pluck('member_id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains($draftPerson->id, $memberIdsInTeam);
        $this->assertContains($surveyor->id, $memberIdsInTeam);

        // Transferring task directly to the Draft Person 22 member succeeds cleanly
        $transferResponse = $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.transfer', [$project->id, $unifiedTask->id]), [
                'member_id' => $draftPerson->id,
                'notes' => 'Assigned directly from Assign / Transfer Task dropdown',
                'create_drafting_job' => false,
            ]);

        $transferResponse->assertSessionHasNoErrors();
        $transferResponse->assertRedirect();

        $this->assertSame($draftPerson->id, (int) $unifiedTask->fresh()->assigned_supervisor_member_id);
        $this->assertSame('in_progress', $unifiedTask->fresh()->status);
    }
}
