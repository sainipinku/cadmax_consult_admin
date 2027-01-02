<?php

namespace App\Http\Middleware;

use App\Services\Auth\AccountActiveStatusService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces that any already-authenticated web session or Sanctum API token
 * belongs to an active account (and, for project-scoped members, retains at least
 * one active project assignment). Immediately invalidates deactivated sessions/tokens
 * and returns a structured `force_logout` signal for the frontend popup.
 */
class EnsureAccountIsActive
{
    public function __construct(
        protected AccountActiveStatusService $statusService
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Let SuperAdmin impersonation sessions continue without locking out the impersonator
        if ($request->hasSession() && $request->session()->has('impersonator')) {
            return $next($request);
        }

        // 1. Check Sanctum / API authenticated user first on API requests
        if ($request->is('api/*')) {
            $apiUser = Auth::guard('sanctum')->user() ?? $request->user();
            if ($apiUser) {
                $evaluation = $this->statusService->evaluate($apiUser);
                if (! $evaluation['active']) {
                    if (method_exists($apiUser, 'currentAccessToken') && $apiUser->currentAccessToken()) {
                        $apiUser->currentAccessToken()->delete();
                    } elseif (method_exists($apiUser, 'tokens')) {
                        $apiUser->tokens()->delete();
                    }

                    return response()->json([
                        'success' => false,
                        'force_logout' => true,
                        'error_code' => $evaluation['code'] ?? AccountActiveStatusService::CODE_DEACTIVATED,
                        'message' => $evaluation['reason'] ?? 'Your account has been deactivated.',
                        'redirect_to' => $this->statusService->loginUrlForGuard(null),
                    ], 401);
                }
            }

            return $next($request);
        }

        // 2. Check web session guards (superadmin, admin, member, callingteam, web)
        ['guard' => $guard, 'user' => $user] = $this->statusService->resolveAuthenticatedWebActor($request);

        if (! $user) {
            return $next($request);
        }

        $evaluation = $this->statusService->evaluate($user);
        if ($evaluation['active']) {
            return $next($request);
        }

        $redirectTo = $this->statusService->loginUrlForGuard($guard);
        $message = $evaluation['reason'] ?? 'Your account has been deactivated. Please contact your administrator.';
        $code = $evaluation['code'] ?? AccountActiveStatusService::CODE_DEACTIVATED;

        $this->statusService->forceLogoutWebSession($request);

        // Return structured JSON for AJAX / fetch / axios / heartbeat requests
        // Note: Inertia requests set X-Inertia header; handle those with flash redirect OR 401 JSON
        if (($request->expectsJson() || $request->ajax()) && ! $request->header('X-Inertia')) {
            return response()->json([
                'success' => false,
                'authenticated' => false,
                'active' => false,
                'force_logout' => true,
                'error_code' => $code,
                'message' => $message,
                'redirect_to' => $redirectTo,
            ], 401);
        }

        return redirect($redirectTo)->with([
            'error' => $message,
            'account_deactivated' => [
                'code' => $code,
                'message' => $message,
            ],
        ]);
    }
}
