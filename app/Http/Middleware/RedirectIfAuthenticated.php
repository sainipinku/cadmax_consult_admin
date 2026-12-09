<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Services\Auth\MemberRoleRedirectResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string[] ...$guards
     * @return mixed
     */
    public function handle(Request $request, Closure $next, ...$guards)
    {
        $guards = empty($guards) ? [null] : $guards;
        $resolver = app(MemberRoleRedirectResolver::class);

        foreach ($guards as $guard) {
            if (Auth::guard($guard)->check()) {
                switch ($guard) {
                    case 'superadmin':
                        return redirect()->route('super.dashboard');
                    case 'admin':
                        $adminUser = Auth::guard('admin')->user();
                        if ($adminUser instanceof Member) {
                            $target = $resolver->resolveForMember(
                                $adminUser,
                                null,
                                session('active_role'),
                                'admin.dashboard',
                                treatRoleThreeAsProjectAdmin: true
                            );
                            return redirect($target['url']);
                        }
                        return redirect()->route('admin.dashboard');
                    case 'member':
                        $user = Auth::guard('member')->user();
                        if ($user instanceof Member) {
                            $target = $resolver->resolveForMember(
                                $user,
                                null,
                                session('active_role'),
                                'member.dashboard',
                                treatRoleThreeAsProjectAdmin: false
                            );
                            return redirect($target['url']);
                        }
                        return redirect()->route('member.dashboard');
                    case 'callingteam':
                        return redirect()->route('callingteam.dashboard');
                    default:
                        return redirect('/dashboard');
                }
            }
        }

        return $next($request);
    }
}
