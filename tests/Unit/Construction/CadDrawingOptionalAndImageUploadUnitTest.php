<?php

namespace Tests\Unit\Construction;

use App\Services\Construction\ConstructionDocumentService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CadDrawingOptionalAndImageUploadUnitTest extends TestCase
{
    public function test_show_jsx_makes_cad_dwg_field_optional_and_allows_images(): void
    {
        $showPath = resource_path('js/Pages/SuperAdmin/Construction/Projects/Show.jsx');
        $content = file_get_contents($showPath);

        $this->assertStringNotContainsString(
            'if (!draftUploadForm.data.dwg_file && !draftUploadForm.data.pdf_file)',
            $content,
            'Show.jsx must not force dwg_file/pdf_file as mandatory on submit'
        );

        $this->assertStringContainsString(
            '(Optional)',
            $content,
            'Show.jsx should clearly label CAD DWG / DXF / Image File as Optional'
        );

        $this->assertMatchesRegularExpression(
            '/accept="[^"]*\.dwg[^"]*image\/\*/',
            $content,
            'Show.jsx CAD DWG input must accept image files alongside CAD formats'
        );

        $this->assertStringContainsString(
            'forceFormData: true',
            $content,
            'Show.jsx draftUploadForm.post must enable forceFormData: true'
        );

        $this->assertStringContainsString(
            'resolveDocumentUrl',
            $content,
            'Show.jsx must use resolveDocumentUrl so ConstructionDocument path and images resolve properly'
        );
    }

    public function test_drafting_index_views_allow_images_and_label_dwg_optional(): void
    {
        foreach ([
            resource_path('js/Pages/SuperAdmin/Construction/Drafting/Index.jsx'),
            resource_path('js/Pages/Admin/Construction/Drafting/Index.jsx'),
        ] as $path) {
            $content = file_get_contents($path);
            $this->assertMatchesRegularExpression(
                '/CAD DWG.*Optional/i',
                $content,
                basename(dirname($path, 2)) . '/Drafting/Index.jsx must label DWG field as Optional'
            );
            $this->assertMatchesRegularExpression(
                '/accept="[^"]*image\/\*/',
                $content,
                basename(dirname($path, 2)) . '/Drafting/Index.jsx must allow image accept filter'
            );
        }
    }

    public function test_cad_review_modal_and_single_screen_review_resolve_uploaded_images_and_dwg_paths(): void
    {
        $modal = file_get_contents(resource_path('js/Pages/Construction/Components/CadReviewModal.jsx'));
        $review = file_get_contents(resource_path('js/Pages/Construction/Components/SupervisorSingleScreenReview.jsx'));

        $this->assertStringContainsString('resolveDocumentUrl', $modal);
        $this->assertStringContainsString('isImageDocument', $modal);
        $this->assertStringContainsString('resolveDocumentUrl', $review);
        $this->assertStringContainsString('isImageDocument', $review);
    }

    public function test_allowed_drawing_file_rule_accepts_cad_pdf_zip_and_images_and_rejects_executables(): void
    {
        $this->assertTrue(method_exists(ConstructionDocumentService::class, 'allowedDrawingFileRule'));

        $rule = ConstructionDocumentService::allowedDrawingFileRule();
        $runRule = function (UploadedFile $file) use ($rule): ?string {
            $error = null;
            $rule('dwg_file', $file, function (string $msg) use (&$error) {
                $error = $msg;
            });

            return $error;
        };

        $this->assertNull($runRule(UploadedFile::fake()->create('site.dwg', 50, 'application/acad')));
        $this->assertNull($runRule(UploadedFile::fake()->create('site.dxf', 50, 'text/plain')));
        $this->assertNull($runRule(UploadedFile::fake()->create('drawings.zip', 50, 'application/zip')));
        $this->assertNull($runRule(UploadedFile::fake()->create('sheet.pdf', 50, 'application/pdf')));
        $this->assertNull($runRule(UploadedFile::fake()->image('layout.png', 300, 200)));
        $this->assertNull($runRule(UploadedFile::fake()->image('layout.jpg', 300, 200)));

        $this->assertNotNull($runRule(UploadedFile::fake()->create('shell.php', 10, 'application/x-php')));
        $this->assertNotNull($runRule(UploadedFile::fake()->create('page.html', 10, 'text/html')));
        $this->assertNotNull($runRule(UploadedFile::fake()->create('vector.svg', 10, 'image/svg+xml')));
    }
}
