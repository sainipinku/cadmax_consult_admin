<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class AssignedTeamMultiColumnAndActionsUiUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_assigned_team_card_supports_configurable_multi_col_grid_inline_cap_header_summary_and_compact_attendance(): void
    {
        $path = $this->root . '/resources/js/Pages/Construction/Components/AssignedTeamCard.jsx';
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        // Configurable multi-column props and header summary slot
        $this->assertStringContainsString('maxInline = 2', $code);
        $this->assertStringContainsString('gridClassName = "space-y-3"', $code);
        $this->assertStringContainsString('modalGridClassName = "space-y-3"', $code);
        $this->assertStringContainsString('headerSummary = null', $code);

        // Preserves 2-item branch while supporting custom maxInline dynamically
        $this->assertStringContainsString('memberList.slice(0, resolvedMaxInline)', $code);
        $this->assertStringContainsString('Showing {visibleMembers.length} of {memberList.length} members', $code);

        // Shared avatar/initials helper + compact 3-tile attendance mode
        $this->assertStringContainsString('export function TeamMemberAvatar', $code);
        $this->assertStringContainsString('export function MemberAttendanceBar({ stats, compact = false })', $code);
        $this->assertStringContainsString('grid-cols-3 divide-x', $code);
    }

    public function test_superadmin_project_show_uses_three_col_full_width_grid_six_inline_cap_and_clean_rbac_permissions(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx';
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        // Hardcoded !isDraftPersonUser override removed from team permissions (RBAC-driven)
        $this->assertStringNotContainsString(
            'const canAddTeamMember = !isDraftPersonUser',
            $code,
            'Team creation permission must follow Role Management RBAC without hardcoded isDraftPersonUser override.'
        );
        $this->assertStringNotContainsString(
            'const canEditTeamMember = !isDraftPersonUser',
            $code,
            'Team edit permission must follow Role Management RBAC without hardcoded isDraftPersonUser override.'
        );
        $this->assertStringNotContainsString(
            'const canDeleteTeamMember = !isDraftPersonUser',
            $code,
            'Team delete permission must follow Role Management RBAC without hardcoded isDraftPersonUser override.'
        );

        $this->assertStringContainsString('const canAddTeamMember = hasPerm(["project_team.create", "project_team.manage"]);', $code);
        $this->assertStringContainsString('const canViewTeamDetails = hasPerm(["project_team.view", "project_team.manage"]);', $code);
        $this->assertStringContainsString('const canEditTeamMember = hasPerm(["project_team.edit", "project_team.manage"]);', $code);
        $this->assertStringContainsString('const canDeleteTeamMember = hasPerm(["project_team.delete", "project_team.manage"]);', $code);

        // Full-width Assigned Team uses 3 cards per row on desktop, 2 on tablet, max 6 inline, plus Role Coverage headerSummary
        $this->assertStringContainsString('maxInline={6}', $code);
        $this->assertStringContainsString('gridClassName="grid gap-4 md:grid-cols-2 xl:grid-cols-3 items-stretch"', $code);
        $this->assertStringContainsString('modalGridClassName="grid gap-4 md:grid-cols-2 items-stretch"', $code);
        $this->assertStringContainsString('headerSummary={renderRoleCoverageSummary(true)}', $code);

        // DRY helper extracted for Role Coverage summary reused in both Team Assignment form and full-width header
        $this->assertStringContainsString('const renderRoleCoverageSummary =', $code);

        // TeamMemberRow renders structured equal-height SaaS cards with Avatar, compact Attendance, and bordered Action Footer Bar
        $this->assertStringContainsString('TeamMemberAvatar', $code);
        $this->assertStringContainsString('canViewTeamDetails', $code);
        $this->assertStringContainsString('flex h-full flex-col justify-between rounded-2xl', $code);
        $this->assertStringContainsString('team-member-action-footer', $code);
        $this->assertStringContainsString('MemberAttendanceBar stats={attendanceStats} compact={compactLayout}', $code);
        $this->assertStringContainsString('tel:', $code);
        $this->assertStringContainsString('mailto:', $code);
    }

    public function test_admin_project_show_keeps_current_team_beside_project_summary_with_shared_avatar_polish(): void
    {
        $path = $this->root . '/resources/js/Pages/Admin/Construction/Projects/Show.jsx';
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringContainsString('xl:grid-cols-[1.5fr,1fr] items-start', $code);
        $this->assertStringContainsString('TeamMemberAvatar', $code);
        $this->assertStringContainsString('title="Current Team"', $code);
        $this->assertStringContainsString('<AssignedTeamCard', $code);
    }
}
