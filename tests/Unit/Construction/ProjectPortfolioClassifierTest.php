<?php

namespace Tests\Unit\Construction;

use App\Support\Construction\ProjectPortfolioClassifier;
use PHPUnit\Framework\TestCase;

class ProjectPortfolioClassifierTest extends TestCase
{
    /**
     * @dataProvider stageProvider
     */
    public function test_classify_stage(?string $stage, ?string $status, string $expected): void
    {
        $this->assertSame($expected, ProjectPortfolioClassifier::classify($stage, $status));
    }

    public static function stageProvider(): array
    {
        return [
            'budget pending' => ['budget_pending', 'draft', 'pending'],
            'draft' => ['draft', null, 'pending'],
            'on hold' => ['on_hold', null, 'pending'],
            'budget approved' => ['budget_approved', 'active', 'running'],
            'team assigned' => ['team_assigned', 'active', 'running'],
            'survey in progress' => ['survey_in_progress', 'active', 'running'],
            'survey submitted' => ['survey_submitted', 'active', 'running'],
            'drafting' => ['drafting_in_progress', 'active', 'running'],
            'draft ready' => ['draft_ready_for_review', 'active', 'running'],
            'drawing approval pending' => ['drawing_approval_pending', 'active', 'running'],
            'accounts pending' => ['accounts_pending', 'active', 'running'],
            'supervisor review' => ['awaiting_supervisor_review', 'active', 'running'],
            'ready for construction' => ['ready_for_construction', 'active', 'running'],
            'client handover' => ['client_handover', 'active', 'running'],
            'handover completed' => ['client_handover_completed', 'active', 'completed'],
            'project closed' => ['project_closed', 'closed', 'completed'],
            'completed' => ['completed', 'completed', 'completed'],
            'closed' => ['closed', null, 'completed'],
            'cancelled stage' => ['cancelled', null, 'cancelled'],
            'cancelled status' => ['survey', 'cancelled', 'cancelled'],
            'unknown custom stage' => ['custom_review_step', 'active', 'running'],
            'null stage active' => [null, 'active', 'running'],
            'null stage completed' => [null, 'completed', 'completed'],
            'null stage draft' => [null, 'draft', 'pending'],
            'null everything' => [null, null, 'pending'],
            'mixed case' => ['  Survey_Submitted ', 'ACTIVE', 'running'],
        ];
    }

    public function test_summary_totals_always_add_up(): void
    {
        $projects = [
            ['current_stage' => 'budget_pending', 'status' => 'draft'],
            ['current_stage' => 'survey_in_progress', 'status' => 'active'],
            ['current_stage' => 'drafting_in_progress', 'status' => 'active'],
            ['current_stage' => 'team_assigned', 'status' => 'active'],
            ['current_stage' => 'client_handover_completed', 'status' => 'active'],
        ];

        $summary = ProjectPortfolioClassifier::summarize($projects);

        $this->assertSame(5, $summary['total']);
        $this->assertSame(3, $summary['running']);
        $this->assertSame(1, $summary['completed']);
        $this->assertSame(1, $summary['pending']);
        $this->assertSame(0, $summary['cancelled']);
        $this->assertSame(
            $summary['total'],
            $summary['running'] + $summary['completed'] + $summary['pending'] + $summary['cancelled']
        );
    }

    public function test_summary_accepts_objects_and_stage_distribution(): void
    {
        $projects = [
            (object) ['current_stage' => 'accounts_pending', 'status' => 'active'],
            (object) ['current_stage' => 'accounts_pending', 'status' => 'active'],
            (object) ['current_stage' => 'cancelled', 'status' => 'cancelled'],
        ];

        $summary = ProjectPortfolioClassifier::summarize($projects);
        $this->assertSame(3, $summary['total']);
        $this->assertSame(2, $summary['running']);
        $this->assertSame(1, $summary['cancelled']);

        $this->assertSame(
            ['accounts_pending' => 2, 'cancelled' => 1],
            ProjectPortfolioClassifier::stageDistribution($projects)
        );
    }
}
