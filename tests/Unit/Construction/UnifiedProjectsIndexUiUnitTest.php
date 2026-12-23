<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class UnifiedProjectsIndexUiUnitTest extends TestCase
{
    public function test_admin_and_member_projects_index_pages_share_unified_projects_ui(): void
    {
        $adminIndex = file_get_contents(resource_path('js/Pages/Admin/Construction/Projects/Index.jsx'));
        $memberIndex = file_get_contents(resource_path('js/Pages/Member/Construction/Projects/Index.jsx'));

        $this->assertIsString($adminIndex);
        $this->assertIsString($memberIndex);

        $this->assertStringContainsString('@/Pages/SuperAdmin/Construction/Projects/Index', $adminIndex);
        $this->assertStringContainsString('variant="admin"', $adminIndex);

        $this->assertStringContainsString('@/Pages/SuperAdmin/Construction/Projects/Index', $memberIndex);
        $this->assertStringContainsString('variant="member"', $memberIndex);
    }

    public function test_unified_projects_index_adapts_routes_and_actions_by_role_variant_and_permissions(): void
    {
        $code = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Projects/Index.jsx'));
        $this->assertIsString($code);

        $this->assertStringContainsString('variant = "super"', $code);
        $this->assertStringContainsString('admin.construction.projects.show', $code);
        $this->assertStringContainsString('member.construction.projects.show', $code);
        $this->assertStringContainsString('super.construction.projects.show', $code);
        $this->assertStringContainsString('variant !== "member" && (isProjectAdmin || hasPerm("project.create"))', $code);
        $this->assertStringContainsString('if (variant !== "super") return false;', $code);
    }

    public function test_all_three_project_index_controllers_use_shared_workflow_summary_service(): void
    {
        $servicePath = app_path('Services/Construction/ProjectIndexSummaryService.php');
        $this->assertFileExists($servicePath);

        foreach ([
            app_path('Http/Controllers/SuperAdmin/Construction/ProjectController.php'),
            app_path('Http/Controllers/Admin/Construction/ProjectController.php'),
            app_path('Http/Controllers/Member/ConstructionController.php'),
        ] as $controllerPath) {
            $controllerCode = file_get_contents($controllerPath);
            $this->assertIsString($controllerCode);
            $this->assertStringContainsString('ProjectIndexSummaryService', $controllerCode);
        }
    }
}
