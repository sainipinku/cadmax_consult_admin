<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use App\Models\SuperAdmin;
use App\Models\Member;
use App\Models\ActivityLog;
use App\Enums\ActionTypeEnum;
use App\Services\Auth\AccountActiveStatusService;
use App\Services\Auth\MemberRoleRedirectResolver;
class AdminAuthController extends Controller
{
    /**
     * Lightweight real-time session heartbeat polled by authenticated layouts.
     * Note: Deactivated sessions are intercepted by EnsureAccountIsActive with 401 + force_logout.
     */
    public function sessionStatus(Request $request, AccountActiveStatusService $statusService)
    {
        ['guard' => $guard, 'user' => $user] = $statusService->resolveAuthenticatedWebActor($request);

        if (! $user) {
            return response()->json([
                'authenticated' => false,
                'active' => false,
                'force_logout' => false,
            ]);
        }

        if ($request->hasSession() && $request->session()->has('impersonator')) {
            return response()->json([
                'authenticated' => true,
                'active' => true,
                'guard' => $guard,
            ]);
        }

        $evaluation = $statusService->evaluate($user);
        if (! $evaluation['active']) {
            $redirectTo = $statusService->loginUrlForGuard($guard);
            $statusService->forceLogoutWebSession($request);

            return response()->json([
                'authenticated' => false,
                'active' => false,
                'force_logout' => true,
                'error_code' => $evaluation['code'],
                'message' => $evaluation['reason'],
                'redirect_to' => $redirectTo,
            ], 401);
        }

        return response()->json([
            'authenticated' => true,
            'active' => true,
            'guard' => $guard,
        ]);
    }

    /**
     * @return mixed
     */
    public function login()
    {
        $statusService = app(AccountActiveStatusService::class);
        if (Auth::guard('superadmin')->check()) {
            $sa = Auth::guard('superadmin')->user();
            if ($statusService->evaluate($sa)['active']) {
                return redirect()->route('super.dashboard');
            }
            $statusService->forceLogoutWebSession(request());
        }
        if (Auth::guard('admin')->check()) {
            $user = Auth::guard('admin')->user();
            if (! $statusService->evaluate($user)['active']) {
                $statusService->forceLogoutWebSession(request());
            } else {
                if ($user instanceof Member) {
                    $target = app(MemberRoleRedirectResolver::class)->resolveForMember(
                        $user,
                        null,
                        session('active_role'),
                        'admin.dashboard',
                        treatRoleThreeAsProjectAdmin: true
                    );
                    return redirect($target['url']);
                }
                return redirect()->route('admin.dashboard');
            }
        }
        if (Auth::guard('member')->check()) {
            $user = Auth::guard('member')->user();
            if (! $statusService->evaluate($user)['active']) {
                $statusService->forceLogoutWebSession(request());
            } else {
                if ($user instanceof Member) {
                    $target = app(MemberRoleRedirectResolver::class)->resolveForMember(
                        $user,
                        null,
                        session('active_role'),
                        'member.dashboard',
                        treatRoleThreeAsProjectAdmin: false
                    );
                    return redirect($target['url']);
                }
                return redirect()->route('member.dashboard');
            }
        }
        if (Auth::guard('callingteam')->check()) {
            $user = Auth::guard('callingteam')->user();
            if ($statusService->evaluate($user)['active']) {
                return redirect()->route('callingteam.dashboard');
            }
            $statusService->forceLogoutWebSession(request());
        }

        return Inertia::render('SuperAdmin/Auth/Login');
    }


    public function forgotPassword(Request $request){
                return Inertia::render('Auth/SuperForgetPassword', []);
    }



    /**
     * Super Amdin Login
     * @param Request $request
     * @return mixed
     */

