<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class TaskDetailsModalCleanupUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_modal_component_supports_flush_framing_without_outer_padding_bezel(): void
    {
        $code = file_get_contents($this->root . '/resources/js/Components/Modal.jsx');

        $this->assertStringContainsString('flush = false', $code);
        $this->assertStringContainsString('flush ? "" : "p-[10px] md:p-[15px]', $code);
    }

    public function test_resolve_document_url_prioritizes_signed_and_route_views_before_raw_file_path(): void
    {
        $code = file_get_contents($this->root . '/resources/js/lib/constructionDocuments.js');

        $posSigned = strpos($code, 'doc?.signed_view_url');
        $posRoute = strpos($code, 'safeRoute(routeName, doc.id)');
        $posFallback = strpos($code, 'doc?.file_path');

        $this->assertNotFalse($posSigned);
        $this->assertNotFalse($posRoute);
        $this->assertNotFalse($posFallback);
        $this->assertLessThan($posFallback, $posSigned, 'resolveDocumentUrl must prefer signed_view_url before raw file_path');
        $this->assertLessThan($posFallback, $posRoute, 'resolveDocumentUrl must prefer named documents.view route before raw file_path');
    }

    public function test_task_details_modal_fixes_role_priority_declutters_rows_and_guards_cad_preview_image(): void
    {
        $showCode = file_get_contents($this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx');

        // 1. Survey tasks must not be mislabeled as Driver tasks via secondary flags
        $this->assertStringContainsString('hasSurveyTitleOrDrafting', $showCode);

        // 2. Task Submission Details Modal uses flush framing & concise non-duplicate header
        $this->assertStringContainsString('maxWidth="5xl" flush', $showCode);
        $this->assertStringNotContainsString('• Planned: {formatDate', $showCode);

        // 3. Compact 2-column collapsible checklist section
        $this->assertStringContainsString('showModalChecklists', $showCode);
        $this->assertStringContainsString('grid gap-2 sm:grid-cols-2', $showCode);

        // 4. Drafting workspace removes redundant Khasra/Area/Scope pill strip inside modal header
        $draftStart = strpos($showCode, 'id="drafting-cad-workspace-card"');
        $this->assertNotFalse($draftStart);
        $draftHeaderSlice = substr($showCode, $draftStart, 2200);
        $this->assertStringNotContainsString('📍 Khasra:', $draftHeaderSlice);

        // 5. CAD preview button handles image load errors cleanly
        $this->assertStringContainsString('CadImagePreviewButton', $showCode);
        $this->assertStringContainsString('onError', $showCode);
    }

    public function test_project_detail_popup_cards_opt_into_flush_modal_framing(): void
    {
        $queueCode = file_get_contents($this->root . '/resources/js/Pages/Construction/Components/SurveySubmissionQueueCard.jsx');
        $teamCode = file_get_contents($this->root . '/resources/js/Pages/Construction/Components/AssignedTeamCard.jsx');

        $this->assertStringContainsString('maxWidth="5xl" flush', $queueCode);
        $this->assertStringContainsString('maxWidth="5xl" flush', $teamCode);
    }
}
