<?php

namespace Tests\Unit\Construction;

use PHPUnit\Framework\TestCase;

class ExpandableLocationMapAndSubmissionUiUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_gps_status_helper_enforces_honest_geofence_vs_logged_labeling(): void
    {
        $helperPath = $this->root . '/resources/js/lib/gpsStatus.js';
        $this->assertFileExists($helperPath, 'Shared gpsStatus.js helper must exist.');

        $code = file_get_contents($helperPath);

        $this->assertStringContainsString('resolveGpsLocationStatus', $code);
        $this->assertStringContainsString('Geofence Verified', $code);
        $this->assertStringContainsString('Location Logged', $code);
        $this->assertStringContainsString('No GPS Logged', $code);
        $this->assertStringContainsString('<= 150', $code);
        $this->assertStringContainsString('openstreetmap.org/export/embed.html', $code);
        $this->assertStringContainsString('google.com/maps?q=', $code);
    }

    public function test_expandable_location_map_card_supports_minimize_maximize_and_upper_modal(): void
    {
        $componentPath = $this->root . '/resources/js/Components/ExpandableLocationMapCard.jsx';
        $this->assertFileExists($componentPath, 'Reusable ExpandableLocationMapCard.jsx must exist.');

        $code = file_get_contents($componentPath);

        // Shared Google Maps loader + OSM fallback
        $this->assertStringContainsString('resolveGoogleMapsApiKey', $code);
        $this->assertStringContainsString('GOOGLE_MAPS_LOADER_ID', $code);
        $this->assertStringContainsString('GOOGLE_MAPS_LIBRARIES', $code);
        $this->assertStringContainsString('useJsApiLoader', $code);
        $this->assertStringContainsString('GoogleMap', $code);

        // Minimize / Maximize / Upper Modal controls & GSAP polish
        $this->assertStringContainsString('<Modal', $code);
        $this->assertStringContainsString('zindex={9999}', $code);
        $this->assertStringContainsString('Minimize', $code);
        $this->assertStringContainsString('Maximize', $code);
        $this->assertStringContainsString('Show Map', $code);
        $this->assertStringContainsString('Tap to expand', $code);
        $this->assertStringContainsString('gsap', $code);
    }

    public function test_task_submission_modal_removes_redundant_gps_cards_and_uses_expandable_map(): void
    {
        $superShowPath = $this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx';
        $code = file_get_contents($superShowPath);

        $this->assertStringContainsString('ExpandableLocationMapCard', $code);
        $this->assertStringContainsString('resolveGpsLocationStatus', $code);

        // Redundant fallback tiles and duplicated hardcoded GPS Verified pill must be removed
        $this->assertStringNotContainsString(
            '{hasSurveyData ? "Distance Covered" : "GPS Status"}',
            $code,
            'Show.jsx must not render the redundant GPS Status metric card when survey metrics are empty.'
        );
        $this->assertStringNotContainsString(
            '{hasSurveyData ? "Elevation" : "Review Status"}',
            $code,
            'Show.jsx must not duplicate Review Status inside the metrics grid.'
        );
        $this->assertStringNotContainsString(
            ': (v.gps_verified ? "📍 GPS Verified"',
            $code,
            'Show.jsx must not claim hardcoded GPS Verified in the metrics grid.'
        );
        $this->assertStringNotContainsString(
            '<span className="text-sm">📍</span>',
            $code,
            'Show.jsx must replace the legacy plain coordinate strip with ExpandableLocationMapCard.'
        );
    }

    public function test_queue_review_admin_and_member_views_integrate_expandable_map_and_honest_gps_status(): void
    {
        $queueCode = file_get_contents($this->root . '/resources/js/Pages/Construction/Components/SurveySubmissionQueueCard.jsx');
        $reviewCode = file_get_contents($this->root . '/resources/js/Pages/Construction/Components/SurveyTaskReviewModal.jsx');
        $adminShowCode = file_get_contents($this->root . '/resources/js/Pages/Admin/Construction/Projects/Show.jsx');
        $memberShowCode = file_get_contents($this->root . '/resources/js/Pages/SuperAdmin/Construction/Projects/TeamMemberShow.jsx');

        $this->assertStringContainsString('ExpandableLocationMapCard', $queueCode);
        $this->assertStringContainsString('resolveGpsLocationStatus', $queueCode);

        $this->assertStringContainsString('ExpandableLocationMapCard', $reviewCode);
        $this->assertStringContainsString('resolveGpsLocationStatus', $reviewCode);

        $this->assertStringContainsString('ExpandableLocationMapCard', $adminShowCode);
        $this->assertStringContainsString('resolveGpsLocationStatus', $adminShowCode);

        $this->assertStringContainsString('ExpandableLocationMapCard', $memberShowCode);
        $this->assertStringContainsString('resolveGpsLocationStatus', $memberShowCode);
    }
}
