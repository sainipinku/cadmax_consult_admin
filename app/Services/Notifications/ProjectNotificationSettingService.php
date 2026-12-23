<?php

namespace App\Services\Notifications;

use App\Models\CompanyNotificationSetting;
use App\Models\Construction\Project as ConstructionProject;
use App\Models\NotificationEvent;
use App\Models\Project;
use App\Models\ProjectNotificationSetting;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Manages SuperAdmin / Company-wide ("All Projects") and per-project notification toggles.
 * Precedence: Project override -> Company/SuperAdmin ("All Projects") -> Global default -> true (checked).
 */
class ProjectNotificationSettingService
{
    /**
     * Determine whether a notification event is enabled for the given project or company scope.
     */
    public function isEnabledForProject(?int $projectId, string $eventKey, ?int $companyId = null): bool
    {
        if (! NotificationEventCatalog::isActive($eventKey)) {
            return false;
        }

        try {
            if ($projectId !== null && $projectId > 0) {
                if (Schema::hasTable('project_notification_settings')) {
                    $projectMap = $this->getProjectEnabledMap($projectId);
                    if (array_key_exists($eventKey, $projectMap)) {
                        return (bool) $projectMap[$eventKey];
                    }
                }

                if ($companyId === null && Schema::hasTable('construction_projects')) {
                    $resolvedCompanyId = Project::query()->whereKey($projectId)->value('company_id');
                    $companyId = $resolvedCompanyId ? (int) $resolvedCompanyId : null;
                }
            }

            if (Schema::hasTable('company_notification_settings')) {
                if ($companyId !== null && $companyId > 0) {
                    $companyMap = $this->getCompanyEnabledMap(CompanyNotificationSetting::scopeKeyFor($companyId));
                    if (array_key_exists($eventKey, $companyMap)) {
                        return (bool) $companyMap[$eventKey];
                    }
                }

                $globalMap = $this->getCompanyEnabledMap('global');
                if (array_key_exists($eventKey, $globalMap)) {
                    return (bool) $globalMap[$eventKey];
                }
            }
        } catch (Throwable) {
            return true;
        }

        return true;
    }

    /**
     * Build the notification toggle matrix for SuperAdmin / Company-wide ("All Projects") scope.
     *
     * @return array{
     *     events: array<int, array<string, mixed>>,
     *     sections: array<int, array<string, mixed>>,
     *     total_count: int,
     *     enabled_count: int,
     *     disabled_count: int,
     *     seeded_from_db: bool,
     * }
     */
    public function getCompanyMatrix(?int $companyId = null): array
    {
        $savedMap = [];
        try {
            if (Schema::hasTable('company_notification_settings')) {
                $globalMap = $this->getCompanyEnabledMap('global');
                $companyMap = ($companyId !== null && $companyId > 0)
                    ? $this->getCompanyEnabledMap(CompanyNotificationSetting::scopeKeyFor($companyId))
                    : [];
                $savedMap = array_merge($globalMap, $companyMap);
            }
        } catch (Throwable) {
            $savedMap = [];
        }

        return $this->buildMatrixFromMap($savedMap);
    }

    /**
     * Build the effective grouped notification matrix for a specific project
     * (merging Global -> Company/SuperAdmin -> Project override).
     *
     * @return array{
     *     events: array<int, array<string, mixed>>,
     *     sections: array<int, array<string, mixed>>,
     *     total_count: int,
     *     enabled_count: int,
     *     disabled_count: int,
     *     seeded_from_db: bool,
     * }
     */
    public function getProjectMatrix(Project|ConstructionProject $project): array
    {
        $savedMap = [];

        try {
            if (Schema::hasTable('company_notification_settings')) {
                $globalMap = $this->getCompanyEnabledMap('global');
                $companyMap = $project->company_id
                    ? $this->getCompanyEnabledMap(CompanyNotificationSetting::scopeKeyFor((int) $project->company_id))
                    : [];
                $savedMap = array_merge($globalMap, $companyMap);
            }

            if (Schema::hasTable('project_notification_settings')) {
                $projectMap = $this->getProjectEnabledMap((int) $project->id);
                $savedMap = array_merge($savedMap, $projectMap);
            }
        } catch (Throwable) {
            $savedMap = [];
        }

        return $this->buildMatrixFromMap($savedMap);
    }

