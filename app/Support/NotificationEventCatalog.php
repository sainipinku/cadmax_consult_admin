<?php

namespace App\Support;

use App\Models\NotificationEvent;
use Database\Seeders\NotificationEventSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Dynamic registry of all Track My Survey notification events (Categories A-J),
 * backed by the seeded `notification_events` table with cache + safe fallback.
 */
final class NotificationEventCatalog
{
    public const CACHE_KEY = 'notification_events_catalog_v1';

    public const CATEGORY_TASK_PROJECT = 'task_project';
    public const CATEGORY_LOCATION_GPS = 'location_gps';
    public const CATEGORY_DAILY_WORK_REPORTS = 'daily_work_reports';
    public const CATEGORY_DRIVER_VEHICLE = 'driver_vehicle';
    public const CATEGORY_TEAM_SYSTEM = 'team_system';

    public const CATEGORIES = [
        self::CATEGORY_TASK_PROJECT => 'Task & Project',
        self::CATEGORY_LOCATION_GPS => 'Location & GPS',
        self::CATEGORY_DAILY_WORK_REPORTS => 'Daily Work & Reports',
        self::CATEGORY_DRIVER_VEHICLE => 'Driver & Vehicle',
        self::CATEGORY_TEAM_SYSTEM => 'Team & System',
    ];

    public const SECTIONS = [
        'A' => 'Project & Task Assignment',
        'B' => 'Task Start, Delay & Completion',
        'C' => 'Google Maps, GPS & Route Tracking',
        'D' => 'Daily Work & Survey Progress',
        'E' => 'Photos & Documents',
        'F' => 'Supervisor Review & Approval',
        'G' => 'Driver & Vehicle',
        'H' => 'Employees, Team & Attendance',
        'I' => 'Project & Deadline Alerts',
        'J' => 'Account & System',
    ];

    public const PRIORITY_CRITICAL = 'critical';
    public const PRIORITY_IMPORTANT = 'important';
    public const PRIORITY_NORMAL = 'normal';

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $catalog = null;

    public static function flushStaticCache(): void
    {
        self::$catalog = null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }

        $loaded = self::loadFromDatabase();
        if ($loaded !== null && $loaded !== []) {
            return self::$catalog = $loaded;
        }

        return self::$catalog = NotificationEventSeeder::definitions();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $eventKey): ?array
    {
        return self::all()[$eventKey] ?? null;
    }

    public static function exists(string $eventKey): bool
    {
        return array_key_exists($eventKey, self::all());
    }

    public static function isActive(string $eventKey): bool
    {
        $event = self::get($eventKey);
        if (! $event) {
            return false;
        }

        return (bool) ($event['is_active'] ?? true);
    }

    /**
     * @return array<int, string>
     */
    public static function eventKeys(): array
    {
        return array_keys(self::all());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function byCategory(string $category): array
    {
        return array_filter(
            self::all(),
            static fn (array $event): bool => $event['category'] === $category
        );
    }

    public static function isPolicyLocked(string $eventKey): bool
    {
        $event = self::get($eventKey);
        if (! $event) {
            return false;
        }

        return (bool) ($event['policy_locked'] || $event['priority'] === self::PRIORITY_CRITICAL);
    }

    /**
     * Render title and body by replacing `{placeholder}` tokens cleanly.
     *
     * @param  array<string, mixed>  $context
     * @return array{title: string, body: string}
     */
    public static function renderCopy(string $eventKey, array $context = []): array
    {
        $event = self::get($eventKey);
        $title = $context['title_override'] ?? ($event['title'] ?? ucfirst(str_replace('_', ' ', $eventKey)));
        $body = $context['body_override'] ?? ($event['body'] ?? $title);

        $defaults = [
            'project_name' => 'Project',
            'task_title' => 'Task',
            'actor_name' => 'Team Member',
            'assignee_name' => 'Assignee',
            'member_name' => 'Member',
            'vehicle_name' => 'Vehicle',
            'document_name' => 'Document',
            'issue_title' => 'Reported Issue',
            'last_update_time' => now()->format('h:i A'),
            'minutes' => '15',
            'days' => '5',
            'count' => '1',
            'date' => now()->toDateString(),
            'dates' => now()->toDateString(),
            'start_date' => now()->toDateString(),
            'due_date' => now()->toDateString(),
            'expiry_date' => now()->toDateString(),
            'cutoff_time' => '19:00',
            'day_number' => '2',
            'status' => 'updated',
            'reason' => 'see details',
            'device' => 'Mobile / Web',
            'version_name' => 'latest version',
        ];

        $merged = array_merge($defaults, array_filter(
            $context,
            static fn ($val): bool => is_scalar($val) && (string) $val !== ''
        ));

        $replacements = [];
        foreach ($merged as $k => $v) {
            $replacements['{' . $k . '}'] = (string) $v;
        }

        return [
            'title' => strtr((string) $title, $replacements),
            'body' => strtr((string) $body, $replacements),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>|null
     */
    private static function loadFromDatabase(): ?array
    {
        try {
            if (! Schema::hasTable('notification_events')) {
                return null;
            }

            $cached = Cache::remember(self::CACHE_KEY, 3600, static function (): array {
                $rows = NotificationEvent::query()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get();

                if ($rows->isEmpty()) {
                    return [];
                }

                $map = [];
                foreach ($rows as $row) {
                    $map[$row->event_key] = $row->toCatalogEntry();
                }

                return $map;
            });

            if (! is_array($cached) || $cached === []) {
                Cache::forget(self::CACHE_KEY);

                return null;
            }

            return $cached;
        } catch (Throwable) {
            return null;
        }
    }
}
