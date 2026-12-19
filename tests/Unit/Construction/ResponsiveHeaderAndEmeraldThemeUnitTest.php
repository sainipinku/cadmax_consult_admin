<?php

namespace Tests\Unit\Construction;

use Tests\TestCase;

class ResponsiveHeaderAndEmeraldThemeUnitTest extends TestCase
{
    public function test_construction_shell_uses_two_tier_responsive_header_and_emerald_theme(): void
    {
        $shell = file_get_contents(
            base_path('resources/js/Pages/Construction/Components/ConstructionShell.jsx')
        );

        $this->assertNotFalse($shell);

        // Two-tier structure prevents vertical right-hand nav stacking and description truncation
        $this->assertStringNotContainsString('shrink-0', $shell);
        $this->assertStringNotContainsString('truncate max-w-xl', $shell);
        $this->assertStringNotContainsString('lg:flex-row lg:items-center lg:justify-between', $shell);
        $this->assertStringContainsString('border-t border-slate-100', $shell);

        // Light Green (emerald) branding and active nav pills, preserving GSAP hooks
        $this->assertStringContainsString('text-emerald-600 dark:text-emerald-400', $shell);
        $this->assertStringContainsString('bg-emerald-600 text-white', $shell);
        $this->assertStringNotContainsString('indigo-', $shell);
        $this->assertStringContainsString('shell-nav-pill', $shell);
        $this->assertStringContainsString('ctx.revert()', $shell);
    }

    public function test_stat_card_defaults_to_emerald_theme(): void
    {
        $statCard = file_get_contents(
            base_path('resources/js/Pages/Construction/Components/StatCard.jsx')
        );

        $this->assertNotFalse($statCard);
        $this->assertStringContainsString('color = "emerald"', $statCard);
        $this->assertStringContainsString('hover:border-emerald-300/80', $statCard);
        $this->assertStringNotContainsString('hover:border-indigo-300/80', $statCard);
    }

    public function test_equipment_workspace_uses_aligned_equal_height_kpis_responsive_toolbar_and_emerald_theme(): void
    {
        $equipment = file_get_contents(
            base_path('resources/js/Pages/Construction/Equipment/EquipmentWorkspace.jsx')
        );

        $this->assertNotFalse($equipment);

        // Equal-height 5-col responsive KPI cards and emerald cards for Total & Projects
        $this->assertStringContainsString('items-stretch', $equipment);
        $this->assertStringContainsString('h-full', $equipment);
        $this->assertStringContainsString('label="Total Equipments" value={stats.totalEquipments} icon={FaTools} color="emerald"', $equipment);
        $this->assertStringContainsString('label="Projects" value={stats.projects} color="emerald"', $equipment);

        // Responsive single-row desktop filter & tab toolbar
        $this->assertStringContainsString('xl:flex-row xl:items-center xl:justify-between', $equipment);

        // Unified emerald actions/focus without indigo accents
        $this->assertStringContainsString('bg-emerald-600', $equipment);
        $this->assertStringNotContainsString('indigo-', $equipment);
    }

    public function test_all_three_panel_layouts_and_sidebars_use_unified_emerald_theme(): void
    {
        $panelFiles = [
            'resources/js/Pages/SuperAdmin/Layouts/Sidebar.jsx',
            'resources/js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Admin/Layouts/Sidebar.jsx',
            'resources/js/Pages/Admin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Member/Layouts/Sidebar.jsx',
            'resources/js/Pages/Member/Layouts/AuthenticatedLayout.jsx',
        ];

        foreach ($panelFiles as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to be readable");

            $this->assertStringContainsString('emerald-', $content, "{$file} must use emerald light-green palette");
            $this->assertStringNotContainsString('from-indigo-600', $content, "{$file} must not keep indigo gradient");
            $this->assertStringNotContainsString('from-violet-600', $content, "{$file} must not keep violet gradient");
            $this->assertStringNotContainsString('bg-indigo-50', $content, "{$file} must not keep indigo QuickPill/hover");
            $this->assertStringNotContainsString('bg-violet-50', $content, "{$file} must not keep violet QuickPill/hover");
        }
    }

    public function test_member_construction_pages_use_emerald_accents_instead_of_indigo(): void
    {
        $memberDashboard = file_get_contents(
            base_path('resources/js/Pages/Member/Construction/Dashboard.jsx')
        );
        $memberProjects = file_get_contents(
            base_path('resources/js/Pages/Member/Construction/Projects/Index.jsx')
        );
        $superProjects = file_get_contents(
            base_path('resources/js/Pages/SuperAdmin/Construction/Projects/Index.jsx')
        );

        $this->assertNotFalse($memberDashboard);
        $this->assertNotFalse($memberProjects);
        $this->assertNotFalse($superProjects);

        $this->assertStringNotContainsString('indigo-', $memberDashboard);
        $this->assertStringNotContainsString('indigo-', $memberProjects);
        $this->assertStringContainsString('@/Pages/SuperAdmin/Construction/Projects/Index', $memberProjects);
        $this->assertStringContainsString('text-emerald-600', $superProjects);
    }

