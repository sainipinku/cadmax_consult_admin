<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class AssignedTeamMaxTwoPopupUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_shared_assigned_team_card_caps_inline_to_two_and_uses_gsap_with_modal_popup(): void
    {
        $path = $this->root . '/resources/js/Pages/Construction/Components/AssignedTeamCard.jsx';
        $this->assertFileExists($path, 'Shared AssignedTeamCard.jsx component must exist.');

        $code = file_get_contents($path);

        $this->assertStringContainsString('export function computeMemberAttendanceStats', $code);
        $this->assertStringContainsString('export function MemberAttendanceBar', $code);
        $this->assertStringContainsString('import Modal from "@/Components/Modal";', $code);
        $this->assertStringContainsString('import gsap from "gsap";', $code);
        $this->assertStringContainsString('prefersReducedMotion', $code);
        $this->assertStringContainsString('ctx.revert()', $code);

        // Caps inline roster to 2 items and shows View More popup when > 2
        $this->assertStringContainsString('.slice(0, 2)', $code);
        $this->assertStringContainsString('memberList.length > 2', $code);
        $this->assertStringContainsString('View More', $code);
        $this->assertStringContainsString('More Details', $code);
        $this->assertStringContainsString('<Modal', $code);
        $this->assertStringContainsString('memberList.map(', $code);
        $this->assertStringContainsString('team-roster-loader', $code);
    }

    public function test_superadmin_and_admin_project_show_wire_assigned_team_card_and_team_assignment_ux(): void
    {
        $superCode = file_get_contents($this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx');
        $adminCode = file_get_contents($this->root . '/resources/js/Pages/Admin/Construction/Projects/Show.jsx');

        foreach (['SuperAdmin' => $superCode, 'Admin' => $adminCode] as $label => $code) {
            $this->assertStringContainsString(
                'import AssignedTeamCard',
                $code,
                "{$label} Show.jsx must import AssignedTeamCard."
            );
            $this->assertStringContainsString(
                '<AssignedTeamCard',
                $code,
                "{$label} Show.jsx must render AssignedTeamCard."
            );
            $this->assertStringContainsString(
                'computeMemberAttendanceStats',
                $code,
                "{$label} Show.jsx must reuse shared computeMemberAttendanceStats."
            );
            $this->assertStringContainsString(
                'MemberAttendanceBar',
                $code,
                "{$label} Show.jsx must reuse shared MemberAttendanceBar."
            );
            $this->assertStringNotContainsString(
                'project.team_members.map(',
                $code,
                "{$label} Show.jsx must delegate team iteration to AssignedTeamCard rather than mapping inline."
            );
        }

        // SuperAdmin Team Assignment card utilizes empty space with coverage summary & shared GSAP loader
        $this->assertStringContainsString('grid gap-6 xl:grid-cols-2 items-start', $superCode);
        $this->assertStringContainsString('Role Coverage', $superCode);
        $this->assertStringContainsString('GsapLoadingBanner', $superCode);
        $this->assertStringContainsString('team-assign-loader', $superCode);
        $this->assertStringContainsString('Assigning team member', $superCode);
        $this->assertStringContainsString('title="Current Team"', $adminCode);
    }

    public function test_task_submission_details_modal_and_field_notes_optimize_layout_and_gsap(): void
    {
        $showCode = file_get_contents($this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx');
        $fieldNotesCode = file_get_contents($this->root . '/resources/js/Pages/Construction/Components/FieldNotesDisplay.jsx');

        // Task Submission Details day switcher, GSAP review loader & single/all report view
        $this->assertStringContainsString('activeVisitTab', $showCode, 'Task Submission modal must provide Day switcher state.');
        $this->assertStringContainsString('View All Days', $showCode, 'Task Submission modal must offer a View All Days toggle when multiple visits exist.');
        $this->assertStringContainsString('submission-visit-card', $showCode, 'Visit cards inside modal must carry GSAP transition hook.');
        $this->assertStringContainsString('submission-review-loader', $showCode, 'Task Submission modal must display GSAP loading feedback while isSubmittingReview is active.');
        $this->assertStringContainsString('lg:grid-cols-2', $showCode, 'Evidence attachments and proof photos must sit cleanly in responsive grid.');

        // FieldNotesDisplay adjusts 1-file grid so it spans full width without empty right column
        $this->assertStringContainsString('totalFilesCount > 1 ? "grid gap-2 sm:grid-cols-2" : "grid gap-2"', $fieldNotesCode);
    }
}
