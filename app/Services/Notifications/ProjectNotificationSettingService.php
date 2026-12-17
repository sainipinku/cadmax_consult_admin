<?php

namespace App\Services\Notifications;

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
 * Manages per-project notification toggles (default all enabled/checked)
 * and enforces whether an action should fire notifications for a project.
 */
class ProjectNotificationSettingService
{
    /**
     * Determine whether a notification event is enabled for the given project.
     * Defaults to true when no explicit disabled row exists for the project.
     */
    public function isEnabledForProject(?int $projectId, string $eventKey): bool
    {
        if (! NotificationEventCatalog::isActive($eventKey)) {
            return false;
        }

        if ($projectId === null || $projectId <= 0) {
            return true;
        }

        try {
            if (! Schema::hasTable('project_notification_settings')) {
                return true;
            }

            $settings = $this->getProjectEnabledMap($projectId);

            if (array_key_exists($eventKey, $settings)) {
                return (bool) $settings[$eventKey];
            }
        } catch (Throwable) {
            return true;
        }

        return true;
    }

    /**
     * Build the full grouped notification matrix for the SuperAdmin Project Notifications tab.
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
        $catalog = NotificationEventCatalog::all();
        $savedMap = [];
        $seededFromDb = false;

        try {
            if (Schema::hasTable('notification_events')) {
                $seededFromDb = NotificationEvent::query()->exists();
            }

            if (Schema::hasTable('project_notification_settings')) {
                $savedMap = $this->getProjectEnabledMap((int) $project->id);
            }
        } catch (Throwable) {
            $savedMap = [];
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
     * Save checkbox preferences for a project.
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
     * Ensure newly created projects have all seeded notifications explicitly initialized to enabled (true).
     */
    public function initializeDefaultsForProject(Project|ConstructionProject $project, ?Model $actor = null): void
    {
        if (! Schema::hasTable('notification_events') || ! Schema::hasTable('project_notification_settings')) {
            return;
        }

        $events = NotificationEvent::query()
            ->where('is_active', true)
            ->get(['id', 'event_key']);

        if ($events->isEmpty()) {
            return;
        }

        $existingKeys = ProjectNotificationSetting::query()
            ->where('project_id', $project->id)
            ->pluck('event_key')
            ->flip();

        $now = now();
        $rows = [];
        foreach ($events as $event) {
            if (isset($existingKeys[$event->event_key])) {
                continue;
            }
            $rows[] = [
                'project_id' => (int) $project->id,
                'notification_event_id' => (int) $event->id,
                'event_key' => $event->event_key,
                'is_enabled' => true,
                'updated_by_type' => $actor ? $actor::class : null,
                'updated_by_id' => $actor?->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            ProjectNotificationSetting::query()->insert($rows);
            ProjectNotificationSetting::forgetProjectCache((int) $project->id);
        }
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
}
