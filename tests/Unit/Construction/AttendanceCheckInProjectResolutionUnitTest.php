<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class AttendanceCheckInProjectResolutionUnitTest extends TestCase
{
    public function test_construction_execution_service_exposes_shared_check_in_resolution_helpers(): void
    {
        $path = app_path('Services/Construction/ConstructionExecutionService.php');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringContainsString('public function resolveCheckInProjectForMember(', $code);
        $this->assertStringContainsString('public function resolveValidExecutionTaskId(', $code);
    }

    public function test_mobile_attendance_controllers_use_shared_project_resolution_and_filter_accessible_projects(): void
    {
        $dashboardPath = app_path('Http/Controllers/Api/MemberDashboardController.php');
        $constructionPath = app_path('Http/Controllers/Api/Mobile/ConstructionController.php');

        $dashboardCode = file_get_contents($dashboardPath);
        $constructionCode = file_get_contents($constructionPath);

        $this->assertStringContainsString('resolveCheckInProjectForMember(', $dashboardCode);
        $this->assertStringContainsString('resolveValidExecutionTaskId(', $dashboardCode);
        $this->assertStringContainsString('resolveCheckInProjectForMember(', $constructionCode);
        $this->assertStringContainsString('resolveValidExecutionTaskId(', $constructionCode);
        $this->assertStringContainsString("Project::whereIn('id',", $dashboardCode);
    }
}
