<?php

namespace Tests\Unit\SuperAdmin;

use PHPUnit\Framework\TestCase;

class RoleManagementLayoutSpacingUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_role_management_removes_redundant_top_and_min_screen_empty_space(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/Roles/List.jsx';
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringNotContainsString(
            'min-h-screen py-[40px]',
            $code,
            'Roles/List.jsx must not add redundant min-h-screen py-[40px] inside AuthenticatedLayout.'
        );
        $this->assertStringNotContainsString(
            'mt-[64px]',
            $code,
            'Roles/List.jsx must not add redundant mt-[64px] below AuthenticatedLayout pt-[72px] header.'
        );
        $this->assertStringContainsString(
            'w-full space-y-5 px-2 py-3 sm:px-4 lg:px-5',
            $code,
            'Roles/List.jsx must use balanced full-width spacing matching Admin Management.'
        );
    }

    public function test_role_management_renders_header_card_and_integrated_pagination_footer(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/Roles/List.jsx';
        $code = file_get_contents($path);

        $this->assertStringContainsString('Role Management', $code);
        $this->assertStringContainsString('+ Create Role', $code);
        $this->assertStringContainsString('Search Roles...', $code);
        $this->assertStringContainsString('Pagination', $code);
        $this->assertStringNotContainsString('px-[34px]', $code, 'Pagination footer should sit cleanly inside the bordered table card instead of detached px-[34px].');
    }

    public function test_role_management_polishes_table_and_modal_inner_ui_spacing(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/Roles/List.jsx';
        $code = file_get_contents($path);

        // Table inner UI matches Admin Management clean flush layout
        $this->assertStringContainsString('divide-y divide-slate-200', $code);
        $this->assertStringContainsString('px-5 py-3.5', $code);
        $this->assertStringContainsString('!rounded-none', $code);
        $this->assertStringContainsString('roles.from', $code);

        // Modals use flush header/body/footer layout instead of legacy unstyled classes
        $this->assertStringContainsString('flush={true}', $code);
        $this->assertStringNotContainsString('canclebtn', $code);
        $this->assertStringNotContainsString('bluebtbg', $code);
    }
}