    public function verify(Request $request)
    {
        $request->validate([
            'identifier' => 'required|string',
            'password' => 'required|string',
            'remember' => 'sometimes|boolean',
        ]);

        $statusService = app(AccountActiveStatusService::class);
        $field = $this->determineLoginField($request->identifier);

        $superAdmin = SuperAdmin::where($field, $request->identifier)->first();
        if ($superAdmin) {
            $saStatus = $statusService->evaluate($superAdmin);
            if (! $saStatus['active']) {
                return back()->withErrors([
                    'login' => $saStatus['reason'],
                ]);
            }

            if (Auth::guard('superadmin')->attempt([
                $field => $request->identifier,
                'password' => $request->password,
                'status' => 1,
            ], (bool)$request->remember)) {
                $request->session()->regenerate();
                return redirect()->route('super.dashboard');
            }

            return back()->withErrors([
                'login' => 'The provided credentials do not match our records.',
            ]);
        }

        $member = Member::where($field, $request->identifier)->first();
        if (!$member) {
            return back()->withErrors([
                'login' => 'The provided credentials do not match our records.',
            ]);
        }

        $memberStatus = $statusService->evaluate($member);
        if (! $memberStatus['active']) {
            return back()->withErrors([
                'login' => $memberStatus['reason'],
            ]);
        }

        if ($member->is_calling_team) {
            return back()->withErrors([
                'login' => 'Use the calling team login portal to access your account.',
            ]);
        }

        $guard = $this->determineGuardFromRoles(is_array($member->roles) ? $member->roles : []);

        if (!Auth::guard($guard)->attempt([
            $field => $request->identifier,
            'password' => $request->password,
            'status' => 1,
        ], (bool)$request->remember)) {
            return back()->withErrors([
                'login' => 'The provided credentials do not match our records.',
            ]);
        }

        $authenticatedUser = Auth::guard($guard)->user();
        $request->session()->regenerate();

        if ($authenticatedUser) {
            ActivityLog::create([
                'user_id'     => $authenticatedUser->id,
                'user_role'   => $authenticatedUser->user_role ?? 'doer',
                'action_type' => ActionTypeEnum::LOGIN,
                'description' => 'User logged in via ' . $guard . ' guard',
                'ip_address'  => $request->ip(),
                'user_agent'  => $request->userAgent(),
                'action_time' => now(),
            ]);
        }

        $roleId = $this->getFirstValidRoleId($authenticatedUser);
        if (!$roleId) {
            Auth::guard($guard)->logout();
            return redirect()->route('login')->withErrors([
                'login' => 'You do not have access to any valid roles',
            ]);
        }

        session(['current_role' => $roleId]);

        if ($authenticatedUser instanceof Member) {
            $resolved = app(MemberRoleRedirectResolver::class)->resolveForMember(
                $authenticatedUser,
                (int) $roleId,
                null,
                'super.construction.dashboard',
                treatRoleThreeAsProjectAdmin: true
            );

            if (!empty($resolved['active_role'])) {
                session(['active_role' => $resolved['active_role']]);
            }

            return redirect($resolved['url']);
        }

        $seniorSurveyRoleId = \App\Models\Role::where('slug', 'senior_survey_men')->value('id');
        if ($seniorSurveyRoleId && (int) $roleId === (int) $seniorSurveyRoleId) {
            return redirect()->route('admin.dashboard');
        }

        return match ((int) $roleId) {
            9, 3 => redirect()->route('admin.dashboard'),
            5 => redirect()->route('member.construction.projects.index'),
            1 => redirect()->route('super.construction.dashboard'),
            default => redirect()->intended('/'),
        };
    }

    protected function determineGuardFromRoles(array $roles): string
    {
        if (in_array(9, $roles) || in_array('admin', $roles) || in_array(3, $roles) || in_array('project_admin', $roles) || in_array(1, $roles) || in_array('member', $roles)) {
            return 'admin';
        }
        return 'admin';
    }

    protected function getFirstValidRoleId($user): ?int
    {
        if (!$user) {
            return null;
        }

        $roles = is_array($user->roles) ? $user->roles : [];

        if (in_array(9, $roles) || in_array('admin', $roles)) {
            return 9;
        }
        if (in_array(3, $roles) || in_array('project_admin', $roles)) {
            return 3;
        }
        if (in_array('senior_survey_men', $roles, true)) {
            return (int) (\App\Models\Role::where('slug', 'senior_survey_men')->value('id') ?: 3);
        }
        $seniorSurveyRoleId = \App\Models\Role::where('slug', 'senior_survey_men')->value('id');
        if ($seniorSurveyRoleId && in_array((int) $seniorSurveyRoleId, array_map('intval', array_filter($roles, 'is_numeric')), true)) {
            return (int) $seniorSurveyRoleId;
        }
        if (in_array(5, $roles) || in_array('draft_person', $roles)) {
            return 5;
        }
        if (in_array(1, $roles) || in_array('member', $roles)) {
            return 1;
        }
        if (!empty($roles)) {
            return (int) $roles[0];
        }

        return 1;
    }

    protected function determineLoginField($login): string
    {
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return 'email';
        }
        if (is_numeric($login)) {
            return 'phone';
        }
        return 'username';
    }
}
