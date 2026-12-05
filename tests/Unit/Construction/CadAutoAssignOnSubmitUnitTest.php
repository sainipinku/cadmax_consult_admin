<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class CadAutoAssignOnSubmitUnitTest extends TestCase
{
    public function test_assign_approval_admin_button_uses_re_assign_label(): void
    {
        $path = base_path('resources/js/Pages/Construction/Components/AssignApprovalAdminButton.jsx');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringNotContainsString('Assign to Admin', $code);
        $this->assertStringContainsString('Re-assign', $code);
        $this->assertStringContainsString('Assign', $code);
    }

    public function test_cad_approval_assignment_service_exposes_auto_assign_and_fixes_document_path(): void
    {
        $path = app_path('Services/Construction/CadApprovalAssignmentService.php');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringContainsString('public function resolveDefaultApprovalAdmin(', $code);
        $this->assertStringContainsString('public function autoAssignPendingApproval(', $code);
        $this->assertStringContainsString('pdfDocument?->path', $code);
        $this->assertStringContainsString('dwgDocument?->path', $code);
        $this->assertStringNotContainsString('->file_path', $code);
    }

    public function test_all_draft_submission_controllers_auto_assign_pending_cad_approval(): void
    {
        $controllers = [
            app_path('Http/Controllers/SuperAdmin/Construction/ProjectTaskController.php'),
            app_path('Http/Controllers/SuperAdmin/Construction/DraftingController.php'),
            app_path('Http/Controllers/Admin/Construction/DraftingController.php'),
            app_path('Http/Controllers/Api/Mobile/ConstructionController.php'),
        ];

        foreach ($controllers as $file) {
            $this->assertFileExists($file);
            $code = file_get_contents($file);
            $this->assertStringContainsString(
                'autoAssignPendingApproval(',
                $code,
                "{$file} must invoke CadApprovalAssignmentService::autoAssignPendingApproval()"
            );
        }
    }
}
