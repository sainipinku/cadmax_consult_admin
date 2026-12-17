<?php

namespace App\Services\Construction;

use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\Task;
use App\Services\FirebaseNotificationService;
use App\Services\Notifications\ProjectNotificationSettingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Coordinates persistent member notifications and post-commit FCM pushes for task assignments.
 */
class TaskAssignmentNotificationService
{
    /** @var array<string, bool> */
    private array $dispatchedKeys = [];

    public function __construct(
        private readonly FirebaseNotificationService $firebaseNotificationService,
        private readonly ?ProjectNotificationSettingService $projectSettingService = null,
    ) {
    }

    /**
     * Create a web/mobile inbox notification and schedule an after-commit FCM push when a task is assigned.
     *
     * @param  array{
     *     task_key?: string,
     *     task_id?: int|null,
     *     execution_task_id?: int|null,
     *     task_code?: string|null,
     *     task_title?: string|null,
     *     task_source?: string|null,
     *     project_id?: int|null,
     *     project_name?: string|null,
     *     assignment_role?: string|null,
     *     due_date?: string|null,
     * }  $taskContext
     */
    public function notifyTaskAssigned(Member $assignee, array $taskContext, ?Model $actor = null): ?Notification
    {
        if (! $assignee->getKey()) {
            return null;
        }

        if ($assignee->status !== null && (int) $assignee->status !== Member::STATUS_ACTIVE) {
            return null;
        }

        if ($actor instanceof Member && (int) $actor->getKey() === (int) $assignee->getKey()) {
            return null;
        }

        $taskId = $taskContext['task_id'] ?? null;
        $executionTaskId = $taskContext['execution_task_id'] ?? null;
        $projectId = $taskContext['project_id'] ?? null;

        $resolvedProjectId = $projectId ? (int) $projectId : null;
        $resolvedCompanyId = isset($taskContext['company_id']) && $taskContext['company_id'] ? (int) $taskContext['company_id'] : null;

        try {
            if ($resolvedProjectId === null && $taskId && Schema::hasTable('tasks')) {
                $taskProjectId = Task::query()->whereKey((int) $taskId)->value('project_id');
                if ($taskProjectId) {
                    $resolvedProjectId = (int) $taskProjectId;
                }
            }
            if ($resolvedProjectId === null && $executionTaskId && Schema::hasTable('construction_execution_tasks')) {
                $execProjectId = ExecutionTask::query()->whereKey((int) $executionTaskId)->value('project_id');
                if ($execProjectId) {
                    $resolvedProjectId = (int) $execProjectId;
                }
            }

            if ($resolvedCompanyId === null && $resolvedProjectId !== null && Schema::hasTable('construction_projects')) {
                $projCompanyId = Project::query()->whereKey($resolvedProjectId)->value('company_id');
                if ($projCompanyId) {
                    $resolvedCompanyId = (int) $projCompanyId;
                }
            }
        } catch (\Throwable) {
            // Preserve fail-open behavior when running without an initialized DB connection.
        }

        $settingService = $this->projectSettingService ?? app(ProjectNotificationSettingService::class);
        if (! $settingService->isEnabledForProject($resolvedProjectId, 'task_assigned', $resolvedCompanyId)) {
            return null;
        }

        $projectId = $projectId ?? $resolvedProjectId;
        $taskCode = trim((string) ($taskContext['task_code'] ?? ''));
        $taskTitle = trim((string) ($taskContext['task_title'] ?? '')) ?: ($taskCode !== '' ? $taskCode : 'Assigned Task');
        $projectName = trim((string) ($taskContext['project_name'] ?? ''));
        $role = trim((string) ($taskContext['assignment_role'] ?? ''));
        $dueDate = trim((string) ($taskContext['due_date'] ?? ''));

        $canonicalTaskKey = trim((string) ($taskContext['task_key'] ?? ''));
        if ($canonicalTaskKey === '') {
            $canonicalTaskKey = $taskCode !== ''
                ? "project:{$projectId}:code:{$taskCode}"
                : 'task:' . ($taskId ?? $executionTaskId ?? $taskTitle);
        }

        $dedupeKey = $assignee->getKey() . '|' . $canonicalTaskKey;
        if (isset($this->dispatchedKeys[$dedupeKey])) {
            return null;
        }
        $this->dispatchedKeys[$dedupeKey] = true;

        $assignedByName = $this->resolveActorName($actor);
        $title = 'New Task Assigned';
        $body = $projectName !== ''
            ? "New Task Assigned: {$taskTitle} — {$projectName}. Open to view details."
            : "New Task Assigned: {$taskTitle}. Open to view details.";

        $actionUrl = $projectId
            ? "/member/construction/projects/{$projectId}"
            : '/member/construction/execution';

        $data = array_filter([
            'title' => $title,
            'message' => $body,
            'event_key' => 'task_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'task_id' => $taskId ? (int) $taskId : null,
            'execution_task_id' => $executionTaskId ? (int) $executionTaskId : null,
            'task_code' => $taskCode !== '' ? $taskCode : null,
            'task_title' => $taskTitle,
            'task_source' => $taskContext['task_source'] ?? null,
            'project_id' => $projectId ? (int) $projectId : null,
            'project_name' => $projectName !== '' ? $projectName : null,
            'assignment_role' => $role !== '' ? $role : null,
            'due_date' => $dueDate !== '' ? $dueDate : null,
            'assigned_by_name' => $assignedByName,
            'action_url' => $actionUrl,
            'deep_link' => array_filter([
                'target_type' => 'task',
                'target_id' => $taskId ? (int) $taskId : ($executionTaskId ? (int) $executionTaskId : ($projectId ? (int) $projectId : null)),
                'project_id' => $projectId ? (int) $projectId : null,
                'task_id' => $taskId ? (int) $taskId : null,
                'action_url' => $actionUrl,
            ], static fn ($v): bool => $v !== null),
        ], static fn ($value): bool => $value !== null && $value !== '');

        $notification = $this->persistNotificationRecord([
            'model' => 'member',
            'listing_id' => (int) $assignee->getKey(),
            'job_id' => null,
            'project_id' => $projectId ? (int) $projectId : null,
            'task_id' => $taskId ? (int) $taskId : null,
            'sender_type' => $actor ? $actor::class : null,
            'sender_id' => $actor ? (int) $actor->getKey() : null,
            'type' => 'task_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'event_key' => 'task_assigned',
            'status' => 'unread',
            'data' => $data,
        ]);

        $pushData = array_merge($data, [
            'type' => 'task_assigned',
            'notification_uuid' => (string) $notification->uuid,
        ]);

        $this->runAfterCommit(function () use ($assignee, $title, $body, $pushData): void {
            $this->dispatchPushCallback(function () use ($assignee, $title, $body, $pushData): void {
                try {
                    $this->firebaseNotificationService->sendToMember($assignee, $title, $body, $pushData);
                } catch (Throwable $e) {
                    Log::error('firebase.task_assigned_push_failed', [
                        'member_id' => $assignee->getKey(),
                        'error' => $e->getMessage(),
                    ]);
                }
            });
        });

        return $notification;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function persistNotificationRecord(array $attributes): Notification
    {
        return Notification::create($attributes);
    }

    protected function runAfterCommit(callable $callback): void
    {
        DB::afterCommit($callback);
    }

    protected function dispatchPushCallback(callable $callback): void
    {
        dispatch(static function () use ($callback): void {
            $callback();
        })->afterResponse();
    }

    private function resolveActorName(?Model $actor): ?string
    {
        if (! $actor) {
            return null;
        }

        $name = trim((string) ($actor->name ?? ''));

        return $name !== '' ? $name : null;
    }
}
