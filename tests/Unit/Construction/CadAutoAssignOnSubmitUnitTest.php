<?php

namespace Tests\Unit\Construction;

use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\Construction\CadApprovalAssignmentService;
use Tests\TestCase;

class CadAutoAssignOnSubmitUnitTest extends TestCase
{
    public function test_select_project_admin_approver_returns_null_when_no_admin_is_added_to_project(): void
    {
        $approvers = [
            [
                'key' => 'superadmin:1',
                'type' => SuperAdmin::class,
                'id' => 1,
                'name' => 'Company Super Admin',
                'email' => 'sa@example.com',
                'role_label' => 'Super Admin',
                'guard' => 'superadmin',
            ],
            [
                'key' => 'member:10',
                'type' => Member::class,
                'id' => 10,
                'name' => 'Global Company Admin',
                'email' => 'admin@example.com',
                'role_label' => 'Admin',
                'guard' => 'admin',
            ],
        ];

        // Draftsman (member:25) is on the project team as draft_person, but NO admin is on the project.
        $projectTeamSignals = [
            [
                'member_id' => 25,
                'role_slug' => 'draft_person',
                'is_primary' => true,
                'assignment_id' => 1,
            ],
        ];

        $selected = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: $approvers,
            projectTeamSignals: $projectTeamSignals,
            projectRoleSignals: [],
            actorType: Member::class,
            actorId: 25
        );

        $this->assertNull(
            $selected,
            'No admin was added to the project, so auto-assign must leave approval unassigned'
        );
    }

    public function test_select_project_admin_approver_includes_company_admin_added_to_project_team_and_project_scoped_admin(): void
    {
        $approvers = [
            [
                'key' => 'member:11',
                'type' => Member::class,
                'id' => 11,
                'name' => 'Company Admin On Team',
                'email' => 'team-admin@example.com',
                'role_label' => 'Admin',
                'guard' => 'admin',
            ],
            [
                'key' => 'member:12',
                'type' => Member::class,
                'id' => 12,
                'name' => 'Unassigned Global Admin',
                'email' => 'other@example.com',
                'role_label' => 'Admin',
                'guard' => 'admin',
            ],
        ];

        // Added to project team without explicit project_admin role, yet holds company Admin role.
        $selectedViaTeam = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: $approvers,
            projectTeamSignals: [
                ['member_id' => 11, 'role_slug' => 'surveyor', 'is_primary' => false, 'assignment_id' => 5],
            ],
            projectRoleSignals: [],
            actorType: Member::class,
            actorId: 25
        );
        $this->assertSame('member:11', $selectedViaTeam['key'] ?? null);

        // Added via project-scoped MemberRoleAssignment for project_admin.
        $selectedViaRole = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: $approvers,
            projectTeamSignals: [],
            projectRoleSignals: [
                ['member_id' => 11, 'role_slug' => 'project_admin', 'assignment_id' => 8],
            ],
            actorType: Member::class,
            actorId: 25
        );
        $this->assertSame('member:11', $selectedViaRole['key'] ?? null);
    }

    public function test_select_project_admin_approver_prioritizes_primary_then_role_then_non_submitter_then_earliest_added(): void
    {
        $makeApprover = static fn (int $id, string $name): array => [
            'key' => "member:{$id}",
            'type' => Member::class,
            'id' => $id,
            'name' => $name,
            'email' => "m{$id}@example.com",
            'role_label' => 'Project Admin',
            'guard' => 'admin',
        ];

        // 1. Primary beats non-primary even if added later and listed alphabetically later.
        $selectedPrimary = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: [$makeApprover(10, 'Aaron Admin'), $makeApprover(20, 'Zed Primary')],
            projectTeamSignals: [
                ['member_id' => 10, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 1],
                ['member_id' => 20, 'role_slug' => 'project_admin', 'is_primary' => true, 'assignment_id' => 2],
            ],
            projectRoleSignals: []
        );
        $this->assertSame('member:20', $selectedPrimary['key'] ?? null);

        // 2. Explicit project_admin role on project beats company Admin added under a non-admin role.
        $selectedRole = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: [$makeApprover(10, 'Company Admin As Surveyor'), $makeApprover(20, 'Scoped Project Admin')],
            projectTeamSignals: [
                ['member_id' => 10, 'role_slug' => 'surveyor', 'is_primary' => false, 'assignment_id' => 1],
                ['member_id' => 20, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 2],
            ],
            projectRoleSignals: []
        );
        $this->assertSame('member:20', $selectedRole['key'] ?? null);

        // 3. Non-submitter beats submitter when tie-breaking at the same tier.
        $selectedNonSubmitter = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: [$makeApprover(10, 'Submitter Admin'), $makeApprover(20, 'Reviewer Admin')],
            projectTeamSignals: [
                ['member_id' => 10, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 1],
                ['member_id' => 20, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 2],
            ],
            projectRoleSignals: [],
            actorType: Member::class,
            actorId: 10
        );
        $this->assertSame('member:20', $selectedNonSubmitter['key'] ?? null);

        // 4. Earliest added wins when equal priority (even if second admin sorts earlier alphabetically).
        $selectedEarliest = CadApprovalAssignmentService::selectProjectAdminApprover(
            approvers: [$makeApprover(30, 'Aaron Second Added'), $makeApprover(40, 'Zed First Added')],
            projectTeamSignals: [
                ['member_id' => 30, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 12],
                ['member_id' => 40, 'role_slug' => 'project_admin', 'is_primary' => false, 'assignment_id' => 4],
            ],
            projectRoleSignals: [],
            actorType: Member::class,
            actorId: 99
        );
        $this->assertSame('member:40', $selectedEarliest['key'] ?? null);
    }

    public function test_assign_approval_admin_button_uses_assign_admin_when_unassigned_and_re_assign_when_assigned(): void
    {
        $path = base_path('resources/js/Pages/Construction/Components/AssignApprovalAdminButton.jsx');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringNotContainsString('Assign to Admin', $code);
        $this->assertStringContainsString('Re-assign (${assignedName})', $code);
        $this->assertStringContainsString('"Assign Admin"', $code);
        $this->assertStringContainsString('Assign', $code);
    }

    public function test_superadmin_project_show_displays_approval_assigned_admin_badge_on_task_card(): void
    {
        $path = resource_path('js/Pages/SuperAdmin/Construction/Projects/Show.jsx');
        $this->assertFileExists($path);

        $code = file_get_contents($path);
        $this->assertStringContainsString('Approval Assigned to:', $code);
    }

    public function test_cad_approval_assignment_service_exposes_auto_assign_and_fixes_document_path(): void
    {
        $path = app_path('Services/Construction/CadApprovalAssignmentService.php');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringContainsString('public function resolveDefaultApprovalAdmin(', $code);
        $this->assertStringContainsString('public static function selectProjectAdminApprover(', $code);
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
