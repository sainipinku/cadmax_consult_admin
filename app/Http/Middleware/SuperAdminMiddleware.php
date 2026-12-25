<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SuperAdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle($request, Closure $next)
    {
        if (
            Auth::guard('superadmin')->check() ||
            Auth::guard('admin')->check() ||
            session()->has('impersonator')
        ) {
            return $next($request);
        }

        if (Auth::guard('member')->check()) {
            $routeMiddleware = $request->route()?->gatherMiddleware() ?? [];
            $isPermissionGated = collect($routeMiddleware)->contains(
                fn ($m) => is_string($m) && (
                    str_starts_with($m, 'construction.permission:')
                    || $m === 'superadmin.role-management'
                    || $m === EnsureConstructionPermission::class
                    || $m === SuperAdminRoleManagementMiddleware::class
                )
            );
            if ($isPermissionGated) {
                return $next($request);
            }
        }

        return redirect()->route('login');
    }
}
