<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicWebsiteLogoBrandingFeatureTest extends TestCase
{
    use DatabaseTransactions;

    public function test_public_homepage_and_legal_pages_render_successfully_with_logo_1_available(): void
    {
        $this->assertFileExists(public_path('images/Logo_1.jpeg'));
        $this->assertFileExists(public_path('storage/Logo_1.jpeg'));

        $this->get(route('homepage'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Homepage'));

        $this->get('/privacy-policy')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Public/LegalPage'));

        $this->get('/terms-and-conditions')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Public/LegalPage'));

        $this->get('/about')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Public/About'));

        $this->get('/contact')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Public/Contact'));
    }

    public function test_demo_booking_submission_stores_contact_message_via_contact_submit(): void
    {
        $response = $this->withoutExceptionHandling()
            ->from(route('homepage'))
            ->post(route('contact.submit'), [
                'name' => 'Ramesh Sharma',
                'email' => 'ramesh@geosurveys.example',
                'subject' => 'Free Demo Request - Track My Survey',
                'message' => "Company: Apex Land Surveyors\nPhone: +91 9876543210\nTeam Size: 15-30\nNotes: Interested in Google Maps tracking and CAD approval workflow.",
            ]);

        $response->assertRedirect(route('homepage'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contact_messages', [
            'name' => 'Ramesh Sharma',
            'email' => 'ramesh@geosurveys.example',
            'subject' => 'Free Demo Request - Track My Survey',
        ]);
    }

    public function test_compiled_vite_assets_use_track_my_survey_and_drop_ats_betaxtech_and_legacy_logo(): void
    {
        $assetFiles = glob(public_path('build/assets/*.js')) ?: [];
        $this->assertNotEmpty($assetFiles, 'Built JS assets must exist in public/build/assets');

        $foundTrackMySurvey = false;
        $foundAdminShowcase = false;
        $foundLogo1 = false;
        $foundSupportEmail = false;

        foreach ($assetFiles as $file) {
            $js = file_get_contents($file);
            if (!is_string($js)) {
                continue;
            }

            if (str_contains($js, 'Track My Survey')) {
                $foundTrackMySurvey = true;
            }
            if (str_contains($js, 'Book a Free Demo')) {
                $foundAdminShowcase = true;
            }
            if (str_contains($js, '/images/Logo_1.jpeg')) {
                $foundLogo1 = true;
            }
            if (str_contains($js, 'support@trackmysurvey.com')) {
                $foundSupportEmail = true;
            }

            $this->assertStringNotContainsString(
                'betaxtech',
                $js,
                basename($file) . ' must not contain legacy betaxtech branding'
            );
            $this->assertStringNotContainsString(
                '/images/cadmax_con_logo.jpeg',
                $js,
                basename($file) . ' must not contain legacy cadmax_con_logo.jpeg'
            );
            $this->assertStringNotContainsString(
                'support@ats.com',
                $js,
                basename($file) . ' must not contain support@ats.com'
            );
            $this->assertStringNotContainsString(
                'ATS. All rights reserved',
                $js,
                basename($file) . ' must not contain ATS. All rights reserved'
            );
            $this->assertStringNotContainsString(
                'About Us | ATS',
                $js,
                basename($file) . ' must not contain legacy ATS page titles'
            );
        }

        $this->assertTrue($foundTrackMySurvey, 'Compiled Vite assets must contain Track My Survey');
        $this->assertTrue($foundAdminShowcase, 'Compiled Vite assets must contain Book a Free Demo');
        $this->assertTrue($foundLogo1, 'Compiled Vite assets must contain /images/Logo_1.jpeg');
        $this->assertTrue($foundSupportEmail, 'Compiled Vite assets must contain support@trackmysurvey.com');
    }
}