    public function test_global_css_and_layout_dropdowns_replace_legacy_purple_with_emerald_theme(): void
    {
        $appCss = file_get_contents(resource_path('css/app.css'));
        $this->assertNotFalse($appCss);

        $this->assertStringNotContainsString('#5146e6', strtolower($appCss));
        $this->assertStringNotContainsString('#5246e6', strtolower($appCss));
        $this->assertStringNotContainsString('rgba(81,70,230', $appCss);
        $this->assertStringContainsString('bg-emerald-50', $appCss);

        foreach ([
            'resources/js/Pages/Member/Layouts/Sidebar.jsx',
            'resources/js/Pages/Member/Layouts/Userdropdown.jsx',
            'resources/js/Pages/Admin/Layouts/Userdropdown.jsx',
            'resources/js/Pages/SuperAdmin/Layouts/Userdropdown.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringNotContainsString('5146e6', strtolower($content), "{$file} must not keep legacy #5146e6 purple border");
        }
    }

    public function test_sibling_construction_workspaces_use_equal_height_kpi_grids_and_emerald_theme(): void
    {
        $vehicles = file_get_contents(
            base_path('resources/js/Pages/Construction/Vehicles/VehiclesWorkspace.jsx')
        );
        $this->assertNotFalse($vehicles);
        $this->assertStringContainsString('items-stretch', $vehicles);
        $this->assertStringContainsString('h-full', $vehicles);
        $this->assertStringContainsString('label="Total Vehicles" value={stats.totalVehicles} icon={FaTruck} color="emerald"', $vehicles);
        $this->assertStringContainsString('label="Projects" value={stats.projects} color="emerald"', $vehicles);
        $this->assertStringContainsString('xl:flex-row xl:items-center xl:justify-between', $vehicles);
        $this->assertStringNotContainsString('indigo-', $vehicles);

        foreach ([
            'resources/js/Pages/Construction/Execution/ExecutionWorkspace.jsx',
            'resources/js/Pages/Construction/Materials/MaterialsWorkspace.jsx',
            'resources/js/Pages/Construction/Handover/HandoverWorkspace.jsx',
            'resources/js/Pages/Construction/Survey/SurveyWorkspace.jsx',
            'resources/js/Pages/Construction/Billing/BillingWorkspace.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringContainsString('items-stretch', $content, "{$file} top KPI grid should use items-stretch for equal card heights");
            $this->assertStringContainsString('emerald-', $content, "{$file} should use emerald accent styling");
            $this->assertStringNotContainsString('indigo-', $content, "{$file} should not retain indigo accents");
        }

        $billing = file_get_contents(base_path('resources/js/Pages/Construction/Billing/BillingWorkspace.jsx'));
        $this->assertNotFalse($billing);
        $this->assertStringNotContainsString('violet-', $billing);
    }

    public function test_shared_construction_components_use_emerald_theme_without_indigo(): void
    {
        $components = [
            'resources/js/Pages/Construction/Components/NewProjectModal.jsx',
            'resources/js/Pages/Construction/Components/AssignedTeamCard.jsx',
            'resources/js/Pages/Construction/Components/WorkflowAuditTrail.jsx',
            'resources/js/Pages/Construction/Components/CadReviewModal.jsx',
            'resources/js/Pages/Construction/Components/PendingCadApprovalAlertBanner.jsx',
            'resources/js/Pages/Construction/Components/AssignApprovalAdminButton.jsx',
            'resources/js/Pages/Construction/Components/AssignToDraftsmanButton.jsx',
            'resources/js/Pages/Construction/Components/DynamicChecklistManager.jsx',
            'resources/js/Pages/Construction/Components/DraftingWorkflowPanel.jsx',
            'resources/js/Pages/Construction/Components/SurveySubmissionPanel.jsx',
            'resources/js/Pages/Construction/Components/SurveySubmissionQueueCard.jsx',
            'resources/js/Pages/Construction/Components/AccountsVerificationPanel.jsx',
            'resources/js/Pages/Construction/Components/SupervisorSingleScreenReview.jsx',
        ];

        foreach ($components as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringContainsString('emerald-', $content, "{$file} must use emerald palette");
            $this->assertStringNotContainsString('indigo-', $content, "{$file} must not retain indigo accents");
        }
    }

    public function test_admin_and_super_admin_construction_views_use_emerald_theme(): void
    {
        $pages = [
            'resources/js/Pages/Admin/Construction/Dashboard.jsx',
            'resources/js/Pages/Admin/Construction/Projects/Index.jsx',
            'resources/js/Pages/Admin/Construction/Projects/Show.jsx',
            'resources/js/Pages/Admin/Construction/Drafting/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Dashboard.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Projects/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Projects/Show.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Projects/TeamMemberShow.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Clients/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Companies/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Drafting/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Attendance/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Attendance/Partials/AttendanceDetailModal.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Fuel/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Fuel/Partials/FuelDetailModal.jsx',
        ];

        foreach ($pages as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            if (str_contains($content, '@/Pages/SuperAdmin/Construction/Projects/Index')) {
                $content = file_get_contents(base_path('resources/js/Pages/SuperAdmin/Construction/Projects/Index.jsx'));
            }
            $this->assertStringContainsString('emerald-', $content, "{$file} must use emerald palette");
            $this->assertStringNotContainsString('indigo-', $content, "{$file} must not retain indigo accents");
            $this->assertStringNotContainsString('purple-', $content, "{$file} must not retain purple accents");
        }
    }

    public function test_light_mode_defaults_without_os_dark_override_and_dark_surfaces_use_clean_slate(): void
    {
        foreach ([
            'resources/js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Admin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Member/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Layouts/GuestLayout.jsx',
            'resources/js/Contexts/ThemeContext.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringNotContainsString(
                'prefers-color-scheme: dark',
                $content,
                "{$file} must default fresh logins to Light Mode instead of auto-forcing OS dark mode"
            );
        }

        foreach ([
            'resources/css/app.css',
            'resources/js/Pages/SuperAdmin/Layouts/Sidebar.jsx',
            'resources/js/Pages/Admin/Layouts/Sidebar.jsx',
            'resources/js/Pages/Member/Layouts/Sidebar.jsx',
            'resources/js/Components/Modal.jsx',
            'resources/js/Components/DeleteActionButton.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringNotContainsString('#03011C', strtoupper($content), "{$file} must not keep #03011C purple-black surface");
            $this->assertStringNotContainsString('#03011A', strtoupper($content), "{$file} must not keep #03011A purple-black header surface");
            $this->assertStringNotContainsString('#080626', strtoupper($content), "{$file} must not keep #080626 purple-black card surface");
            $this->assertStringNotContainsString('rgba(81, 70, 230', $content, "{$file} must not keep purple scrollbar");
        }
    }

    public function test_super_admin_and_admin_sidebars_adopt_draft_person_layout_and_design(): void
    {
        foreach ([
            'resources/js/Pages/SuperAdmin/Layouts/Sidebar.jsx',
            'resources/js/Pages/Admin/Layouts/Sidebar.jsx',
            'resources/js/Pages/Member/Layouts/Sidebar.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");

            // Unified full-height flex sidebar container and clean Draft Person active pill
            $this->assertStringContainsString('top-0', $content, "{$file} should anchor cleanly at top-0");
            $this->assertStringContainsString('h-screen', $content, "{$file} should use full h-screen flex column layout");
            $this->assertStringContainsString('<SidebarBrandLogo', $content, "{$file} must use SidebarBrandLogo");
            $this->assertStringContainsString('bg-emerald-600 text-white shadow-md shadow-emerald-500/20', $content, "{$file} must use Draft Person emerald active pill styling");
            $this->assertStringContainsString('w-1.5 h-6 rounded-full bg-white/80', $content, "{$file} must use Draft Person right-edge white active bar");
            $this->assertStringContainsString('from-emerald-500 to-teal-600', $content, "{$file} must include bottom emerald gradient summary card");
            $this->assertStringNotContainsString('FaChevronRight', $content, "{$file} must match Draft Person clean nav items without right chevron arrows");
        }
    }

    public function test_top_navbar_and_post_login_gsap_effects_are_unified_across_all_three_portals(): void
    {
        foreach ([
            'resources/js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Admin/Layouts/AuthenticatedLayout.jsx',
            'resources/js/Pages/Member/Layouts/AuthenticatedLayout.jsx',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            $this->assertNotFalse($content, "Expected {$file} to exist");
            $this->assertStringContainsString('GiHamburgerMenu', $content, "{$file} must use consistent GiHamburgerMenu toggle button");
            $this->assertStringContainsString('useInitialDarkMode', $content, "{$file} must share useInitialDarkMode/isInitialDarkMode light-default theme helper");
            $this->assertStringNotContainsString('bg-blue-600', $content, "{$file} must not keep blue button/badge accents");
            $this->assertStringNotContainsString('text-blue-600', $content, "{$file} must not keep blue link accents");
        }

        $hookPath = resource_path('js/lib/useDashboardEntranceGsap.js');
        $this->assertFileExists($hookPath);

        foreach ([
            'resources/js/Pages/SuperAdmin/Construction/Dashboard.jsx',
            'resources/js/Pages/Admin/Construction/Dashboard.jsx',
            'resources/js/Pages/Member/Construction/Dashboard.jsx',
            'resources/js/Pages/Member/Construction/Projects/Index.jsx',
            'resources/js/Pages/Admin/Construction/Projects/Index.jsx',
            'resources/js/Pages/SuperAdmin/Construction/Projects/Index.jsx',
        ] as $page) {
            $content = file_get_contents(base_path($page));
            $this->assertNotFalse($content, "Expected {$page} to exist");
            if (str_contains($content, '@/Pages/SuperAdmin/Construction/Projects/Index')) {
                $content = file_get_contents(base_path('resources/js/Pages/SuperAdmin/Construction/Projects/Index.jsx'));
            }
            $this->assertStringContainsString('useDashboardEntranceGsap', $content, "{$page} must apply shared GSAP entrance choreography");
        }
    }
}
