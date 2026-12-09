<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class SurveySubmissionQueuePopupUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_shared_survey_submission_queue_card_exists_and_caps_inline_view_to_single_item(): void
    {
        $componentPath = $this->root . '/resources/js/Pages/Construction/Components/SurveySubmissionQueueCard.jsx';
        $this->assertFileExists($componentPath, 'Shared SurveySubmissionQueueCard.jsx component must exist.');

        $code = file_get_contents($componentPath);

        $this->assertStringContainsString('import Modal from "@/Components/Modal";', $code);
        $this->assertStringContainsString('import SectionCard from "@/Pages/Construction/Components/SectionCard";', $code);
        $this->assertStringContainsString('import StatusBadge from "@/Pages/Construction/Components/StatusBadge";', $code);
        $this->assertStringContainsString('import EmptyState from "@/Pages/Construction/Components/EmptyState";', $code);
        $this->assertStringContainsString('import FieldNotesDisplay from "@/Pages/Construction/Components/FieldNotesDisplay";', $code);

        // Single inline cap and no giant inline scroll box
        $this->assertStringContainsString('.slice(0, 1)', $code, 'Inline queue must render only the latest single submission.');
        $this->assertStringNotContainsString('max-h-[820px]', $code, 'Inline queue must not render a tall 820px scroll container.');

        // Shared card subcomponent avoids duplicating inline and popup submission markup
        $this->assertStringContainsString('function SurveySubmissionItem', $code, 'A single SurveySubmissionItem helper must be reused inline and in the modal.');
        $this->assertSame(
            2,
            substr_count($code, '<SurveySubmissionItem'),
            'SurveySubmissionItem must be used exactly twice: once inline (single item) and once inside the modal list.'
        );
    }

    public function test_shared_survey_submission_queue_card_shows_view_more_trigger_only_when_multiple_exist_and_opens_modal(): void
    {
        $componentPath = $this->root . '/resources/js/Pages/Construction/Components/SurveySubmissionQueueCard.jsx';
        $this->assertFileExists($componentPath);

        $code = file_get_contents($componentPath);

        $this->assertStringContainsString('submissionList.length > 1', $code, 'View More trigger must only show when multiple submissions exist.');
        $this->assertStringContainsString('View More', $code);
        $this->assertStringContainsString('<Modal', $code);
        $this->assertStringContainsString('submissionList.map(', $code, 'Modal popup must render all submissions.');
        $this->assertStringContainsString('All Survey Submissions', $code);
    }

    public function test_superadmin_and_admin_project_show_pages_use_items_start_and_shared_queue_component(): void
    {
        $superPath = $this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx';
        $adminPath = $this->root . '/resources/js/Pages/Admin/Construction/Projects/Show.jsx';

        $superCode = file_get_contents($superPath);
        $adminCode = file_get_contents($adminPath);

        foreach (['SuperAdmin' => $superCode, 'Admin' => $adminCode] as $label => $code) {
            $this->assertStringContainsString(
                'import SurveySubmissionQueueCard from "@/Pages/Construction/Components/SurveySubmissionQueueCard";',
                $code,
                "{$label} Show.jsx must import SurveySubmissionQueueCard."
            );
            $this->assertStringContainsString(
                '<SurveySubmissionQueueCard',
                $code,
                "{$label} Show.jsx must render SurveySubmissionQueueCard."
            );
            $this->assertStringContainsString(
                'title="Survey Submission Queue"',
                $code,
                "{$label} Show.jsx must preserve the Survey Submission Queue title prop."
            );
            $this->assertStringContainsString(
                'grid gap-4 xl:grid-cols-3 items-start',
                $code,
                "{$label} Show.jsx Scope of Work & Survey Submission Queue grid must use items-start so shorter sections do not stretch into empty space."
            );
            $this->assertStringNotContainsString(
                'max-h-[820px]',
                $code,
                "{$label} Show.jsx must remove the tall inline submission scroll container."
            );
        }

        // Preserve valid items-stretch usage on SuperAdmin metrics strip so existing Feature test assertions keep passing
        $this->assertStringContainsString('id="survey-reference-section" className="grid gap-4 xl:grid-cols-3 items-start"', $superCode);
        $this->assertStringContainsString('items-stretch', $superCode);
    }
}
