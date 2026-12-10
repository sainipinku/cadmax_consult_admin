<?php

namespace Tests\Unit\Construction;

use App\Models\Project;
use App\Services\Construction\MemberDashboardOverviewService;
use Tests\TestCase;

class MemberDashboardDefaultOverviewUnitTest extends TestCase
{
    public function test_overview_service_classifies_project_lifecycle_buckets_accurately(): void
    {
        $this->assertTrue(class_exists(MemberDashboardOverviewService::class));

        $service = app(MemberDashboardOverviewService::class);

        $this->assertSame('running', $service->classifyProjectBucket(new Project(['status' => 'active', 'current_stage' => 'drafting_in_progress'])));
        $this->assertSame('running', $service->classifyProjectBucket(new Project(['status' => 'active', 'current_stage' => 'construction_in_progress'])));
        $this->assertSame('running', $service->classifyProjectBucket(new Project(['status' => 'active', 'current_stage' => 'ready_for_construction'])));
        $this->assertSame('completed', $service->classifyProjectBucket(new Project(['status' => 'completed', 'current_stage' => 'completed'])));
        $this->assertSame('completed', $service->classifyProjectBucket(new Project(['status' => 'active', 'current_stage' => 'closed'])));
        $this->assertSame('pending', $service->classifyProjectBucket(new Project(['status' => 'draft', 'current_stage' => 'budget_pending'])));
        $this->assertSame('pending', $service->classifyProjectBucket(new Project(['status' => 'draft', 'current_stage' => 'draft'])));
    }

    public function test_overview_service_classifies_task_buckets_and_handles_enums_and_progress(): void
    {
        $service = app(MemberDashboardOverviewService::class);

        $this->assertSame('completed', $service->classifyTaskBucket((object) ['status' => 'completed', 'progress_percent' => 100]));
        $this->assertSame('completed', $service->classifyTaskBucket((object) ['status' => 'approved', 'is_completed' => false]));
        $this->assertSame('completed', $service->classifyTaskBucket((object) ['status' => 'in_progress', 'client_review_status' => 'approved']));
        $this->assertSame('completed', $service->classifyTaskBucket((object) ['status' => 'in_progress', 'progress_percent' => 100]));

        $this->assertSame('running', $service->classifyTaskBucket((object) ['status' => 'in_progress', 'progress_percent' => 40]));
        $this->assertSame('running', $service->classifyTaskBucket((object) ['status' => 'submitted', 'progress_percent' => 0]));

        $this->assertSame('pending', $service->classifyTaskBucket((object) ['status' => 'planned', 'progress_percent' => 0]));
        $this->assertSame('pending', $service->classifyTaskBucket((object) ['status' => 'pending', 'progress_percent' => 0]));
        $this->assertSame('pending', $service->classifyTaskBucket((object) ['status' => 'rejected', 'progress_percent' => 0]));
        $this->assertSame('cancelled', $service->classifyTaskBucket((object) ['status' => 'cancelled']));
    }

    public function test_overview_service_computes_deduplicated_attendance_average_and_working_hours(): void
    {
        $service = app(MemberDashboardOverviewService::class);

        $baseDay1 = strtotime('2026-12-01 09:00:00');
        $baseDay2 = strtotime('2026-12-02 10:00:00');
        $nowTs = strtotime('2026-12-03 12:30:00');
        $baseDay3 = strtotime('2026-12-03 09:30:00');

        $logs = [
            // Day 1: 8h 0m (AttendanceRecord + duplicate SurveyVisit at exact same timestamp should deduplicate)
            [
                'attendance_date' => '2026-12-01',
                'check_in_at' => date('Y-m-d H:i:s', $baseDay1),
                'check_out_at' => date('Y-m-d H:i:s', $baseDay1 + 8 * 3600),
                'attendance_type' => 'present',
                'status' => 'approved',
            ],
            [
                'attendance_date' => '2026-12-01',
                'check_in_at' => date('Y-m-d H:i:s', $baseDay1),
                'check_out_at' => null,
                'attendance_type' => 'present',
                'status' => 'submitted',
            ],
            // Day 2: 6h 0m
            [
                'attendance_date' => '2026-12-02',
                'check_in_at' => date('Y-m-d H:i:s', $baseDay2),
                'check_out_at' => date('Y-m-d H:i:s', $baseDay2 + 6 * 3600),
                'attendance_type' => 'present',
                'status' => 'approved',
            ],
            // Day 3: checked in 3h ago, still active
            [
                'attendance_date' => '2026-12-03',
                'check_in_at' => date('Y-m-d H:i:s', $baseDay3),
                'check_out_at' => null,
                'attendance_type' => 'present',
                'status' => 'pending',
            ],
        ];

        $metrics = $service->computeAttendanceMetrics($logs, $nowTs, '2026-12-03');

        $this->assertSame(3, $metrics['total_logs']);
        $this->assertSame(3, $metrics['present_days']);
        $this->assertSame(100, $metrics['attendance_avg_percent']);
        // 8h + 6h + 3h = 17h 0m; avg = 17*60/3 = 340m = 5h 40m
        $this->assertSame('17h 0m', $metrics['total_working_hours']);
        $this->assertSame('5h 40m', $metrics['avg_working_hours']);
        $this->assertSame('Checked In (Active)', $metrics['today_status']);
    }

    public function test_member_controller_and_dashboard_ui_wire_default_all_projects_overview_without_console_log(): void
    {
        $ctrl = file_get_contents(app_path('Http/Controllers/Member/ConstructionController.php'));
        $dash = file_get_contents(resource_path('js/Pages/Member/Construction/Dashboard.jsx'));
        $switcher = file_get_contents(resource_path('js/Pages/Member/Construction/Components/ProjectSwitcher.jsx'));

        $this->assertStringContainsString('MemberDashboardOverviewService', $ctrl);
        $this->assertStringContainsString("'overview' =>", $ctrl);

        $this->assertStringContainsString('All Projects (Overview)', $switcher);
        $this->assertStringNotContainsString('Select a project to continue', $dash);
        $this->assertStringNotContainsString('No project selected.', $dash);
        $this->assertStringNotContainsString('console.log(', $dash);

        // Required overview KPI sections rendered by default
        foreach ([
            'Total Projects',
            'Running Projects',
            'Completed Projects',
            'Pending Projects',
            'Total Tasks',
            'Pending Tasks',
            'Completed Tasks',
            'Attendance Avg',
            'Total Working Hours',
            'Avg Hours / Day',
        ] as $label) {
            $this->assertStringContainsString($label, $dash, "Member Dashboard must display '{$label}' metric");
        }
    }
}
