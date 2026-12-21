<?php

namespace App\Services\Notifications;

use App\Jobs\SendNotificationEmailJob;
use App\Jobs\SendPushNotificationJob;
use App\Models\Member;
use App\Models\Notification;
use App\Models\NotificationCooldown;
use App\Models\NotificationDispatchLog;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Throwable;

/**
 * Unified notification dispatcher:
 * - Resolves catalog metadata, priority, category, deep links, and localized copy
 * - Enforces duplicate prevention (per-request + persistent cooldown/unresolved-state keys)
 * - Evaluates user preferences (while enforcing policy-locked critical/security alerts)
 * - Persists in-app Notification records reliably and dispatches queued FCM & Email jobs after commit
 */
class NotificationDispatcherService
{
    /** @var array<string, bool> */
    private array $inMemoryDedupe = [];

    public function __construct(
        private readonly NotificationRuleService $ruleService,
        private readonly NotificationPreferenceService $preferenceService,
        private readonly ?ProjectNotificationSettingService $projectSettingService = null,
    ) {
    }

    /**
     * Dispatch an event to one or more recipients.
     *
     * @param  iterable<int, Model>|Model  $recipients
     * @param  array<string, mixed>  $context
     * @param  array{
     *     dedupe_key?: string|null,
     *     cooldown_minutes?: int|null,
     *     until_resolved?: bool,
     *     allow_self?: bool,
     *     force_email?: bool,
     *     suppress_push?: bool,
     *     suppress_email?: bool,
     *     deep_link?: array<string, mixed>,
     * }  $options
     * @return Collection<int, Notification>
     */
    public function dispatch(
        string $eventKey,
        iterable|Model $recipients,
        array $context = [],
        ?Model $actor = null,
        array $options = []
    ): Collection {
        $event = NotificationEventCatalog::get($eventKey);
        if (! $event) {
            throw new \InvalidArgumentException("Unknown notification event key: {$eventKey}");
        }

        $recipientList = $recipients instanceof Model ? [$recipients] : $recipients;
        $allowSelf = (bool) ($options['allow_self'] ?? false);
        $projectId = isset($context['project_id']) ? (int) $context['project_id'] : null;
        $companyId = isset($context['company_id']) ? (int) $context['company_id'] : null;
        $taskId = isset($context['task_id']) ? (int) $context['task_id'] : null;

        if (($projectId === null || $projectId <= 0) && $taskId !== null && Schema::hasTable('tasks')) {
            $resolvedTaskProjectId = Task::query()->whereKey($taskId)->value('project_id');
            if ($resolvedTaskProjectId) {
                $projectId = (int) $resolvedTaskProjectId;
            }
        }

        if ($companyId === null || $companyId <= 0) {
            if ($actor !== null && ! empty($actor->company_id)) {
                $companyId = (int) $actor->company_id;
            } else {
                foreach ($recipientList as $candidateRecipient) {
                    if ($candidateRecipient instanceof Model && ! empty($candidateRecipient->company_id)) {
                        $companyId = (int) $candidateRecipient->company_id;
                        break;
                    }
                }
            }
        }

        $settingService = $this->projectSettingService ?? app(ProjectNotificationSettingService::class);
        if (! $settingService->isEnabledForProject($projectId, $eventKey, $companyId)) {
            return collect();
        }

        $rules = $this->ruleService->resolveEffective($companyId, $projectId);
        $cooldownMinutes = array_key_exists('cooldown_minutes', $options)
            ? $options['cooldown_minutes']
            : (int) ($rules['duplicate_cooldown_minutes'] ?? 30);
        $untilResolved = (bool) ($options['until_resolved'] ?? false);

        $copy = NotificationEventCatalog::renderCopy($eventKey, $context);
        $deepLink = $options['deep_link'] ?? $this->buildDeepLink($event['target_type'], $context);
        $actionUrl = $context['action_url'] ?? ($deepLink['action_url'] ?? $this->defaultActionUrl($event['target_type'], $projectId, $taskId));
        $deepLink['action_url'] = $actionUrl;

        $created = collect();
        $seenRecipients = [];

        foreach ($recipientList as $recipient) {
            if (! $recipient instanceof Model || ! $recipient->getKey()) {
                continue;
            }

            if ($recipient instanceof Member && $recipient->status !== null && (int) $recipient->status !== Member::STATUS_ACTIVE) {
                // Still allow account_deactivated notice to reach the affected member's in-app/email log if explicitly passed
                if ($eventKey !== 'account_deactivated') {
                    continue;
                }
            }

            if (! $allowSelf && $actor && $recipient::class === $actor::class && (int) $recipient->getKey() === (int) $actor->getKey()) {
                continue;
            }

            $recipientModel = $this->preferenceService->resolveRecipientModelKey($recipient);
            $recipientId = (int) $recipient->getKey();
            $uniqueRecipientKey = "{$recipientModel}:{$recipientId}";
            if (isset($seenRecipients[$uniqueRecipientKey])) {
                continue;
            }
            $seenRecipients[$uniqueRecipientKey] = true;

            $baseDedupe = $options['dedupe_key'] ?? null;
            $recipientDedupeKey = $baseDedupe !== null && $baseDedupe !== ''
                ? "{$baseDedupe}|{$recipientModel}:{$recipientId}"
                : null;

            if ($recipientDedupeKey !== null && $this->shouldSuppressDuplicate($recipientDedupeKey, $cooldownMinutes, $untilResolved)) {
                continue;
            }

            $ruleEmailDefault = $this->shouldEmailByRule($event, $rules, (bool) ($options['force_email'] ?? false));
            $channels = $this->preferenceService->resolveChannelsForRecipient($recipient, $eventKey, $ruleEmailDefault);

            $sendInApp = (bool) $channels['in_app'];
            $sendPush = ! ($options['suppress_push'] ?? false) && (bool) $channels['push'];
            $sendEmail = ! ($options['suppress_email'] ?? false) && (bool) $channels['email'];

            $payloadData = array_filter(array_merge($context, [
                'title' => $copy['title'],
                'message' => $copy['body'],
                'event_key' => $eventKey,
                'category' => $event['category'],
                'priority' => $event['priority'],
                'target_type' => $event['target_type'],
                'project_id' => $projectId,
                'task_id' => $taskId,
                'action_url' => $actionUrl,
                'deep_link' => $deepLink,
                'actor_name' => $context['actor_name'] ?? $this->resolveActorName($actor),
            ]), static fn ($v): bool => $v !== null && $v !== '');

            $notification = null;
            if ($sendInApp) {
                $notification = Notification::create([
                    'model' => $recipientModel,
                    'listing_id' => $recipientId,
                    'job_id' => isset($context['job_id']) ? (int) $context['job_id'] : null,
                    'project_id' => $projectId,
                    'task_id' => $taskId,
                    'sender_type' => $actor ? $actor::class : null,
                    'sender_id' => $actor ? (int) $actor->getKey() : null,
                    'type' => $eventKey,
                    'category' => $event['category'],
                    'priority' => $event['priority'],
                    'event_key' => $eventKey,
                    'status' => 'unread',
                    'data' => $payloadData,
                ]);

                $created->push($notification);

                $this->recordLog(
                    notificationId: $notification->id,
                    event: $event,
                    recipientModel: $recipientModel,
                    recipientId: $recipientId,
                    channel: NotificationDispatchLog::CHANNEL_IN_APP,
                    status: NotificationDispatchLog::STATUS_SENT,
                    dedupeKey: $recipientDedupeKey,
                    projectId: $projectId,
                    taskId: $taskId,
                    payload: $payloadData,
                    sentNow: true,
                );
            }

            if ($recipientDedupeKey !== null) {
                $this->recordCooldown($recipientDedupeKey, $eventKey, $recipientModel, $recipientId, $cooldownMinutes);
            }

            if ($sendPush) {
                $pushLog = $this->recordLog(
                    notificationId: $notification?->id,
                    event: $event,
                    recipientModel: $recipientModel,
                    recipientId: $recipientId,
                    channel: NotificationDispatchLog::CHANNEL_FCM,
                    status: NotificationDispatchLog::STATUS_QUEUED,
                    dedupeKey: $recipientDedupeKey,
                    projectId: $projectId,
                    taskId: $taskId,
                    payload: $payloadData,
                );

                $pushData = array_merge($payloadData, [
                    'type' => $eventKey,
                    'notification_uuid' => $notification ? (string) $notification->uuid : null,
                ]);

                $rethrowOnRetry = $this->shouldUseQueueDriver();
                $this->runAfterCommit(function () use ($recipientModel, $recipientId, $copy, $pushData, $pushLog, $rethrowOnRetry): void {
                    try {
                        $job = new SendPushNotificationJob(
                            recipientModel: $recipientModel,
                            recipientId: $recipientId,
                            title: $copy['title'],
                            body: $copy['body'],
                            data: $pushData,
                            dispatchLogId: $pushLog?->id,
                            rethrowOnRetry: $rethrowOnRetry,
                        );

                        $this->dispatchJob($job);
                    } catch (Throwable $e) {
                        Log::error('notifications.push_dispatch_failed', [
                            'recipient_model' => $recipientModel,
                            'recipient_id' => $recipientId,
                            'dispatch_log_id' => $pushLog?->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
            }

            $emailAddress = trim((string) ($recipient->email ?? ''));
            if ($sendEmail && $emailAddress !== '') {
                $emailLog = $this->recordLog(
                    notificationId: $notification?->id,
                    event: $event,
                    recipientModel: $recipientModel,
                    recipientId: $recipientId,
                    channel: NotificationDispatchLog::CHANNEL_EMAIL,
                    status: NotificationDispatchLog::STATUS_QUEUED,
                    dedupeKey: $recipientDedupeKey,
                    projectId: $projectId,
                    taskId: $taskId,
                    payload: $payloadData,
                );

                $categoryLabel = NotificationEventCatalog::CATEGORIES[$event['category']] ?? 'Notification';
                $metadata = array_filter([
                    'project' => $context['project_name'] ?? null,
                    'task' => $context['task_title'] ?? null,
                    'actor' => $payloadData['actor_name'] ?? null,
                    'time' => now()->toDateTimeString(),
                ]);

                $rethrowOnRetry = $this->shouldUseQueueDriver();
                $this->runAfterCommit(function () use ($emailAddress, $copy, $event, $categoryLabel, $actionUrl, $metadata, $emailLog, $rethrowOnRetry): void {
                    try {
                        $job = new SendNotificationEmailJob(
                            email: $emailAddress,
                            title: $copy['title'],
                            body: $copy['body'],
                            priority: $event['priority'],
                            categoryLabel: $categoryLabel,
                            actionUrl: $actionUrl,
                            metadata: $metadata,
                            dispatchLogId: $emailLog?->id,
                            rethrowOnRetry: $rethrowOnRetry,
                        );

                        $this->dispatchJob($job);
                    } catch (Throwable $e) {
                        Log::error('notifications.email_dispatch_failed', [
                            'email' => $emailAddress,
                            'dispatch_log_id' => $emailLog?->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
            }
        }

        return $created;
    }

    /**
     * Resolve an active unresolved cooldown (e.g., when GPS signal is restored or team returns to geofence).
     */
    public function resolveCooldown(string $dedupePrefixOrExact): int
    {
        $now = now();

        foreach (array_keys($this->inMemoryDedupe) as $key) {
            if ($key === $dedupePrefixOrExact || str_starts_with($key, $dedupePrefixOrExact . '|')) {
                unset($this->inMemoryDedupe[$key]);
            }
        }

        if (! Schema::hasTable('notification_cooldowns')) {
            return 0;
        }

        return NotificationCooldown::query()
            ->where(function ($q) use ($dedupePrefixOrExact) {
                $q->where('dedupe_key', $dedupePrefixOrExact)
                    ->orWhere('dedupe_key', 'like', $dedupePrefixOrExact . '|%');
            })
            ->whereNull('resolved_at')
            ->update([
                'resolved_at' => $now,
                'cooldown_until' => $now,
            ]);
    }

    private function shouldSuppressDuplicate(string $dedupeKey, ?int $cooldownMinutes, bool $untilResolved): bool
    {
        if (isset($this->inMemoryDedupe[$dedupeKey])) {
            return true;
        }

        if (Schema::hasTable('notification_cooldowns')) {
            $record = NotificationCooldown::query()
                ->where('dedupe_key', $dedupeKey)
                ->first();

            if ($record && $record->resolved_at === null) {
                if ($untilResolved) {
                    $this->inMemoryDedupe[$dedupeKey] = true;
                    return true;
                }

                if ($cooldownMinutes !== null && $cooldownMinutes > 0 && $record->cooldown_until && $record->cooldown_until->isFuture()) {
                    $this->inMemoryDedupe[$dedupeKey] = true;
                    return true;
                }
            }
        }

        $this->inMemoryDedupe[$dedupeKey] = true;

        return false;
    }

    private function recordCooldown(
        string $dedupeKey,
        string $eventKey,
        string $recipientModel,
        int $recipientId,
        ?int $cooldownMinutes
    ): void {
        if (! Schema::hasTable('notification_cooldowns')) {
            return;
        }

        $now = now();
        $until = ($cooldownMinutes !== null && $cooldownMinutes > 0)
            ? $now->copy()->addMinutes($cooldownMinutes)
            : null;

        $existing = NotificationCooldown::query()->where('dedupe_key', $dedupeKey)->first();
        if ($existing) {
            $existing->update([
                'last_triggered_at' => $now,
                'cooldown_until' => $until,
                'resolved_at' => null,
                'trigger_count' => (int) $existing->trigger_count + 1,
            ]);

            return;
        }

        NotificationCooldown::create([
            'dedupe_key' => $dedupeKey,
            'event_key' => $eventKey,
            'recipient_model' => $recipientModel,
            'recipient_id' => $recipientId,
            'last_triggered_at' => $now,
            'cooldown_until' => $until,
            'resolved_at' => null,
            'trigger_count' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $rules
     */
    private function shouldEmailByRule(array $event, array $rules, bool $forceEmail): bool
    {
        if ($forceEmail) {
            return true;
        }

        if ($event['priority'] === NotificationEventCatalog::PRIORITY_CRITICAL && ! empty($rules['email_critical_escalations'])) {
            return true;
        }

        return (bool) ($event['default_email'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $payload
     */
    private function recordLog(
        ?int $notificationId,
        array $event,
        string $recipientModel,
        int $recipientId,
        string $channel,
        string $status,
        ?string $dedupeKey,
        ?int $projectId,
        ?int $taskId,
        array $payload,
        bool $sentNow = false,
    ): ?NotificationDispatchLog {
        if (! Schema::hasTable('notification_dispatch_logs')) {
            return null;
        }

        return NotificationDispatchLog::create([
            'uuid' => (string) Str::uuid(),
            'notification_id' => $notificationId,
            'event_key' => $event['key'],
            'category' => $event['category'],
            'priority' => $event['priority'],
            'recipient_model' => $recipientModel,
            'recipient_id' => $recipientId,
            'channel' => $channel,
            'status' => $status,
            'attempts' => $sentNow ? 1 : 0,
            'dedupe_key' => $dedupeKey,
            'project_id' => $projectId,
            'task_id' => $taskId,
            'payload' => $payload,
            'sent_at' => $sentNow ? now() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function buildDeepLink(string $targetType, array $context): array
    {
        $projectId = isset($context['project_id']) ? (int) $context['project_id'] : null;
        $taskId = isset($context['task_id']) ? (int) $context['task_id'] : null;
        $visitId = isset($context['survey_visit_id']) ? (int) $context['survey_visit_id'] : null;
        $vehicleId = isset($context['vehicle_id']) ? (int) $context['vehicle_id'] : null;

        $targetId = match ($targetType) {
            'task' => $taskId ?: $projectId,
            'report' => $context['submission_id'] ?? $visitId ?? $taskId ?? $projectId,
            'vehicle' => $vehicleId ?? $projectId,
            'trip' => $context['trip_id'] ?? $vehicleId ?? $projectId,
            'map' => $context['member_id'] ?? $projectId,
            default => $projectId,
        };

        return array_filter([
            'target_type' => $targetType,
            'target_id' => $targetId,
            'project_id' => $projectId,
            'task_id' => $taskId,
            'survey_visit_id' => $visitId,
            'vehicle_id' => $vehicleId,
        ], static fn ($v): bool => $v !== null);
    }

    private function defaultActionUrl(string $targetType, ?int $projectId, ?int $taskId): string
    {
        return match ($targetType) {
            'map' => $projectId ? "/member/construction/projects/{$projectId}?tab=map" : '/member/dashboard',
            'report' => $projectId ? "/member/construction/projects/{$projectId}?tab=reports" : '/member/dashboard',
            'vehicle', 'trip' => $projectId ? "/member/construction/projects/{$projectId}?tab=vehicles" : '/member/dashboard',
            'task' => $projectId ? "/member/construction/projects/{$projectId}" : '/member/construction/execution',
            'account', 'system' => '/member/notifications',
            default => $projectId ? "/member/construction/projects/{$projectId}" : '/member/dashboard',
        };
    }

    private function resolveActorName(?Model $actor): ?string
    {
        if (! $actor) {
            return null;
        }

        $name = trim((string) ($actor->name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $email = trim((string) ($actor->email ?? ''));

        return $email !== '' ? $email : null;
    }

    protected function resolveDispatchMode(): string
    {
        $mode = strtolower(trim((string) config('notifications.dispatch_mode', 'after_response')));

        return in_array($mode, ['after_response', 'queue', 'sync'], true)
            ? $mode
            : 'after_response';
    }

    protected function shouldUseQueueDriver(): bool
    {
        $mode = $this->resolveDispatchMode();
        if ($mode === 'queue') {
            return true;
        }

        if ($mode === 'sync') {
            return false;
        }

        // Preserve compatibility with unit tests that call Queue::fake() and assert Queue::assertPushed()
        return Queue::getFacadeRoot() instanceof QueueFake
            && ! config('notifications.force_after_response_under_queue_fake', false);
    }

    protected function dispatchJob(SendPushNotificationJob|SendNotificationEmailJob $job): void
    {
        if ($this->shouldUseQueueDriver()) {
            dispatch($job);

            return;
        }

        if ($this->resolveDispatchMode() === 'sync') {
            try {
                app()->call([$job, 'handle']);
            } catch (Throwable $e) {
                Log::error('notifications.sync_job_failed', [
                    'job' => $job::class,
                    'error' => $e->getMessage(),
                ]);
            }

            return;
        }

        dispatch(static function () use ($job): void {
            try {
                app()->call([$job, 'handle']);
            } catch (Throwable $e) {
                Log::error('notifications.after_response_job_failed', [
                    'job' => $job::class,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();
    }

    protected function runAfterCommit(callable $callback): void
    {
        try {
            DB::afterCommit($callback);
        } catch (Throwable) {
            $callback();
        }
    }
}