    /**
     * Save SuperAdmin / Company-wide ("All Projects") notification settings.
     *
     * @param  array<string, mixed>  $settingsMap  Map of event_key => bool
     */
    public function syncCompanySettings(
        ?int $companyId,
        array $settingsMap,
        ?Model $actor = null,
        bool $clearProjectOverrides = true,
        ?array $clearOverrideProjectIds = null
    ): array {
        if (! Schema::hasTable('company_notification_settings')) {
            return $this->getCompanyMatrix($companyId);
        }

        $catalog = NotificationEventCatalog::all();
        $eventIdMap = Schema::hasTable('notification_events')
            ? NotificationEvent::query()->pluck('id', 'event_key')->all()
            : [];

        $scopeKey = CompanyNotificationSetting::scopeKeyFor($companyId);
        $normalizedCompanyId = ($companyId !== null && $companyId > 0) ? $companyId : null;
        $actorType = $actor ? $actor::class : null;
        $actorId = $actor?->getKey();
        $now = now();
        $updatedKeys = [];

        DB::transaction(function () use (
            $scopeKey,
            $normalizedCompanyId,
            $settingsMap,
            $catalog,
            $eventIdMap,
            $actorType,
            $actorId,
            $now,
            &$updatedKeys
        ): void {
            foreach ($catalog as $eventKey => $meta) {
                if (! ($meta['is_active'] ?? true)) {
                    continue;
                }

                if (! array_key_exists($eventKey, $settingsMap)) {
                    continue;
                }

                $isEnabled = filter_var($settingsMap[$eventKey], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $isEnabled = $isEnabled ?? (bool) $settingsMap[$eventKey];

                CompanyNotificationSetting::query()->updateOrCreate(
                    [
                        'scope_key' => $scopeKey,
                        'event_key' => $eventKey,
                    ],
                    [
                        'company_id' => $normalizedCompanyId,
                        'notification_event_id' => $eventIdMap[$eventKey] ?? null,
                        'is_enabled' => $isEnabled,
                        'updated_by_type' => $actorType,
                        'updated_by_id' => $actorId,
                        'updated_at' => $now,
                    ]
                );

                $updatedKeys[] = $eventKey;
            }
        });

        CompanyNotificationSetting::forgetScopeCache($scopeKey);

        if ($clearProjectOverrides && $updatedKeys !== [] && Schema::hasTable('project_notification_settings') && Schema::hasTable('construction_projects')) {
            $projectIds = $clearOverrideProjectIds !== null
                ? array_values(array_unique(array_map('intval', $clearOverrideProjectIds)))
                : Project::query()
                    ->when(
                        $normalizedCompanyId !== null,
                        static fn ($q) => $q->where('company_id', $normalizedCompanyId),
                        static fn ($q) => $q->whereNull('company_id')
                    )
                    ->pluck('id')
                    ->all();

            if ($projectIds !== []) {
                ProjectNotificationSetting::query()
                    ->whereIn('project_id', $projectIds)
                    ->whereIn('event_key', $updatedKeys)
                    ->delete();

                foreach ($projectIds as $pid) {
                    ProjectNotificationSetting::forgetProjectCache((int) $pid);
                }
            }
        }

        return $this->getCompanyMatrix($normalizedCompanyId);
    }

    /**
     * Save checkbox overrides for a specific project.
     *
     * @param  array<string, mixed>  $settingsMap  Map of event_key => bool
     */
    public function syncProjectSettings(
        Project|ConstructionProject $project,
        array $settingsMap,
        ?Model $actor = null
    ): array {
        if (! Schema::hasTable('project_notification_settings')) {
            return $this->getProjectMatrix($project);
        }

        $catalog = NotificationEventCatalog::all();
        $eventIdMap = Schema::hasTable('notification_events')
            ? NotificationEvent::query()->pluck('id', 'event_key')->all()
            : [];

        $actorType = $actor ? $actor::class : null;
        $actorId = $actor?->getKey();
        $now = now();

        DB::transaction(function () use ($project, $settingsMap, $catalog, $eventIdMap, $actorType, $actorId, $now): void {
            foreach ($catalog as $eventKey => $meta) {
                if (! ($meta['is_active'] ?? true)) {
                    continue;
                }

                if (! array_key_exists($eventKey, $settingsMap)) {
                    continue;
                }

                $isEnabled = filter_var($settingsMap[$eventKey], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                $isEnabled = $isEnabled ?? (bool) $settingsMap[$eventKey];

                ProjectNotificationSetting::query()->updateOrCreate(
                    [
                        'project_id' => (int) $project->id,
                        'event_key' => $eventKey,
                    ],
                    [
                        'notification_event_id' => $eventIdMap[$eventKey] ?? null,
                        'is_enabled' => $isEnabled,
                        'updated_by_type' => $actorType,
                        'updated_by_id' => $actorId,
                        'updated_at' => $now,
                    ]
                );
            }
        });

        ProjectNotificationSetting::forgetProjectCache((int) $project->id);

        return $this->getProjectMatrix($project);
    }

    /**
     * Build grouped sections matrix from a resolved key => bool map (missing keys default to true).
     *
     * @param  array<string, bool>  $savedMap
     * @return array{
     *     events: array<int, array<string, mixed>>,
     *     sections: array<int, array<string, mixed>>,
     *     total_count: int,
     *     enabled_count: int,
     *     disabled_count: int,
     *     seeded_from_db: bool,
     * }
     */
    private function buildMatrixFromMap(array $savedMap): array
    {
        $catalog = NotificationEventCatalog::all();
        $seededFromDb = false;

        try {
            if (Schema::hasTable('notification_events')) {
                $seededFromDb = NotificationEvent::query()->exists();
            }
        } catch (Throwable) {
            $seededFromDb = false;
        }

        $events = [];
        $grouped = [];

        foreach ($catalog as $eventKey => $meta) {
            if (! ($meta['is_active'] ?? true)) {
                continue;
            }

            $sectionCode = (string) ($meta['section_code'] ?? $meta['section'] ?? 'A');
            $sectionName = (string) ($meta['section_name'] ?? (NotificationEventCatalog::SECTIONS[$sectionCode] ?? 'Notifications'));
            $isEnabled = array_key_exists($eventKey, $savedMap) ? (bool) $savedMap[$eventKey] : true;

            $item = [
                'event_key' => $eventKey,
                'label' => $meta['label'],
                'section_code' => $sectionCode,
                'section_name' => $sectionName,
                'category' => $meta['category'],
                'recipient_label' => $meta['recipient_label'] ?? '-',
                'trigger_description' => $meta['trigger_description'] ?? $meta['body'] ?? '-',
                'priority' => $meta['priority'] ?? NotificationEventCatalog::PRIORITY_NORMAL,
                'phase' => (int) ($meta['phase'] ?? 2),
                'phase1_priority' => $meta['phase1_priority'] ?? null,
                'policy_locked' => (bool) ($meta['policy_locked'] ?? false),
                'is_project_configurable' => (bool) ($meta['is_project_configurable'] ?? true),
                'is_enabled' => $isEnabled,
            ];

            $events[] = $item;

            if (! isset($grouped[$sectionCode])) {
                $grouped[$sectionCode] = [
                    'section_code' => $sectionCode,
                    'section_name' => $sectionName,
                    'events' => [],
                    'enabled_count' => 0,
                    'total_count' => 0,
                ];
            }

            $grouped[$sectionCode]['events'][] = $item;
            $grouped[$sectionCode]['total_count']++;
            if ($isEnabled) {
                $grouped[$sectionCode]['enabled_count']++;
            }
        }

        $totalCount = count($events);
        $enabledCount = count(array_filter($events, static fn (array $item): bool => $item['is_enabled']));

        return [
            'events' => $events,
            'sections' => array_values($grouped),
            'total_count' => $totalCount,
            'enabled_count' => $enabledCount,
            'disabled_count' => max(0, $totalCount - $enabledCount),
            'seeded_from_db' => $seededFromDb,
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function getProjectEnabledMap(int $projectId): array
    {
        return Cache::remember(
            ProjectNotificationSetting::cacheKey($projectId),
            3600,
            static function () use ($projectId): array {
                return ProjectNotificationSetting::query()
                    ->where('project_id', $projectId)
                    ->pluck('is_enabled', 'event_key')
                    ->map(static fn ($val): bool => (bool) $val)
                    ->all();
            }
        );
    }

    /**
     * @return array<string, bool>
     */
    private function getCompanyEnabledMap(string $scopeKey): array
    {
        return Cache::remember(
            CompanyNotificationSetting::cacheKey($scopeKey),
            3600,
            static function () use ($scopeKey): array {
                return CompanyNotificationSetting::query()
                    ->where('scope_key', $scopeKey)
                    ->pluck('is_enabled', 'event_key')
                    ->map(static fn ($val): bool => (bool) $val)
                    ->all();
            }
        );
    }
}
