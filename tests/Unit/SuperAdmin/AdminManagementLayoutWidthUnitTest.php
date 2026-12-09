<?php

namespace Tests\Unit\SuperAdmin;

use PHPUnit\Framework\TestCase;

class AdminManagementLayoutWidthUnitTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = dirname(__DIR__, 3);
    }

    public function test_admin_management_page_uses_full_width_container_without_max_w_7xl_side_gutters(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/SuperAdmins/Index.jsx';
        $this->assertFileExists($path);

        $code = file_get_contents($path);

        $this->assertStringNotContainsString(
            'max-w-7xl mx-auto',
            $code,
            'SuperAdmins/Index.jsx must use full available workspace width instead of max-w-7xl centered gutters.'
        );
        $this->assertStringContainsString(
            'w-full space-y-5',
            $code,
            'SuperAdmins/Index.jsx must expand full width cleanly within AuthenticatedLayout.'
        );
        $this->assertStringContainsString('dark:bg-slate-900', $code, 'Header and table cards must support dark mode.');
    }

    public function test_admin_management_extracts_shared_account_row_component_and_sanitizes_avatars(): void
    {
        $path = $this->root . '/resources/js/Pages/SuperAdmin/SuperAdmins/Index.jsx';
        $code = file_get_contents($path);

        $this->assertStringContainsString('function AccountRow', $code, 'SuperAdmins/Index.jsx must extract AccountRow to avoid duplicating superadmin/admin table row JSX.');
        $this->assertSame(
            1,
            substr_count($code, '<AccountRow'),
            'SuperAdmins/Index.jsx must render AccountRow through a single shared parameterized map over the active tab list.'
        );
        $this->assertStringContainsString('toSafePublicUrl', $code);
        $this->assertStringContainsString('EmulateUserButton', $code);
        $this->assertStringContainsString('Create Admin Account', $code);
        $this->assertStringContainsString('Role Management', $code);
    }
}
