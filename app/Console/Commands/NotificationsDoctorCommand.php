<?php

namespace App\Console\Commands;

use App\Models\NotificationDispatchLog;
use App\Models\NotificationEvent;
use App\Support\NotificationEventCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

class NotificationsDoctorCommand extends Command
{
    protected $signature = 'notifications:doctor';

    protected $description = 'Diagnose notification tables, catalog seeding, dispatch mode, stuck queued logs, and Firebase credentials (read-only).';

    private const REQUIRED_TABLES = [
        'notifications',
        'notification_events',
        'notification_rules',
        'member_notification_preferences',
        'notification_dispatch_logs',
        'notification_cooldowns',
        'project_notification_settings',
        'company_notification_settings',
    ];

    public function handle(): int
    {
        $rows = [];
        $hasCriticalFailure = false;

        // 1. Required notification tables
        foreach (self::REQUIRED_TABLES as $table) {
            try {
                $exists = Schema::hasTable($table);
            } catch (Throwable $e) {
                $exists = false;
            }

            if ($table === 'notifications' && ! $exists) {
                $hasCriticalFailure = true;
            }

            $rows[] = [
                "table:{$table}",
                $exists ? 'OK' : ($table === 'notifications' ? 'MISSING (CRITICAL)' : 'MISSING (DEGRADED)'),
                $exists ? 'Present' : ($table === 'notifications' ? 'Run php artisan migrate --force' : 'Optional; dispatcher degrades gracefully. Run migrate to enable full features.'),
            ];
        }

        // 2. Event catalog count vs DB
        $catalogCount = count(NotificationEventCatalog::all());
        $dbEventCount = null;
        try {
            if (Schema::hasTable('notification_events')) {
                $dbEventCount = NotificationEvent::query()->count();
            }
        } catch (Throwable) {
            $dbEventCount = null;
        }

        $rows[] = [
            'catalog:events',
            ($dbEventCount !== null && $dbEventCount >= $catalogCount) ? 'OK' : 'WARN',
            $dbEventCount === null
                ? "Catalog fallback active ({$catalogCount} events). Table missing or unreadable."
                : "Catalog: {$catalogCount}, DB notification_events: {$dbEventCount}",
        ];

        // 3. Dispatch mode & queue connection
        $dispatchMode = strtolower(trim((string) config('notifications.dispatch_mode', 'after_response')));
        $queueDefault = (string) config('queue.default', 'database');
        $queueWarning = $dispatchMode === 'queue' && $queueDefault !== 'sync';

        $rows[] = [
            'config:dispatch_mode',
            $queueWarning ? 'WARN' : 'OK',
            $queueWarning
                ? "mode={$dispatchMode}, queue={$queueDefault} — ensure `php artisan queue:work` is running continuously."
                : "mode={$dispatchMode}, queue={$queueDefault} (push/email run without requiring a queue worker).",
        ];

        // 4. Stuck queued logs
        try {
            if (Schema::hasTable('notification_dispatch_logs')) {
                $stuckCount = NotificationDispatchLog::query()
                    ->where('status', NotificationDispatchLog::STATUS_QUEUED)
                    ->count();
                $rows[] = [
                    'logs:queued',
                    $stuckCount > 0 ? 'WARN' : 'OK',
                    $stuckCount > 0
                        ? "{$stuckCount} log(s) currently in 'queued' status."
                        : '0 queued logs.',
                ];
            } else {
                $rows[] = ['logs:queued', 'SKIP', 'notification_dispatch_logs table missing.'];
            }
        } catch (Throwable $e) {
            $rows[] = ['logs:queued', 'WARN', 'Unable to query dispatch logs: ' . $e->getMessage()];
        }

        // 5. Firebase credentials
        $defaultProject = (string) config('firebase.default', 'app');
        $credentials = config("firebase.projects.{$defaultProject}.credentials");
        $firebaseOk = false;
        $firebaseDetail = 'FIREBASE_CREDENTIALS not configured.';

        if (is_string($credentials) && trim($credentials) !== '') {
            if (str_starts_with(trim($credentials), '{')) {
                $firebaseOk = true;
                $firebaseDetail = 'Inline JSON credentials configured.';
            } else {
                $resolvedPath = str_starts_with($credentials, '/') || str_contains($credentials, ':\\')
                    ? $credentials
                    : base_path($credentials);
                if (is_file($resolvedPath) && is_readable($resolvedPath)) {
                    $firebaseOk = true;
                    $firebaseDetail = "Readable at {$credentials}";
                } else {
                    $firebaseDetail = "Missing or unreadable at {$credentials}";
                }
            }
        }

        if (! $firebaseOk) {
            $hasCriticalFailure = true;
        }

        $rows[] = [
            'firebase:credentials',
            $firebaseOk ? 'OK' : 'FAIL',
            $firebaseDetail,
        ];

        // 6. Scheduler reminder
        $rows[] = [
            'scheduler:cron',
            'INFO',
            '18 time-based alerts require cron: `* * * * * php artisan schedule:run >> /dev/null 2>&1`',
        ];

        $this->table(['Check', 'Status', 'Details'], $rows);

        return $hasCriticalFailure ? self::FAILURE : self::SUCCESS;
    }
}
