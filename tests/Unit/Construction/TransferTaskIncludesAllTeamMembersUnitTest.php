<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class TransferTaskIncludesAllTeamMembersUnitTest extends TestCase
{
    public function test_transfer_task_dropdown_includes_all_active_project_team_members_without_excluding_draft_persons(): void
    {
        $path = resource_path('js/Pages/SuperAdmin/Construction/Projects/Show.jsx');
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringNotContainsString(
            'projectTeamMembers.filter((member) => !member.is_draft_person)',
            $code,
            'Assign / Transfer Task dropdown must include Draft Persons and all other active project team members'
        );
        $this->assertStringNotContainsString(
            'No non-Draftsman team members are available for this transfer.',
            $code
        );
        $this->assertStringContainsString('assignableTeamMembers.map((tm) =>', $code);
    }
}
