<?php

namespace Tests\Unit;

use Tests\TestCase;

class FaviconBrandingUnitTest extends TestCase
{
    public function test_root_and_images_favicon_ico_are_valid_multi_size_ico_files_derived_from_track_my_survey_logo(): void
    {
        foreach ([
            public_path('favicon.ico'),
            public_path('images/favicon.ico'),
        ] as $icoPath) {
            $this->assertFileExists($icoPath, "{$icoPath} must exist");

            $raw = file_get_contents($icoPath);
            $this->assertIsString($raw);
            $this->assertGreaterThan(1000, strlen($raw), "{$icoPath} must not be an empty placeholder");

            // ICO files begin with reserved=0x0000, type=0x0001 (ICONDIR), imageCount>=3 (16/32/48+)
            $header = unpack('vreserved/vtype/vcount', substr($raw, 0, 6));
            $this->assertSame(0, $header['reserved'] ?? -1, "{$icoPath} must have valid ICO reserved bytes");
            $this->assertSame(1, $header['type'] ?? -1, "{$icoPath} must be an ICO binary (not a renamed PNG)");
            $this->assertGreaterThanOrEqual(3, $header['count'] ?? 0, "{$icoPath} should contain multiple icon resolutions (16, 32, 48+)");
        }
    }

    public function test_png_favicons_and_touch_icon_exist_with_expected_dimensions_and_green_brand_palette(): void
    {
        $expectedAssets = [
            public_path('images/favicon-32x32.png') => [32, 32],
            public_path('images/fav_icon.png') => [48, 48],
            public_path('images/favicon.png') => [192, 192],
            public_path('images/apple-touch-icon.png') => [180, 180],
        ];

        foreach ($expectedAssets as $assetPath => [$expectedW, $expectedH]) {
            $this->assertFileExists($assetPath, "{$assetPath} must exist");

            $info = @getimagesize($assetPath);
            $this->assertIsArray($info, "{$assetPath} must be a valid image");
            $this->assertSame('image/png', $info['mime'] ?? null, "{$assetPath} must be a PNG image");
            $this->assertSame($expectedW, $info[0] ?? 0, "{$assetPath} width mismatch");
            $this->assertSame($expectedH, $info[1] ?? 0, "{$assetPath} height mismatch");

            $img = @imagecreatefrompng($assetPath);
            $this->assertNotFalse($img, "{$assetPath} must load in GD");

            // Exterior top-left corner should be transparent (alpha >= 100 in GD 0..127 scale), NOT solid black or blue/purple
            $cornerRgba = imagecolorat($img, 0, 0);
            $cornerAlpha = ($cornerRgba >> 24) & 0x7F;
            $this->assertGreaterThanOrEqual(110, $cornerAlpha, "{$assetPath} corners must be transparent for clean browser tab rendering");

            // Verify dominant Track My Survey lime-green ring pixel exists near top center (not legacy blue globe or purple box)
            $hasGreenBrandPixel = false;
            for ($y = 1; $y < (int) ($expectedH / 2); $y++) {
                $rgb = imagecolorat($img, (int) ($expectedW / 2), $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                if ($g >= 140 && $g > $r + 20 && $g > $b + 60) {
                    $hasGreenBrandPixel = true;
                    break;
                }
            }
            imagedestroy($img);

            $this->assertTrue($hasGreenBrandPixel, "{$assetPath} must visually match the Track My Survey green Logo_1 emblem");
        }
    }

    public function test_app_blade_declares_versioned_track_my_survey_favicons(): void
    {
        $appBlade = file_get_contents(resource_path('views/app.blade.php'));
        $this->assertIsString($appBlade);

        $this->assertStringContainsString('/favicon.ico?v=trackmysurvey-1', $appBlade);
        $this->assertStringContainsString('/images/favicon-32x32.png?v=trackmysurvey-1', $appBlade);
        $this->assertStringContainsString('/images/favicon.png?v=trackmysurvey-1', $appBlade);
        $this->assertStringContainsString('/images/favicon.ico?v=trackmysurvey-1', $appBlade);
        $this->assertStringContainsString('/images/apple-touch-icon.png?v=trackmysurvey-1', $appBlade);
        $this->assertStringNotContainsString('href="/images/favicon.ico" type="image/x-icon"', $appBlade);
    }

    public function test_standalone_blade_pages_also_declare_track_my_survey_favicon(): void
    {
        foreach ([
            resource_path('views/vendor/scramble/scalar.blade.php'),
            resource_path('views/job_applications/resume_preview.blade.php'),
        ] as $viewPath) {
            $html = file_get_contents($viewPath);
            $this->assertIsString($html);
            $this->assertStringContainsString('/favicon.ico?v=trackmysurvey-1', $html, "{$viewPath} must link Track My Survey favicon.ico");
            $this->assertStringContainsString('/images/favicon-32x32.png?v=trackmysurvey-1', $html, "{$viewPath} must link Track My Survey PNG favicon");
        }
    }
}
