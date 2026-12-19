<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\Member\NotificationController;
use App\Models\Member;
use App\Models\SuperAdmin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NavbarPermissionVisibilityUnitTest extends TestCase
{
    public function test_construction_permissions_helper_hides_unauthorized_items_for_restricted_and_member_roles(): void
    {
        $nodeScript = <<<'JS'
import assert from "node:assert/strict";
import {
    hasConstructionPermission,
    isRestrictedActiveRole,
    resolvePermissionState,
} from "./resources/js/lib/constructionPermissions.js";

// 1. Draft Man on member variant with page-scoped permissions must NOT inherit superadmin bypass or merged auth perms
const draftState = resolvePermissionState({
    permissions: ["drafting.manage", "document.manage"],
    auth: {
        guard: "superadmin",
        user: { id: 5, is_super_admin: true, roles: ["super_admin"] },
        active_role: { slug: "draft_person", name: "Draft Person" },
        permissions: ["dashboard.view", "project.view", "vehicle_tracking.manage", "notification.view"],
    },
}, { variant: "member" });

assert.equal(draftState.isRestrictedRole, true);
assert.equal(draftState.isSuperAdmin, false);
assert.equal(draftState.hasPerm(["notification.manage", "notification.view"]), false);
assert.equal(draftState.hasPerm(["vehicle_tracking.manage"]), false);
assert.equal(draftState.hasPerm(["equipment_tracking.manage"]), false);
assert.equal(draftState.hasPerm(["handover.manage"]), false);
assert.equal(draftState.hasPerm(["dashboard.view"]), false);
assert.equal(draftState.hasPerm(["project.manage", "project.view"]), false);
assert.equal(draftState.hasPerm(["drafting.manage"]), true);

// 2. Prefix mismatch must NOT leak unrelated permissions
assert.equal(hasConstructionPermission(["vehicle.location.update"], ["vehicle_tracking.manage"], false), false);
assert.equal(hasConstructionPermission(["project.view"], ["project.manage", "project.view"], false), true);
assert.equal(hasConstructionPermission(["execution.task.view"], ["execution.manage"], false), true);

// 3. Impersonating a role must NEVER bypass permissions
const impersonatedState = resolvePermissionState({
    is_impersonating: true,
    auth: {
        guard: "superadmin",
        user: { id: 1, is_super_admin: true },
        permissions: ["drafting.manage"],
    },
}, { variant: "super" });

assert.equal(impersonatedState.isSuperAdmin, false);
assert.equal(impersonatedState.hasPerm(["notification.view"]), false);

// 4. Unimpersonated SuperAdmin without restricted role retains full access
const superState = resolvePermissionState({
    auth: {
        guard: "superadmin",
        user: { id: 1, is_super_admin: true, roles: ["super_admin"] },
        active_role: { slug: "super_admin" },
        permissions: [],
    },
}, { variant: "super" });

assert.equal(superState.isSuperAdmin, true);
assert.equal(superState.hasPerm(["notification.view"]), true);
assert.equal(isRestrictedActiveRole({ auth: { active_role: { slug: "draft_person" } } }), true);

console.log("NAVBAR_PERMISSION_HELPER_ASSERTIONS_PASSED");
JS;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open('node --input-type=module', $descriptors, $pipes, base_path());
        $this->assertIsResource($process);

        fwrite($pipes[0], $nodeScript);
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, "Node helper test failed: {$stderr}\n{$stdout}");
        $this->assertStringContainsString('NAVBAR_PERMISSION_HELPER_ASSERTIONS_PASSED', $stdout);
    }

    public function test_sidebars_top_bars_mobile_menus_and_inner_construction_shell_gate_all_items_by_permission(): void
    {
        $memberSidebar = file_get_contents(resource_path('js/Pages/Member/Layouts/Sidebar.jsx'));
        $memberLayout = file_get_contents(resource_path('js/Pages/Member/Layouts/AuthenticatedLayout.jsx'));
        $adminSidebar = file_get_contents(resource_path('js/Pages/Admin/Layouts/Sidebar.jsx'));
        $adminLayout = file_get_contents(resource_path('js/Pages/Admin/Layouts/AuthenticatedLayout.jsx'));
        $superSidebar = file_get_contents(resource_path('js/Pages/SuperAdmin/Layouts/Sidebar.jsx'));
        $superLayout = file_get_contents(resource_path('js/Pages/SuperAdmin/Layouts/AuthenticatedLayout.jsx'));
        $shell = file_get_contents(resource_path('js/Pages/Construction/Components/ConstructionShell.jsx'));

        foreach ([
            $memberSidebar,
            $memberLayout,
            $adminSidebar,
            $adminLayout,
            $superSidebar,
            $superLayout,
            $shell,
        ] as $content) {
            $this->assertIsString($content);
            $this->assertStringContainsString('@/lib/constructionPermissions', $content);
            $this->assertStringContainsString('resolvePermissionState', $content);
        }

        // Member Notification Centre must require notification permissions
        $this->assertMatchesRegularExpression(
            '/label:\s*["\']Notification Centre["\'][\s\S]*?permissions:\s*\[\s*["\']notification\.manage["\']\s*,\s*["\']notification\.view["\']\s*\]/',
            $memberSidebar
        );

        // Mobile menus must filter construction items via hasPerm(...)
        $this->assertStringContainsString('hasPerm(["dashboard.view"])', $memberLayout);
        $this->assertStringContainsString('hasPerm(["project.manage", "project.view"])', $memberLayout);
        $this->assertStringContainsString('hasPerm(["notification.manage", "notification.view"])', $memberLayout);
        $this->assertStringContainsString('<MobileNav hasPerm={hasPerm} />', $adminLayout);
        $this->assertStringContainsString('hasPerm(["dashboard.view"])', $adminLayout);
        $this->assertStringContainsString('hasPerm(["dashboard.view"])', $superLayout);

        // ConstructionShell member Assigned Projects must require project.manage / project.view (not dashboard.view)
        $this->assertDoesNotMatchRegularExpression(
            '/label:\s*["\']Assigned Projects["\'][^\n]*dashboard\.view/',
            $shell
        );
    }

    public function test_member_notification_controller_accepts_admin_guard_members_and_superadmin_without_401(): void
    {
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('model')->nullable();
            $table->unsignedBigInteger('listing_id')->nullable();
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->string('priority')->nullable();
            $table->string('event_key')->nullable();
            $table->string('status')->default('unread');
            $table->timestamp('viewed_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Draft Member',
            'email' => 'draft@example.com',
            'status' => 1,
            'roles' => ['draft_person'],
        ]);

        // Logged in via /login (admin guard) as a Member
        Auth::guard('admin')->login($member);

        $controller = new class extends NotificationController {
            public function exposeContext(): array
            {
                return $this->resolveNotificationContext($this->notificationGuardPriority());
            }
        };

        $context = $controller->exposeContext();
        $this->assertSame('member', $context['model']);
        $this->assertSame($member->id, $context['user']->id);

        $response = $controller->index(Request::create('/member/notifications', 'GET'));
        $this->assertSame('Member/Notifications/Index', (function () use ($response) {
            $ref = new \ReflectionClass($response);
            $prop = $ref->getProperty('component');
            $prop->setAccessible(true);
            return $prop->getValue($response);
        })());

        Auth::guard('admin')->logout();

        // Also check SuperAdmin fallback
        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Super User',
            'email' => 'super@example.com',
            'status' => 1,
            'roles' => ['super_admin'],
        ]);

        Auth::guard('superadmin')->login($superAdmin);
        $superContext = $controller->exposeContext();
        $this->assertSame('superadmin', $superContext['model']);
        $this->assertSame($superAdmin->id, $superContext['user']->id);
        Auth::guard('superadmin')->logout();
    }
}
