<?php

namespace App\Http\Middleware;

use App\Models\Project;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{

    
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var ConstructionAuthorizationService $constructionAuthorization */
        $constructionAuthorization = app(ConstructionAuthorizationService::class);

        $user = null;
        $guard = null;

        if ($request->session()->has('impersonator')) {
            if (Auth::guard('superadmin')->check()) {
                $user = Auth::guard('superadmin')->user();
                $guard = 'superadmin';
            } elseif (Auth::guard('admin')->check()) {
                $user = Auth::guard('admin')->user();
                $guard = 'admin';
            } elseif (Auth::guard('callingteam')->check()) {
                $user = Auth::guard('callingteam')->user();
                $guard = 'callingteam';
            } elseif (Auth::guard('member')->check()) {
                $user = Auth::guard('member')->user();
                $guard = 'member';
            }
        } else {
            if (Auth::guard('superadmin')->check()) {
                $user = Auth::guard('superadmin')->user();
                $guard = 'superadmin';
            } elseif (Auth::guard('admin')->check()) {
                $user = Auth::guard('admin')->user();
                $guard = 'admin';
            } elseif (Auth::guard('member')->check()) {
                $user = Auth::guard('member')->user();
                $guard = 'member';
            } elseif (Auth::guard('callingteam')->check()) {
                $user = Auth::guard('callingteam')->user();
                $guard = 'callingteam';
            }
        }

        $userAvailableRoles = [];
        $activeRole = null;
        $constructionPermissions = [];
        $genericPermissions = [];
        $mergedPermissions = [];

        if ($user) {
            if ($user instanceof \App\Models\Member) {
                $user->loadMissing(['employee', 'roleAssignments']);
                $slugs = $user->assigned_roles ?? [];
                $names = $user->assigned_role_names ?? [];

                for ($i = 0; $i < count($slugs); $i++) {
                    $userAvailableRoles[] = [
                        'id' => $slugs[$i],
                        'slug' => $slugs[$i],
                        'name' => $names[$i] ?? ucfirst(str_replace('_', ' ', $slugs[$i])),
                    ];
                }

                if (empty($userAvailableRoles)) {
                    $userAvailableRoles[] = ['id' => 'member', 'slug' => 'member', 'name' => 'Member'];
                }

                $sessionRole = $request->session()->get('active_role') ?? $request->query('role');
                if ($sessionRole) {
                    $found = collect($userAvailableRoles)->firstWhere('slug', strtolower($sessionRole));
                    $activeRole = $found ?? $userAvailableRoles[0];
                } else {
                    $activeRole = $userAvailableRoles[0];
                }
            } elseif ($user instanceof \App\Models\SuperAdmin) {
                $slugs = $user->roles ?? [];
                if (is_array($slugs) && !empty($slugs)) {
                    $cRolesCatalog = ReferenceCatalogCache::instance()->constructionRoles();
                    foreach ($slugs as $s) {
                        $normS = strtolower(trim((string) $s));
                        $cRole = $cRolesCatalog['by_slug'][$normS] ?? null;
                        if ($cRole === null) {
                            foreach (($cRolesCatalog['by_id'] ?? []) as $candidate) {
                                if (strcasecmp((string) ($candidate['name'] ?? ''), (string) $s) === 0) {
                                    $cRole = $candidate;
                                    break;
                                }
                            }
                        }
                        $userAvailableRoles[] = [
                            'id' => $s,
                            'slug' => $s,
                            'name' => $cRole['name'] ?? ucfirst(str_replace('_', ' ', (string) $s)),
                        ];
                    }
                }
                if (empty($userAvailableRoles)) {
                    $userAvailableRoles[] = ['id' => 'super_admin', 'slug' => 'super_admin', 'name' => 'Super Admin'];
                }

                $sessionRole = $request->session()->get('active_role') ?? $request->query('role');
                if ($sessionRole) {
                    $found = collect($userAvailableRoles)->firstWhere('slug', strtolower($sessionRole));
                    $activeRole = $found ?? $userAvailableRoles[0];
                } else {
                    $activeRole = $userAvailableRoles[0];
                }
            }

            if ($activeRole && !empty($activeRole['slug']) && $request->session()->get('active_role') !== $activeRole['slug']) {
                session(['active_role' => $activeRole['slug']]);
            }

            $constructionPermissions = $constructionAuthorization->permissionsFor($user);

            $isRestrictedRole = $activeRole && !in_array($activeRole['slug'] ?? '', ['super_admin', 'superadmin', 'crm_super_admin', 'project_owner', 'admin', 'project_admin']);
            if (!$isRestrictedRole && method_exists($user, 'getAllPermissions')) {
                $genericPermissions = $user->getAllPermissions()->pluck('name')->all();
            }

            $mergedPermissions = collect($genericPermissions)
                ->merge($constructionPermissions)
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (config('app.debug') && env('INERTIA_DEBUG_LOG', false)) {
                try {
                    \Illuminate\Support\Facades\Log::info('[HandleInertiaRequests Middleware Shared Data]', [
                        'user_id' => $user?->id,
                        'user_name' => $user?->name,
                        'guard' => $guard,
                        'is_impersonating' => !empty($request->session()->get('impersonator')),
                        'construction_permissions_count' => count($constructionPermissions),
                        'merged_permissions_count' => count($mergedPermissions),
                        'sample_permissions' => array_slice($mergedPermissions, 0, 10),
                    ]);
                } catch (\Throwable $e) {
                    // Fail-safe
                }
            }
        }

        // Resolve the current project from the route (e.g. project show page)
        // or from the ?project= query parameter.
        // Route model binding resolves the parameter to a Project instance,
        // so handle both model instances and raw IDs.
        $currentProject = null;
        $route = $request->route();
        $routeProjectParam = $route ? $route->parameter('project') : null;

        if ($routeProjectParam instanceof Project) {
            $currentProject = $routeProjectParam->loadMissing('client', 'company');
        } elseif ($routeProjectParam) {
            $currentProject = Project::with('client', 'company')
                ->find($routeProjectParam);
        }

        if ($currentProject === null && $request->query('project')) {
            $currentProject = Project::with('client', 'company')
                ->find($request->query('project'));
        }

        $impersonator = $request->session()->get('impersonator');
        $isImpersonating = !empty($impersonator);
        $companyName = null;
        if ($user instanceof \App\Models\SuperAdmin && (int) $user->id !== 1 && $user->company_id) {
            $companyName = ReferenceCatalogCache::instance()->companyNamesById()[(int) $user->company_id]
                ?? $user->company?->name;
        }

        $deleteApprovalRequestsMap = [];
        $pendingAssignedCadApprovals = [];

        if ($user) {
            try {
                if (class_exists(\App\Services\Construction\CadApprovalAssignmentService::class)) {
                    $pendingAssignedCadApprovals = app(\App\Services\Construction\CadApprovalAssignmentService::class)
                        ->pendingApprovalsForActor($user);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Pending CAD approvals share failed: ' . $e->getMessage());
                $pendingAssignedCadApprovals = [];
            }

            $deleteApprovalRequestsMap = ReferenceCatalogCache::instance()->deleteApprovalRequestsMap();
        }

        return array_merge(parent::share($request), [
            'seo' => function () use ($request) {
                $seo = $request->attributes->get('seo');
                if (!is_array($seo)) {
                    return null;
                }
                return [
                    'locale' => $seo['locale'] ?? 'en',
                    'title' => $seo['title'] ?? 'Track My Survey',
                    'description' => $seo['description'] ?? '',
                    'robots' => $seo['robots'] ?? 'index, follow',
                    'canonical' => $seo['canonical'] ?? '',
                    'alternates' => $seo['alternates'] ?? [],
                    'og_locale' => $seo['og_locale'] ?? 'en_US',
                    'og_locale_alternate' => $seo['og_locale_alternate'] ?? 'hi_IN',
                    'og_type' => $seo['og_type'] ?? 'website',
                    'og_image' => $seo['og_image'] ?? '',
                    'twitter_card' => $seo['twitter_card'] ?? 'summary_large_image',
                    'origin' => $seo['origin'] ?? '',
                    'site_name' => $seo['site_name'] ?? 'Track My Survey',
                ];
            },
            'messages' => flash()->render('array'),
            'delete_approval_requests' => $deleteApprovalRequestsMap,
            'pending_assigned_cad_approvals' => $pendingAssignedCadApprovals,
            'available_roles' => $userAvailableRoles,
            'google_maps_api_key' => (string) (config('services.google.maps_api_key') ?: env('GOOGLE_MAPS_API_KEY') ?: env('VITE_GOOGLE_MAPS_API_KEY') ?: ''),
            'mapbox_token' => (string) (config('services.mapbox.token') ?: env('MAPBOX_TOKEN') ?: env('VITE_MAPBOX_TOKEN') ?: ''),
            'openrouteservice_api_key' => (string) (config('services.openrouteservice.api_key') ?: env('OPENROUTESERVICE_API_KEY') ?: env('VITE_OPENROUTESERVICE_API_KEY') ?: ''),
            'carto_api_key' => (string) (config('services.carto.api_key') ?: env('CARTO_API_KEY') ?: env('VITE_CARTO_API_KEY') ?: ''),

            'auth' => [
                'user' => $user,
                'guard' => $guard,
                'company_name' => $companyName,
                'permissions' => $mergedPermissions,
                'construction_permissions' => $constructionPermissions,
                'is_impersonating' => $isImpersonating,
                'impersonator' => $impersonator,
                'available_roles' => $userAvailableRoles,
                'active_role' => $activeRole,
            ],
            'is_impersonating' => $isImpersonating,
            'impersonator' => $impersonator,
            'current_project' => $currentProject
                ? [
                    'id' => $currentProject->id,
                    'name' => $currentProject->name,
                    'project_code' => $currentProject->project_code,
                    'status' => $currentProject->status,
                    'current_stage' => $currentProject->current_stage,
                    'client' => $currentProject->client?->name,
                    'company' => $currentProject->company?->name,
                ]
                : null,
            'flash' => [
                'success' => $request->session()->get('success'),
                'account_deactivated' => $request->session()->get('account_deactivated'),
                // 'error' => $request->session()->get('errors')
                //     ? null
                //     : $request->session()->get('error'),
                // 'warning' => $request->session()->get('warning'),
                // 'info' => $request->session()->get('info'),
            ],

            // 'errors' => $request->session()->get('errors')
            //     ? $request->session()->get('errors')->getBag('default')->getMessages()
            //     : (object)[],
        ]);
    }
}
