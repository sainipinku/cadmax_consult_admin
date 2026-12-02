<?php

namespace Tests\Unit;

use Tests\TestCase;

class InnerLogoBrandingUnitTest extends TestCase
{
    public function test_logo_1_asset_exists_in_public_storage_and_source_storage_and_is_valid_jpeg(): void
    {
        $publicLogo = public_path('storage/Logo_1.jpeg');
        $storageLogo = storage_path('app/public/Logo_1.jpeg');

        $this->assertFileExists($publicLogo, 'public/storage/Logo_1.jpeg must exist and be accessible via /storage/Logo_1.jpeg');
        $this->assertFileExists($storageLogo, 'storage/app/public/Logo_1.jpeg must exist');

        $imageInfo = @getimagesize($publicLogo);
        $this->assertIsArray($imageInfo, 'Logo_1.jpeg must be a valid image file');
        $this->assertGreaterThan(0, $imageInfo[0] ?? 0);
        $this->assertGreaterThan(0, $imageInfo[1] ?? 0);
        $this->assertSame('image/jpeg', $imageInfo['mime'] ?? null);
    }

    public function test_application_logo_defaults_to_storage_logo_1_and_avoids_tiny_circular_clipping(): void
    {
        $path = resource_path('js/Components/ApplicationLogo.jsx');
        $this->assertFileExists($path);

        $content = file_get_contents($path);

        $this->assertStringContainsString('/storage/Logo_1.jpeg', $content);
        $this->assertStringContainsString('export const INNER_PROJECT_LOGO_SRC', $content);
        $this->assertStringContainsString('export function resolveInnerLogoSrc', $content);
        $this->assertStringContainsString('object-contain', $content);
        $this->assertStringContainsString('bg-white', $content);
        $this->assertStringNotContainsString('max-w-[20px]', $content);
        $this->assertStringNotContainsString('rounded-full', $content);
    }

    public function test_shared_sidebar_brand_logo_component_renders_horizontal_logo_card_without_legacy_brand(): void
    {
        $path = resource_path('js/Components/SidebarBrandLogo.jsx');
        $this->assertFileExists($path, 'Shared SidebarBrandLogo.jsx component must exist');

        $content = file_get_contents($path);

        $this->assertStringContainsString('INNER_PROJECT_LOGO_SRC', $content);
        $this->assertStringContainsString('object-contain', $content);
        $this->assertStringContainsString('rounded-xl', $content);
        $this->assertStringContainsString('bg-white', $content);
        $this->assertStringContainsString('subtitle', $content);
        $this->assertStringContainsString('companyName', $content);
        $this->assertStringContainsString('onClose', $content);
        $this->assertStringNotContainsString('/images/cadmax_con_logo.jpeg', $content);
        $this->assertStringNotContainsString('betaxtech', $content);
    }

    public function test_public_homepage_and_homepage_layout_use_track_my_survey_logo_1_branding(): void
    {
        $brandMark = resource_path('js/Components/PublicBrandMark.jsx');
        $this->assertFileExists($brandMark);
        $brandMarkContent = file_get_contents($brandMark);
        $this->assertStringContainsString('INNER_PROJECT_LOGO_FALLBACK_SRC', $brandMarkContent);
        $this->assertStringContainsString('Track My Survey', $brandMarkContent);

        $homepageLayout = file_get_contents(resource_path('js/Layouts/HomepageLayout.jsx'));
        $homepage = file_get_contents(resource_path('js/Pages/Homepage.jsx'));
        $footer = file_get_contents(resource_path('js/Components/Homepage/Footer.jsx'));

        $this->assertStringContainsString('PublicBrandMark', $homepageLayout);
        $this->assertStringNotContainsString('/images/cadmax_con_logo.jpeg', $homepageLayout);
        $this->assertStringNotContainsString('betaxtech', $homepageLayout);

        $this->assertStringContainsString('PublicBrandMark', $homepage);
        $this->assertStringContainsString('Track My Survey', $homepage);
        $this->assertStringNotContainsString('/images/cadmax_con_logo.jpeg', $homepage);
        $this->assertStringNotContainsString('betaxtech', $homepage);

        $this->assertStringContainsString('PublicBrandMark', $footer);
        $this->assertStringContainsString('Track My Survey', $footer);
        $this->assertStringContainsString('support@trackmysurvey.com', $footer);
        $this->assertDoesNotMatchRegularExpression('/\bATS\b/', $footer);
        $this->assertStringNotContainsString('support@ats.com', $footer);

        $websitePages = [
            'resources/js/Pages/Public/Companies.jsx',
            'resources/js/Pages/Public/About.jsx',
            'resources/js/Pages/Public/Contact.jsx',
            'resources/js/Pages/Public/JobListings.jsx',
            'resources/js/Pages/Welcome.jsx',
            'resources/js/Pages/UserLogin.jsx',
            'resources/js/Pages/Register.jsx',
            'resources/js/Pages/Auth/Register.jsx',
        ];

        foreach ($websitePages as $relativePath) {
            $pageContent = file_get_contents(base_path($relativePath));
            $this->assertStringContainsString('TrackMySurvey', $pageContent, "{$relativePath} must use TrackMySurvey name");
            $this->assertDoesNotMatchRegularExpression('/\bATS\b/', $pageContent, "{$relativePath} must not contain legacy ATS name");
        }
    }

    public function test_logo_1_is_unignored_for_git_deploy_and_has_tracked_public_images_fallback(): void
    {
        $storageGitignore = file_get_contents(storage_path('app/public/.gitignore'));
        $this->assertIsString($storageGitignore);
        $this->assertStringContainsString('!Logo_1.jpeg', $storageGitignore, 'storage/app/public/.gitignore must un-ignore Logo_1.jpeg for deployment');

        $fallbackPath = public_path('images/Logo_1.jpeg');
        $this->assertFileExists($fallbackPath, 'Tracked public/images/Logo_1.jpeg fallback must exist');

        $appLogoContent = file_get_contents(resource_path('js/Components/ApplicationLogo.jsx'));
        $this->assertStringContainsString('"/images/Logo_1.jpeg"', $appLogoContent, 'INNER_PROJECT_LOGO_FALLBACK_SRC should fall back to /images/Logo_1.jpeg');

        $compiledFiles = glob(public_path('build/assets/*.js')) ?: [];
        foreach ($compiledFiles as $file) {
            $js = file_get_contents($file);
            if (is_string($js)) {
                $this->assertStringNotContainsString('SEPL_logo.jpg', $js, 'Compiled assets must not reference SEPL_logo.jpg');
            }
        }
    }
}
