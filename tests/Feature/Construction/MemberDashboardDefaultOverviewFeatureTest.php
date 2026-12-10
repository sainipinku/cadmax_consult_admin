<?php

namespace Tests\Feature\Construction;

use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Permission;
use App\Models\Project;
use App\Models\SurveyVisit;
use App\Models\Task;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberDashboardDefaultOverviewFeatureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_member_dashboard_returns_all_projects_tasks_and_attendance_overview_by_default(): void
    {
        $suffix = Str::lower(Str::random(6));
        $company = Company::create(['name' => "Overview Co {$suffix}", 'status' => 'active']);
        $client = Client::create([
            'company_id' => $company->id,
            'client_code' => Client::generateUniqueClientCode(),
            'name' => "Overview Client {$suffix}",
            'phone' => '9876543210',
            'status' => 'active',
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => 1,
            'company_name' => $company->name,
            'name' => "Overview Member {$suffix}",
            'username' => "ovm_{$suffix}",
            'slug' => Str::slug("ovm-{$suffix}"),
            'email' => "ovm_{$suffix}@example.com",
            'phone' => '9' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'status' => 1,
            'roles' => [5],
        ]);

        $draftRole = ConstructionRole::firstOrCreate(
            ['company_id' => null, 'slug' => 'draft_person'],
            ['name' => 'Draft Person', 'status' => 'active', 'is_system_role' => true]
        );
        $dashPerm = Permission::firstOrCreate(
            ['slug' => 'dashboard.view'],
            ['name' => 'View ERP Dashboard', 'module' => 'Overview']
        );
        $draftRole->permissions()->syncWithoutDetaching([$dashPerm->id]);

        $runningProject = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => "PRJ-R-{$suffix}",
            'name' => 'Running Drafting Project',
            'slug' => Str::slug("running-{$suffix}"),
            'status' => 'active',
            'current_stage' => 'drafting_in_progress',
        ]);
        $completedProject = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => "PRJ-C-{$suffix}",
            'name' => 'Completed Handover Project',
            'slug' => Str::slug("completed-{$suffix}"),
            'status' => 'completed',
            'current_stage' => 'completed',
        ]);
        $pendingProject = Project::create([
            'company_id' => $company->id,
            'client_id' => $client->id,
            'project_code' => "PRJ-P-{$suffix}",
            'name' => 'Pending Budget Project',
            'slug' => Str::slug("pending-{$suffix}"),
            'status' => 'draft',
            'current_stage' => 'budget_pending',
        ]);

        foreach ([$runningProject, $completedProject, $pendingProject] as $prj) {
            MemberRoleAssignment::create([
                'member_id' => $member->id,
                'role_id' => $draftRole->id,
                'project_id' => $prj->id,
                'status' => 1,
            ]);
        }

        Task::create([
            'project_id' => $runningProject->id,
            'task_code' => 'TSK-1',
            'title' => 'Active Drafting Task',
            'status' => 'in_progress',
            'member_id' => $member->id,
            'progress_percent' => 50,
        ]);
        Task::create([
            'project_id' => $runningProject->id,
            'task_code' => 'TSK-2',
            'title' => 'Queued Task',
            'status' => 'pending',
            'member_id' => $member->id,
            'progress_percent' => 0,
        ]);
        Task::create([
            'project_id' => $completedProject->id,
            'task_code' => 'TSK-3',
            'title' => 'Done Task',
            'status' => 'completed',
            'member_id' => $member->id,
            'progress_percent' => 100,
        ]);

        $checkIn = now()->subHours(5);
        AttendanceRecord::create([
            'member_id' => $member->id,
            'company_id' => $company->id,
            'project_id' => $runningProject->id,
            'attendance_date' => now()->toDateString(),
            'check_in_at' => $checkIn,
            'check_out_at' => $checkIn->copy()->addHours(4),
            'attendance_type' => 'present',
            'status' => 'approved',
        ]);
        SurveyVisit::create([
            'project_id' => $runningProject->id,
            'member_id' => $member->id,
            'checked_in_by_member_id' => $member->id,
            'check_in_at' => $checkIn,
            'duration_minutes' => 240,
            'status' => 2,
        ]);

        $response = $this->actingAs($member, 'member')->get(route('member.construction.dashboard'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Member/Construction/Dashboard')
            ->where('active_project', null)
            ->where('active_role', null)
            ->where('dashboard.overview.scope', 'all')
            ->where('dashboard.overview.projects.total', 3)
            ->where('dashboard.overview.projects.running', 1)
            ->where('dashboard.overview.projects.completed', 1)
            ->where('dashboard.overview.projects.pending', 1)
            ->where('dashboard.overview.tasks.total', 3)
            ->where('dashboard.overview.tasks.running', 1)
            ->where('dashboard.overview.tasks.pending', 1)
            ->where('dashboard.overview.tasks.completed', 1)
            ->where('dashboard.overview.attendance.present_days', 1)
            ->where('dashboard.overview.attendance.attendance_avg_percent', 100)
            ->where('dashboard.overview.attendance.total_working_hours', '4h 0m')
            ->has('dashboard.overview.project_breakdown', 3)
        );
    }
}
