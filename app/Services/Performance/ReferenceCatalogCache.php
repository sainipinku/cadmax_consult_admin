<?php

namespace App\Services\Performance;

use App\Models\ActionApprovalRequest;
use App\Models\ConstructionRole;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Role;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Request-scoped + Redis-backed catalog and versioned invalidation cache for hot lookup tables.
 */
class ReferenceCatalogCache
{
    public const TTL_SECONDS = 3600;

    private const KEY_DEPARTMENTS = 'perf:ref:departments:v1';
    private const KEY_DESIGNATIONS = 'perf:ref:designations:v1';
    private const KEY_SYSTEM_ROLES = 'perf:ref:system_roles:v1';
    private const KEY_CONSTRUCTION_ROLES = 'perf:ref:construction_roles:v1';
    private const KEY_DELETE_APPROVALS = 'perf:ref:delete_approvals:v1';
    private const KEY_COMPANY_NAMES = 'perf:ref:company_names:v1';
    private const KEY_PUBLIC_BASE_URL = null;

    private const VER_KEY_AUTH_GLOBAL = 'perf:ver:auth_global';
    private const VER_KEY_DASHBOARD = 'perf:ver:construction_dashboard';
    private const VER_KEY_PUBLIC_JOBS = 'perf:ver:public_jobs';
    private const VER_KEY_PUBLIC_COMPANIES = 'perf:ver:public_companies';
    private const VER_KEY_AUDIT_FILTERS = 'perf:ver:audit_filters';
    private const VER_KEY_GPS = 'perf:ver:gps';

    /**
     * Request-scoped in-memory cache keyed by logical slot.
     *
     * @var array<string, mixed>
     */
    private array $local = [];

    public static function instance(): self
    {
        return app(self::class);
    }

