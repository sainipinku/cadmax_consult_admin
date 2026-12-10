<?php

namespace Tests\Unit\Auth;

use App\Models\Member;
use App\Services\Auth\MemberRoleRedirectResolver;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DraftPersonLoginDashboardRedirectUnitTest extends TestCase
{
    public function test_resolver_routes_draft_person_to_member_role_dashboard_and_respects_primary_role_priority(): void
    {
        $this->assertTrue(class_exists(MemberRoleRedirectResolver::class), 'MemberRoleRedirectResolver service must exist.');

        $resolver = app(MemberRoleRedirectResolver::class);

        // 1. Draft Man (slug: draft_person) goes directly to member assigned projects page
        $draftMember = new Member([
            'name' => 'Draft User',
            'slug' => 'draft-user',
            'roles' => [5],
        ]);
        $draftMember->setAttribute('assigned_roles', ['draft_person']);

        $draftResult = $resolver->resolveForMember($draftMember, 5);
        $this->assertSame('draft_person', $draftResult['active_role']);
        $this->assertSame(
            route('member.construction.projects.index'),
            $draftResult['url']
        );
        $this->assertStringNotContainsString('/super/construction/drafting', $draftResult['url']);
        $this->assertStringNotContainsString('/member/construction/dashboard', $draftResult['url']);

        // 2. Alias 'draft_man' also maps cleanly to member assigned projects page
        $draftAliasMember = new Member([
            'name' => 'Draft Alias',
            'slug' => 'draft-alias',
            'roles' => [5],
        ]);
        $draftAliasMember->setAttribute('assigned_roles', ['draft_man']);

        $aliasResult = $resolver->resolveForMember($draftAliasMember, 5);
        $this->assertSame('draft_person', $aliasResult['active_role']);
        $this->assertSame(
            route('member.construction.projects.index'),
            $aliasResult['url']
        );

        // 3. Admin + Draft Person respects Admin priority instead of hijacking to drafting
        $adminDraftMember = new Member([
            'name' => 'Admin Draft',
            'slug' => 'admin-draft',
            'roles' => [9, 5],
        ]);
        $adminDraftMember->setAttribute('assigned_roles', ['admin', 'draft_person']);

        $adminResult = $resolver->resolveForMember($adminDraftMember, 9);
        $this->assertSame(route('admin.dashboard'), $adminResult['url']);

        // 4. Primary non-draft role (Surveyor listed first) is not overridden by secondary draft_person role
        $surveyorFirstMember = new Member([
            'name' => 'Surveyor Primary',
            'slug' => 'surveyor-primary',
            'roles' => [4, 5],
        ]);
        $surveyorFirstMember->setAttribute('assigned_roles', ['surveyor', 'draft_person']);

        $surveyorResult = $resolver->resolveForMember($surveyorFirstMember, 4);
        $this->assertSame('surveyor', $surveyorResult['active_role']);
        $this->assertSame(
            route('member.construction.dashboard', ['role' => 'surveyor']),
            $surveyorResult['url']
        );
    }

    public function test_auth_controllers_and_middleware_never_redirect_draft_person_to_drafting_workspace(): void
    {
        $adminAuth = file_get_contents(app_path('Http/Controllers/SuperAdmin/AdminAuthController.php'));
        $homeCtrl = file_get_contents(app_path('Http/Controllers/HomeController.php'));
        $redirectMiddleware = file_get_contents(app_path('Http/Middleware/RedirectIfAuthenticated.php'));

        $emulationCtrl = file_get_contents(app_path('Http/Controllers/EmulationController.php'));
        $emulationSvc = file_get_contents(app_path('Services/EmulationService.php'));
        $memberCtrl = file_get_contents(app_path('Http/Controllers/Member/ConstructionController.php'));

        $this->assertStringNotContainsString(
            "route('super.construction.drafting.index')",
            $adminAuth,
            'AdminAuthController must never redirect Draft Person logins directly to /super/construction/drafting.'
        );
        $this->assertStringContainsString("route('member.construction.projects.index')", $adminAuth);
        $this->assertStringContainsString("route('member.construction.projects.index')", $emulationCtrl);
        $this->assertStringContainsString("route('member.construction.projects.index')", $emulationSvc);
        $this->assertStringContainsString('resolveSafeWebContext', $memberCtrl);
        $this->assertStringContainsString('MemberRoleRedirectResolver', $adminAuth);
        $this->assertStringContainsString('MemberRoleRedirectResolver', $homeCtrl);
        $this->assertStringContainsString('MemberRoleRedirectResolver', $redirectMiddleware);
    }
}
