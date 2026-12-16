<?php

namespace Tests\Feature\Member;

use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveyPlanMember;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\TaskAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberDashboardSurveyOverviewCountsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_survey_overview_counts_projects_ist_today_visits_pending_and_completed_tasks_properly(): void
    {
        // Freeze time at 01:15 AM IST on 2026-12-16 (= 2026-12-15 19:45:00 UTC) to verify IST boundary
        Carbon::setTestNow(Carbon::parse('2026-12-15 19:45:00', 'UTC'));

        $admin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'roles' => json_encode(['super_admin']),
            'name' => 'Super Admin',
            'email' => 'admin-overview@example.com',
            'phone' => '9999999999',
            'whatsapp_phone' => '9999999999',
            'password' => 'password',
        ]);

        $company = Company::create(['name' => 'Survey Co', 'status' => 'active']);
        $client = Client::create([
            'company_id' => $company->id,
            'client_code' => 'CLI-OV01',
            'name' => 'Overview Client',
            'status' => 'active',
        ]);

        $surveyorRole = ConstructionRole::create([
            'company_id' => $company->id,
            'name' => 'Survey Man',
            'slug' => 'surveyor',
            'status' => 'active',
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $admin->id,
            'company_id' => $company->id,
            'name' => 'Ram ji',
            'username' => 'ram-ji-survey',
            'email' => 'ramji@example.com',
            'phone' => '9876543210',
            'password' => 'password',
            'slug' => 'ram-ji-survey',
            'status' => 1,
        ]);

        $projects = [];
        for ($i = 1; $i <= 4; $i++) {
            $project = Project::create([
                'company_id' => $company->id,
                'client_id' => $client->id,
                'project_code' => 'PRJ-00' . $i,
                'slug' => 'project-' . $i . '-' . Str::lower(Str::random(4)),
                'name' => $i === 1 ? 'home construction' : 'Survey Site ' . $i,
                'status' => 'active',
                'start_date' => '2026-06-07',
                'expected_end_date' => '2026-12-07',
                'progress_percent' => $i === 1 ? 100 : 25,
            ]);

            ProjectTeamMember::create([
                'project_id' => $project->id,
                'member_id' => $member->id,
                'role_id' => $surveyorRole->id,
                'is_primary' => $i === 1,
                'assignment_scope' => 'Field Survey',
                'status' => 'active',
            ]);

            $projects[] = $project;
        }

        // 1. Completed task from earlier deadline (like home construction: 100% / survey_approved)
        $completedTask = Task::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Completed Boundary Survey',
            'project_id' => $projects[0]->id,
            'status' => 'survey_approved',
            'progress_percent' => 100,
            'priority' => 'high',
            'start_date' => '2026-06-07',
            'end_date' => '2026-12-07',
            'created_by' => $member->id,
        ]);
        TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $completedTask->id,
            'assigned_to' => $member->id,
            'project_id' => $projects[0]->id,
            'status' => 'active',
            'assigned_by' => $admin->id,
            'assigned_by_type' => 'super_admin',
        ]);

        // 2. Pending task (status = pending, earlier deadline)
        $pendingTask = Task::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Contour Marking Pending',
            'project_id' => $projects[1]->id,
            'status' => 'pending',
            'priority' => 'medium',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-14',
            'created_by' => $member->id,
        ]);
        TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $pendingTask->id,
            'assigned_to' => $member->id,
            'project_id' => $projects[1]->id,
            'status' => 'active',
            'assigned_by' => $admin->id,
            'assigned_by_type' => 'super_admin',
        ]);

        // 3. Active task scheduled for today IST (2026-12-16)
        $todayIst = Carbon::now('Asia/Kolkata')->startOfDay();
        $inProgressTask = Task::create([
            'uuid' => (string) Str::uuid(),
            'title' => 'Today Elevation Survey',
            'project_id' => $projects[2]->id,
            'status' => 'in_progress',
            'progress_percent' => 40,
            'priority' => 'high',
            'start_date' => $todayIst->copy(),
            'end_date' => $todayIst->copy(),
            'created_by' => $member->id,
        ]);
        TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $inProgressTask->id,
            'assigned_to' => $member->id,
            'project_id' => $projects[2]->id,
            'status' => 'active',
            'assigned_by' => $admin->id,
            'assigned_by_type' => 'super_admin',
        ]);

        // 4. Today's SurveyVisit recorded at 01:15 AM IST (19:45 UTC previous day)
        $plan = SurveyPlan::create([
            'project_id' => $projects[2]->id,
            'survey_code' => 'SP-IST-01',
            'title' => 'IST Morning Visit Plan',
            'status' => SurveyPlan::STATUS_IN_PROGRESS,
        ]);
        SurveyPlanMember::create([
            'survey_plan_id' => $plan->id,
            'member_id' => $member->id,
            'role_in_survey' => 'Surveyor',
            'status' => 'active',
        ]);
        SurveyVisit::create([
            'project_id' => $projects[2]->id,
            'survey_plan_id' => $plan->id,
            'task_id' => $inProgressTask->id,
            'checked_in_by_member_id' => $member->id,
            'check_in_at' => Carbon::now('Asia/Kolkata'),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        $response = $this->actingAs($member, 'sanctum')->getJson('/api/member/dashboard');
        $response->assertOk();

        $data = $response->json();

        // Assigned projects = 4
        $this->assertSame(4, $data['todays_summary']['projects_count']);
        $this->assertSame(4, $data['todays_summary']['assigned_projects']);
        $this->assertSame(4, $data['summary']['projects_count']);

        // Today's Visits = 1 (crossing UTC midnight boundary cleanly in IST)
        $this->assertCount(1, $data['today_survey_visits']);
        $this->assertSame(1, $data['todays_summary']['today_visits']);
        $this->assertSame(1, $data['todays_summary']['todays_visits']);
        $this->assertSame(1, $data['summary']['today_visits_count']);

        // Completed Tasks = 1 (even though deadline was 2026-12-07 & status = survey_approved)
        $this->assertSame(1, $data['todays_summary']['completed_tasks']);
        $this->assertSame(1, $data['task_summary']['completed']);
        $this->assertSame(1, $data['summary']['completed_tasks']);

        // Pending & In-progress counts
        $this->assertSame(1, $data['todays_summary']['pending_tasks']);
        $this->assertSame(2, $data['todays_summary']['all_pending_tasks']);
        $this->assertSame(1, $data['task_summary']['pending']);
        $this->assertSame(1, $data['task_summary']['in_progress']);
        $this->assertSame(2, $data['task_summary']['open']);
        $this->assertSame(2, $data['summary']['pending_tasks']);
        $this->assertSame(3, $data['task_summary']['total']);
    }
}
