<?php

namespace App\Services\Auth;

use App\Models\Member;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AccountActiveStatusService
{
    public const CODE_DEACTIVATED = 'ACCOUNT_DEACTIVATED';
    public const CODE_REJECTED = 'ACCOUNT_REJECTED';
    public const CODE_PROJECT_ACCESS_DEACTIVATED = 'PROJECT_ACCESS_DEACTIVATED';

    private static ?bool $hasProjectTeamTable = null;

    /**
     * Evaluate whether the given authenticated account is currently allowed to log in
     * and retain an active session/token.
     *
     * @return array{active: bool, code: ?string, reason: ?string}
     */
    public function evaluate(?Authenticatable $user): array
    {
        if (! $user) {
            return [
                'active' => false,
                'code' => self::CODE_DEACTIVATED,
                'reason' => 'Your session is no longer active. Please sign in again.',
            ];
        }

        if ($user instanceof SuperAdmin) {
            if ((int) ($user->status ?? 0) !== 1) {
                return [
                    'active' => false,
                    'code' => self::CODE_DEACTIVATED,
                    'reason' => 'Your Super Admin account has been deactivated. Please contact your administrator.',
                ];
            }

            return ['active' => true, 'code' => null, 'reason' => null];
        }

        if ($user instanceof Member) {
            $status = (int) ($user->status ?? 0);

            if ($status === Member::STATUS_REJECTED) {
                $remark = trim((string) ($user->approval_remark ?? ''));
                return [
                    'active' => false,
                    'code' => self::CODE_REJECTED,
                    'reason' => 'Your account registration was rejected.'
                        . ($remark !== '' ? " Reason: {$remark}" : ' Please contact your administrator.'),
                ];
            }

            if ($status !== Member::STATUS_ACTIVE) {
                return [
                    'active' => false,
                    'code' => self::CODE_DEACTIVATED,
                    'reason' => 'Your account has been deactivated. Please contact your administrator to reactivate access.',
                ];
            }

            if ($this->allProjectAssignmentsDeactivated($user)) {
                return [
                    'active' => false,
                    'code' => self::CODE_PROJECT_ACCESS_DEACTIVATED,
                    'reason' => 'Your project team access has been deactivated. Please contact your project administrator.',
                ];
            }

            return ['active' => true, 'code' => null, 'reason' => null];
        }

        // Generic User model (web guard) if it exposes a status column
        if (isset($user->status)) {
            $rawStatus = $user->status;
            $isInactive = is_numeric($rawStatus)
                ? ((int) $rawStatus !== 1)
                : in_array(strtolower((string) $rawStatus), ['inactive', 'deactivated', 'disabled', 'suspended', 'rejected'], true);

            if ($isInactive) {
                return [
                    'active' => false,
                    'code' => self::CODE_DEACTIVATED,
                    'reason' => 'Your account has been deactivated. Please contact your administrator.',
                ];
            }
        }

        return ['active' => true, 'code' => null, 'reason' => null];
    }

    /**
     * Returns true when a non-company-admin member has at least one project team
     * assignment record and every single one of those assignments is inactive.
     */
    public function allProjectAssignmentsDeactivated(Member $member): bool
    {
        if ($member->is_calling_team || $member->isSuperAdmin() || $this->isCompanyWideAdmin($member)) {
            return false;
        }

        if (! $this->projectTeamTableExists()) {
            return false;
        }

        $stats = ProjectTeamMember::query()
            ->where('member_id', $member->id)
            ->selectRaw("COUNT(*) as total_count, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count")
            ->first();

        $total = (int) ($stats->total_count ?? 0);
        $active = (int) ($stats->active_count ?? 0);

        return $total > 0 && $active === 0;
    }

    /**
     * Determine whether a member holds a company-wide Admin role (role ID 9 / 'admin' / 'super_admin')
     * that is independent of individual project team memberships.
     */
    protected function isCompanyWideAdmin(Member $member): bool
    {
        $rawRoles = $member->getRawOriginal('roles');
        $decoded = is_string($rawRoles) ? json_decode($rawRoles, true) : (is_array($member->roles) ? $member->roles : []);
        if (! is_array($decoded)) {
            return false;
        }

        foreach ($decoded as $role) {
            if (is_numeric($role) && in_array((int) $role, [2, 9], true)) {
                return true;
            }
            if (is_string($role) && in_array(strtolower(trim($role)), ['admin', 'super_admin', 'superadmin'], true)) {
                return true;
            }
        }

        return false;
    }

    protected function projectTeamTableExists(): bool
    {
        if (self::$hasProjectTeamTable === null) {
            self::$hasProjectTeamTable = Schema::hasTable('construction_project_team_members');
        }

        return self::$hasProjectTeamTable;
    }

    /**
     * Resolve the currently authenticated user and guard for a web/session request.
     *
     * @return array{guard: ?string, user: ?Authenticatable}
     */
    public function resolveAuthenticatedWebActor(Request $request): array
    {
        $guards = ['superadmin', 'admin', 'member', 'callingteam', 'web'];

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                return [
                    'guard' => $guard,
                    'user' => Auth::guard($guard)->user(),
                ];
            }
        }

        return ['guard' => null, 'user' => null];
    }

    /**
     * Resolve the target login URL for the given guard.
     */
    public function loginUrlForGuard(?string $guard): string
    {
        if ($guard === 'callingteam' && \Illuminate\Support\Facades\Route::has('callingteam.login')) {
            return route('callingteam.login');
        }

        if (\Illuminate\Support\Facades\Route::has('login')) {
            return route('login');
        }

        return '/login';
    }

    /**
     * Immediately log out all web session guards and invalidate the session.
     */
    public function forceLogoutWebSession(Request $request): void
    {
        foreach (['superadmin', 'admin', 'member', 'callingteam', 'web'] as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::guard($guard)->logout();
            }
        }

        if ($request->hasSession()) {
            $request->session()->forget(['impersonator', 'active_role', 'current_role']);
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Revoke all active Sanctum API tokens for a deactivated member.
     */
    public function revokeMemberApiTokens(Member $member): void
    {
        try {
            if (method_exists($member, 'tokens')) {
                $member->tokens()->delete();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Reset cached schema inspection state (helpful in tests).
     */
    public static function resetSchemaCache(): void
    {
        self::$hasProjectTeamTable = null;
    }
}