    /**
     * Map of department ID => name.
     *
     * @return array<int, string>
     */
    public function departmentsById(): array
    {
        return $this->rememberLocalAndStore('departments', self::KEY_DEPARTMENTS, function (): array {
            try {
                return Department::query()
                    ->pluck('name', 'id')
                    ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public function departmentNameById(int $id): ?string
    {
        return $this->departmentsById()[$id] ?? null;
    }

    /**
     * Map of designation ID => name.
     *
     * @return array<int, string>
     */
    public function designationsById(): array
    {
        return $this->rememberLocalAndStore('designations', self::KEY_DESIGNATIONS, function (): array {
            try {
                return Designation::query()
                    ->pluck('name', 'id')
                    ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public function designationNameById(int $id): ?string
    {
        return $this->designationsById()[$id] ?? null;
    }

    /**
     * Cached legacy system roles catalog indexed by ID and normalized slug.
     *
     * @return array{
     *     by_id: array<int, array{id: int, name: string, slug: string}>,
     *     id_by_slug: array<string, int>,
     *     super_admin_ids: array<int, int>,
     *     admin_only_ids: array<int, int>,
     *     all_admin_ids: array<int, int>
     * }
     */
    public function systemRoles(): array
    {
        return $this->rememberLocalAndStore('system_roles', self::KEY_SYSTEM_ROLES, function (): array {
            $byId = [];
            $idBySlug = [];
            $superIds = [];
            $adminOnlyIds = [];
            $otherIds = [];

            $superSlugs = ['super_admin', 'superadmin'];
            $adminOnlySlugs = ['admin', 'project_admin', 'project-admin', 'senior_survey_men', 'senior-survey-men'];
            $allAdminSlugs = array_merge($superSlugs, $adminOnlySlugs);

            try {
                $rows = Role::query()->get(['id', 'name', 'slug']);
                foreach ($rows as $row) {
                    $id = (int) $row->id;
                    $slug = trim((string) $row->slug);
                    $normSlug = strtolower($slug);

                    $byId[$id] = [
                        'id' => $id,
                        'name' => (string) $row->name,
                        'slug' => $slug,
                    ];
                    if ($normSlug !== '' && !isset($idBySlug[$normSlug])) {
                        $idBySlug[$normSlug] = $id;
                    }

                    if (in_array($normSlug, $superSlugs, true)) {
                        $superIds[] = $id;
                    } elseif (in_array($normSlug, $adminOnlySlugs, true)) {
                        $adminOnlyIds[] = $id;
                    } else {
                        $otherIds[] = $id;
                    }
                }
            } catch (\Throwable) {
                // Keep empty catalog when tables are unavailable
            }

            $superAdminRoleIds = array_values(array_unique(array_merge($superIds, array_diff([2], $otherIds, $adminOnlyIds))));
            $adminOnlyRoleIds = array_values(array_unique(array_merge($adminOnlyIds, array_diff([3, 9], $otherIds, $superIds))));
            $allAdminRoleIds = array_values(array_unique(array_merge(
                $superIds,
                $adminOnlyIds,
                array_diff([2, 3, 9], $otherIds)
            )));

            // Include fallback matching in case DB uses underscore vs hyphen
            if (!isset($idBySlug['super_admin']) && isset($idBySlug['superadmin'])) {
                $idBySlug['super_admin'] = $idBySlug['superadmin'];
            }
            if (!isset($idBySlug['project_admin']) && isset($idBySlug['project-admin'])) {
                $idBySlug['project_admin'] = $idBySlug['project-admin'];
            }
            if (!empty($allAdminSlugs)) {
                // Keep compact metadata for instant role checks without querying roles table per Member
            }

            return [
                'by_id' => $byId,
                'id_by_slug' => $idBySlug,
                'super_admin_ids' => $superAdminRoleIds,
                'admin_only_ids' => $adminOnlyRoleIds,
                'all_admin_ids' => $allAdminRoleIds,
            ];
        });
    }

    /**
     * Cached construction roles catalog keyed by ID and lowercase slug.
     *
     * @return array{
     *     by_id: array<int, array{id: int, name: string, slug: string, status: string, company_id: ?int, is_system_role: bool}>,
     *     by_slug: array<string, array{id: int, name: string, slug: string, status: string, company_id: ?int, is_system_role: bool}>,
     *     driver_ids: array<int, int>
     * }
     */
    public function constructionRoles(): array
    {
        return $this->rememberLocalAndStore('construction_roles', self::KEY_CONSTRUCTION_ROLES, function (): array {
            $byId = [];
            $bySlug = [];
            $driverIds = [];

            try {
                $rows = ConstructionRole::query()->get([
                    'id',
                    'name',
                    'slug',
                    'status',
                    'company_id',
                    'is_system_role',
                ]);

                foreach ($rows as $row) {
                    $id = (int) $row->id;
                    $slug = (string) ($row->slug ?? '');
                    $normSlug = strtolower(trim($slug));
                    $name = (string) ($row->name ?? '');

                    $entry = [
                        'id' => $id,
                        'name' => $name,
                        'slug' => $slug,
                        'status' => (string) ($row->status ?? ''),
                        'company_id' => $row->company_id ? (int) $row->company_id : null,
                        'is_system_role' => (bool) $row->is_system_role,
                    ];

                    $byId[$id] = $entry;
                    if ($normSlug !== '' && (!isset($bySlug[$normSlug]) || $entry['company_id'] === null)) {
                        $bySlug[$normSlug] = $entry;
                    }
                    if (
                        in_array($normSlug, ['vehicle_driver', 'driver', 'vehicle driver'], true)
                        || str_contains(strtolower($name), 'driver')
                    ) {
                        $driverIds[] = $id;
                    }
                }
            } catch (\Throwable) {
                // Keep empty catalog when tables are unavailable
            }

            return [
                'by_id' => $byId,
                'by_slug' => $bySlug,
                'driver_ids' => array_values(array_unique($driverIds)),
            ];
        });
    }

    /**
     * Active (pending/approved) delete approval request lookup shared by Inertia.
     *
     * @return array<string, array{id: int, uuid: ?string, status: int}>
     */
    public function deleteApprovalRequestsMap(): array
    {
        return $this->rememberLocalAndStore('delete_approvals', self::KEY_DELETE_APPROVALS, function (): array {
            $map = [];
            try {
                $rows = ActionApprovalRequest::query()
                    ->where('action', 'delete')
                    ->whereIn('status', [
                        ActionApprovalRequest::STATUS_PENDING,
                        ActionApprovalRequest::STATUS_APPROVED,
                    ])
                    ->orderBy('id')
                    ->get(['id', 'uuid', 'resource_type', 'resource_id', 'status']);

                foreach ($rows as $row) {
                    $resType = strtolower((string) $row->resource_type);
                    $resId = (string) $row->resource_id;
                    $map["{$resType}_{$resId}"] = [
                        'id' => (int) $row->id,
                        'uuid' => $row->uuid,
                        'status' => (int) $row->status,
                    ];
                }
            } catch (\Throwable) {
                // Keep empty map on bootstrap/missing table
            }

            return $map;
        }, 300);
    }

    /**
     * Map of company ID => company name for fast middleware/header attribution.
     *
     * @return array<int, string>
     */
    public function companyNamesById(): array
    {
        return $this->rememberLocalAndStore('company_names', self::KEY_COMPANY_NAMES, function (): array {
            try {
                return \App\Models\Company::query()
                    ->pluck('name', 'id')
                    ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
                    ->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public static function forgetCompanyNames(): void
    {
        self::forgetKeyAndLocal('company_names', self::KEY_COMPANY_NAMES);
    }

    public function publicBaseUrl(): string
    {
        if (isset($this->local['public_base_url'])) {
            return $this->local['public_base_url'];
        }

        $base = config('app.url');
        if (empty($base) || $base === 'http://localhost' || $base === 'http://localhost/' || $base === 'https://localhost') {
            $envVal = env('APP_URL');
            if (!empty($envVal)) {
                $base = $envVal;
            }
        }

        if (empty($base) || str_contains((string) $base, 'localhost') || str_contains((string) $base, '127.0.0.1')) {
            try {
                if (function_exists('request') && request() && request()->getHttpHost()) {
                    $host = request()->getHttpHost();
                    if (!str_contains($host, 'localhost') && !str_contains($host, '127.0.0.1')) {
                        $base = request()->getSchemeAndHttpHost();
                    }
                }
            } catch (\Throwable) {
            }
        }

        if (empty($base)) {
            $base = 'http://localhost';
        }

        return $this->local['public_base_url'] = rtrim((string) $base, '/');
    }

    public function constructionDashboardVersion(): int
    {
        return $this->getVersion(self::VER_KEY_DASHBOARD);
    }

    public function authGlobalVersion(): int
    {
        return $this->getVersion(self::VER_KEY_AUTH_GLOBAL);
    }

    public function publicJobsVersion(): int
    {
        return $this->getVersion(self::VER_KEY_PUBLIC_JOBS);
    }

    public function publicCompaniesVersion(): int
    {
        return $this->getVersion(self::VER_KEY_PUBLIC_COMPANIES);
    }

    public function auditFiltersVersion(): int
    {
        return $this->getVersion(self::VER_KEY_AUDIT_FILTERS);
    }

    public function gpsVersion(): int
    {
        return $this->getVersion(self::VER_KEY_GPS);
    }

    public function clearLocalSlot(?string $slot = null): void
    {
        if ($slot === null) {
            $this->local = [];
            return;
        }

        unset($this->local[$slot]);
    }

    /**
     * Request-scoped memoization helper automatically discarded between HTTP requests and tests.
     *
     * @template T
     * @param callable(): T $resolver
     * @return T
     */
    public function memo(string $slot, string $key, callable $resolver): mixed
    {
        if (isset($this->local[$slot]) && array_key_exists($key, $this->local[$slot])) {
            return $this->local[$slot][$key];
        }

        return $this->local[$slot][$key] = $resolver();
    }

    public static function forgetDepartments(): void
    {
        self::forgetKeyAndLocal('departments', self::KEY_DEPARTMENTS);
    }

    public static function forgetDesignations(): void
    {
        self::forgetKeyAndLocal('designations', self::KEY_DESIGNATIONS);
    }

    public static function forgetSystemRoles(): void
    {
        self::forgetKeyAndLocal('system_roles', self::KEY_SYSTEM_ROLES);
        self::bumpAuthGlobalVersion();
    }

    public static function forgetConstructionRoles(): void
    {
        self::forgetKeyAndLocal('construction_roles', self::KEY_CONSTRUCTION_ROLES);
        self::bumpAuthGlobalVersion();
    }

    public static function forgetDeleteApprovalRequests(): void
    {
        self::forgetKeyAndLocal('delete_approvals', self::KEY_DELETE_APPROVALS);
    }

    public static function bumpAuthGlobalVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_AUTH_GLOBAL, 'ver:' . self::VER_KEY_AUTH_GLOBAL);
    }

    public static function bumpConstructionDashboardVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_DASHBOARD, 'ver:' . self::VER_KEY_DASHBOARD);
    }

    public static function bumpPublicJobsVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_PUBLIC_JOBS, 'ver:' . self::VER_KEY_PUBLIC_JOBS);
    }

    public static function bumpPublicCompaniesVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_PUBLIC_COMPANIES, 'ver:' . self::VER_KEY_PUBLIC_COMPANIES);
    }

    public static function bumpAuditFiltersVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_AUDIT_FILTERS, 'ver:' . self::VER_KEY_AUDIT_FILTERS);
    }

    public static function bumpGpsVersion(): void
    {
        self::bumpVersionKey(self::VER_KEY_GPS, 'ver:' . self::VER_KEY_GPS);
    }

    public static function forgetAll(): void
    {
        self::forgetDepartments();
        self::forgetDesignations();
        self::forgetSystemRoles();
        self::forgetConstructionRoles();
        self::forgetDeleteApprovalRequests();
        self::bumpConstructionDashboardVersion();
        self::bumpPublicJobsVersion();
        self::bumpPublicCompaniesVersion();
        self::bumpAuditFiltersVersion();
    }

    /**
     * @template T
     * @param callable(): T $loader
     * @return T
     */
    private function rememberLocalAndStore(string $slot, string $cacheKey, callable $loader, int $ttlSeconds = self::TTL_SECONDS): mixed
    {
        if (array_key_exists($slot, $this->local)) {
            return $this->local[$slot];
        }

        try {
            $value = Cache::remember($cacheKey, $ttlSeconds, $loader);
        } catch (\Throwable) {
            $value = $loader();
        }

        // Guard against unit tests calling Cache::flush() directly on array driver mid-request
        $this->local[$slot] = $value;

        return $value;
    }

    private function getVersion(string $cacheKey): int
    {
        $slot = 'ver:' . $cacheKey;
        if (isset($this->local[$slot])) {
            return $this->local[$slot];
        }

        try {
            $ver = (int) Cache::rememberForever($cacheKey, static fn () => 1);
        } catch (\Throwable) {
            $ver = 1;
        }

        return $this->local[$slot] = max(1, $ver);
    }

    private static function forgetKeyAndLocal(string $slot, string $cacheKey): void
    {
        try {
            self::instance()->clearLocalSlot($slot);
            Cache::forget($cacheKey);
        } catch (\Throwable) {
        }

        if (DB::transactionLevel() > 0) {
            try {
                DB::afterCommit(static function () use ($slot, $cacheKey): void {
                    try {
                        self::instance()->clearLocalSlot($slot);
                        Cache::forget($cacheKey);
                    } catch (\Throwable) {
                    }
                });
            } catch (\Throwable) {
            }
        }
    }

    private static function bumpVersionKey(string $cacheKey, string $slot): void
    {
        $bump = static function () use ($cacheKey, $slot): void {
            try {
                self::instance()->clearLocalSlot($slot);
                $next = (int) Cache::get($cacheKey, 1) + 1;
                Cache::forever($cacheKey, $next);
            } catch (\Throwable) {
            }
        };

        $bump();

        if (DB::transactionLevel() > 0) {
            try {
                DB::afterCommit($bump);
            } catch (\Throwable) {
            }
        }
    }
}
