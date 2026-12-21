<?php

namespace Tests\Unit;

use Tests\TestCase;

class PublicTrackMySurveyWebsiteUnitTest extends TestCase
{
    public function test_homepage_contains_all_track_my_survey_sections_features_workflow_and_industries(): void
    {
        $homepage = file_get_contents(resource_path('js/Pages/Homepage.jsx'));
        $this->assertIsString($homepage);

        $expectedPhrases = [
            'Surveying Business Management & Field Operations Software',
            'Manage Your Projects. Track Your Teams. Control Your Field Operations.',
            'Your entire surveying operation, connected in one place.',
            'Get a Demo',
            'Explore Features',
            'THE PROBLEM WE SOLVE',
            'Unorganized Project Management',
            'Limited Project Accountability',
            'Centralized Project Management',
            'Live Team Location Tracking on Google Maps',
            'Daily Route & Movement Tracking',
            'Location tracking and route history depend on device permissions, connectivity and enabled tracking functionality.',
            'Survey Team Management',
            'Driver & Vehicle Management',
            'Daily Survey Activity & Progress Tracking',
            'Field Photographs & Documentation',
            'Supervisor & Admin Dashboard',
            'Multi-Location Survey Management',
            'HOW TRACK MY SURVEY WORKS',
            'Create Project',
            'Assign Resources',
            'Start Field Operations',
            'Monitor on Google Maps',
            'Record Daily Progress',
            'Review Project Updates',
            'BUILT FOR SURVEYING PROFESSIONALS',
            'Land Surveying Companies',
            'Urban Planning & Development Consultants',
            'WHY TRACK MY SURVEY?',
            'Stop Managing Your Surveying Business Through Scattered Information.',
            'Book a Free Demo',
            'Every Project. Every Team. Every Field Operation. Connected.',
        ];

        foreach ($expectedPhrases as $phrase) {
            $this->assertStringContainsString(
                $phrase,
                $homepage,
                "Homepage.jsx must include required section/copy: [{$phrase}]"
            );
        }

        // Verify Geo-Survey Pro palette replaced old violet #03011C
        $this->assertStringNotContainsString('#03011C', $homepage);
        $this->assertStringContainsString('#50B000', $homepage);
    }

    public function test_admin_control_showcase_explains_admin_panel_purpose_and_working_modules(): void
    {
        $showcasePath = resource_path('js/Components/Homepage/AdminControlShowcase.jsx');
        $this->assertFileExists($showcasePath, 'AdminControlShowcase.jsx must exist');

        $content = file_get_contents($showcasePath);

        $modules = [
            'ERP Dashboard',
            'Location Tracking',
            'Attendance Logs',
            'Projects & Budget',
            'Role Management',
            'Employee Management',
            'Client Registration',
            'Vehicle Management',
            'Vehicle Tracking',
            'Fuel History Logs',
            'Equipment Management',
            'Equipment Tracking',
            'Accounts & Billing',
            'Handover & Closure',
            'Activity & Audit Logs',
            'CAD',
            'Dynamic Checklists',
            'Google Maps',
        ];

        foreach ($modules as $module) {
            $this->assertStringContainsString(
                $module,
                $content,
                "AdminControlShowcase.jsx must document working Admin Panel module [{$module}]"
            );
        }
    }

    public function test_book_demo_modal_and_layout_and_footer_use_geo_survey_pro_and_survey_links(): void
    {
        $modalPath = resource_path('js/Components/Homepage/BookDemoModal.jsx');
        $this->assertFileExists($modalPath, 'BookDemoModal.jsx must exist');
        $modalCode = file_get_contents($modalPath);
        $this->assertStringContainsString("route('contact.submit')", str_replace('"', "'", $modalCode));
        $this->assertStringContainsString('Book a Free Demo', $modalCode);

        $layoutCode = file_get_contents(resource_path('js/Layouts/HomepageLayout.jsx'));
        $this->assertStringContainsString('BookDemoModal', $layoutCode);
        $this->assertStringContainsString('Get a Demo', $layoutCode);
        $this->assertStringContainsString('Admin Panel', $layoutCode);
        $this->assertStringNotContainsString('#03011C', $layoutCode);

        $footerCode = file_get_contents(resource_path('js/Components/Homepage/Footer.jsx'));
        $this->assertStringContainsString('Track My Survey', $footerCode);
        $this->assertStringContainsString('Core Features', $footerCode);
        $this->assertStringContainsString('Admin Panel', $footerCode);
        $this->assertStringContainsString('How It Works', $footerCode);
        $this->assertStringNotContainsString('Browse Jobs', $footerCode);
        $this->assertStringNotContainsString('Currently hiring', $footerCode);

        $aboutCode = file_get_contents(resource_path('js/Pages/Public/About.jsx'));
        $this->assertStringContainsString('Track My Survey', $aboutCode);
        $this->assertStringNotContainsString('candidates', strtolower($aboutCode));
    }

    public function test_first_visit_language_selector_modal_is_wired_with_persistence_and_seo_safety(): void
    {
        $modalPath = resource_path('js/Components/Homepage/LanguageSelectorModal.jsx');
        $this->assertFileExists($modalPath, 'LanguageSelectorModal.jsx must exist');
        $modalCode = file_get_contents($modalPath);
        $this->assertStringContainsString('English', $modalCode);
        $this->assertStringContainsString('हिंदी', $modalCode);
        $this->assertStringContainsString('Dialog.Title', $modalCode);
        $this->assertStringContainsString('as="h2"', $modalCode);
        $this->assertStringNotContainsString('<h1', $modalCode);
        $this->assertStringContainsString('onSelect', $modalCode);

        $contextCode = file_get_contents(resource_path('js/Contexts/LanguageContext.jsx'));
        $this->assertStringContainsString('tms_preferred_locale', $contextCode);
        $this->assertStringContainsString('showLanguagePrompt', $contextCode);
        $this->assertStringContainsString('selectInitialLocale', $contextCode);
        $this->assertStringContainsString('dismissLanguagePrompt', $contextCode);
        $this->assertStringContainsString('isAutomatedCrawler', $contextCode);

        $layoutCode = file_get_contents(resource_path('js/Layouts/HomepageLayout.jsx'));
        $this->assertStringContainsString('LanguageSelectorModal', $layoutCode);
        $this->assertStringContainsString('showLanguagePrompt', $layoutCode);
        $this->assertStringContainsString('selectInitialLocale', $layoutCode);
        $this->assertStringContainsString('dismissLanguagePrompt', $layoutCode);
    }
}
