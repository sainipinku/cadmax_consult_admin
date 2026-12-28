<?php

namespace App\Services\Notifications;

use App\Models\Construction\Project as ConstructionProject;
use App\Models\ConstructionDocument;
use App\Models\DailyProgressReport;
use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Models\TaskAssignment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Domain coordinator mapping Track My Survey workflows onto NotificationDispatcherService.
 */
class SurveyNotificationCoordinator
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
    ) {
    }

    public function notifyProjectAssigned(Project|ConstructionProject $project, Member $member, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $this->dispatcher->dispatch(
            'project_assigned',
            [$member],
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'member_id' => $member->id,
            ],
            $actor,
            [
                'dedupe_key' => "project_assigned:project:{$project->id}:member:{$member->id}",
                'cooldown_minutes' => 10,
            ]
        );
    }

    public function notifyAssignmentResponded(
        TaskAssignment $assignment,
        string $decision,
        ?string $reason = null,
        ?Model $actor = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $task = $assignment->task;
        $project = $assignment->project ?? ($task?->project_id ? Project::query()->find($task->project_id) : null);
        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);

        if ($supervisors->isEmpty()) {
            return;
        }

        $eventKey = $decision === 'accepted' ? 'assignment_accepted' : 'assignment_rejected';
        $this->dispatcher->dispatch(
            $eventKey,
            $supervisors,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task?->id ?? $assignment->task_id,
                'task_title' => $task?->title ?? 'Assigned Task',
                'reason' => $reason,
                'actor_name' => $actor?->name ?? $assignment->assignee?->name ?? 'Surveyor',
            ],
            $actor,
            [
                'dedupe_key' => "{$eventKey}:assignment:{$assignment->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyTaskStarted(Model $task, Project|ConstructionProject|null $project = null, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $project ?? $this->resolveProjectFromTask($task);
        $recipients = $this->recipients->resolveTaskOversightRecipients($project, null, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'task_started',
            $recipients,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task->getKey(),
                'task_title' => $task->title ?? 'Task',
                'actor_name' => $actor?->name ?? 'Surveyor',
            ],
            $actor,
            [
                'dedupe_key' => 'task_started:' . $task::class . ':' . $task->getKey(),
                'cooldown_minutes' => 30,
            ]
        );
    }

    public function notifyTaskCompletedOrIncomplete(
        Model $task,
        string $outcome,
        ?string $reason = null,
        Project|ConstructionProject|null $project = null,
        ?Model $actor = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $project = $project ?? $this->resolveProjectFromTask($task);
        $eventKey = $outcome === 'incomplete' ? 'task_incomplete' : 'task_completed';
        $recipients = $eventKey === 'task_completed'
            ? $this->recipients->resolveTaskOversightRecipients($project, null, $actor)
            : $this->recipients->resolveSupervisors($project, null, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            $eventKey,
            $recipients,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task->getKey(),
                'task_title' => $task->title ?? 'Task',
                'reason' => $reason,
                'actor_name' => $actor?->name ?? 'Surveyor',
            ],
            $actor,
            [
                'dedupe_key' => "{$eventKey}:" . $task::class . ':' . $task->getKey(),
                'cooldown_minutes' => 15,
            ]
        );
    }

    public function notifyTeamReachedSite(Project|ConstructionProject $project, Member $member, array $coords = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $recipients = $this->recipients->resolveTaskOversightRecipients($project, null, $member);
        if ($recipients->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'team_reached_site',
            $recipients,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
            ], $coords),
            $member,
            [
                'dedupe_key' => "team_reached_site:project:{$project->id}:member:{$member->id}:" . now()->toDateString(),
                'cooldown_minutes' => 120,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyDailyWorkSubmitted(Project|ConstructionProject $project, ?Model $actor = null, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        if ($supervisors->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'daily_update_submitted',
            $supervisors,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'actor_name' => $actor?->name ?? 'Surveyor',
            ], $extra),
            $actor,
            [
                'dedupe_key' => "daily_update_submitted:project:{$project->id}:actor:" . ($actor?->getKey() ?? '0') . ':' . now()->toDateString(),
                'cooldown_minutes' => 10,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifySitePhotosUploaded(Project|ConstructionProject $project, int $count, ?Model $actor = null, array $extra = []): void
    {
        if (! $this->isReady() || $count <= 0) {
            return;
        }

        $recipients = $this->recipients->resolveTaskOversightRecipients($project, null, $actor);
        if ($recipients->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'new_site_photos_uploaded',
            $recipients,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'count' => $count,
                'actor_name' => $actor?->name ?? 'Surveyor',
            ], $extra),
            $actor,
            [
                'dedupe_key' => "new_site_photos_uploaded:project:{$project->id}:actor:" . ($actor?->getKey() ?? '0') . ':' . now()->format('Y-m-d-H'),
                'cooldown_minutes' => 5,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyWorkDecision(
        Project|ConstructionProject $project,
        string $decision,
        ?Member $targetMember = null,
        ?Model $actor = null,
        array $extra = []
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $targets = $targetMember
            ? collect([$targetMember])
            : $this->recipients->resolveProjectSurveyors($project, $actor);

        if ($targets->isEmpty()) {
            return;
        }

        $eventKey = $decision === 'approved' ? 'work_approved' : 'work_rejected';

        $this->dispatcher->dispatch(
            $eventKey,
            $targets,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'actor_name' => $actor?->name ?? 'Supervisor',
            ], $extra),
            $actor
        );
    }

    /**
     * @param  array<int, int>  $oldMemberIds
     * @param  array<int, int>  $newMemberIds
     */
    public function notifyTaskReassigned(Task|ExecutionTask $task, array $oldMemberIds, array $newMemberIds, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $memberIds = array_values(array_unique(array_merge($oldMemberIds, $newMemberIds)));
        $assignees = $memberIds !== [] ? Member::query()->whereIn('id', $memberIds)->get() : collect();
        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        $targets = $assignees->merge($supervisors);

        if ($targets->isEmpty()) {
            return;
        }

        $taskKey = $this->canonicalTaskDedupeKey($task, $project);

        $this->dispatcher->dispatch(
            'task_reassigned',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task instanceof Task ? $task->id : null,
                'execution_task_id' => $task instanceof ExecutionTask ? $task->id : null,
                'task_title' => $task->title,
                'old_assignee_ids' => $oldMemberIds,
                'new_assignee_ids' => $newMemberIds,
            ],
            $actor,
            [
                'dedupe_key' => "task_reassigned:{$taskKey}:" . implode(',', $newMemberIds),
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyTaskDetailsUpdated(Task|ExecutionTask $task, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $targets = $this->recipients->resolveTaskAssignees($task, $actor);
        if ($targets->isEmpty()) {
            return;
        }

        $taskKey = $this->canonicalTaskDedupeKey($task, $project);

        $this->dispatcher->dispatch(
            'task_details_updated',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task instanceof Task ? $task->id : null,
                'execution_task_id' => $task instanceof ExecutionTask ? $task->id : null,
                'task_title' => $task->title,
            ],
            $actor,
            [
                'dedupe_key' => "task_details_updated:{$taskKey}:" . now()->format('Y-m-d-H-i'),
                'cooldown_minutes' => 2,
            ]
        );
    }

    public function notifyDeadlineOrPriorityChanged(Task|ExecutionTask $task, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $targets = $this->recipients->resolveTaskAssignees($task, $actor);
        if ($targets->isEmpty()) {
            return;
        }

        $taskKey = $this->canonicalTaskDedupeKey($task, $project);
        $dueDate = $task instanceof ExecutionTask ? $task->planned_end_date : $task->end_date;

        $this->dispatcher->dispatch(
            'deadline_or_priority_changed',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task instanceof Task ? $task->id : null,
                'execution_task_id' => $task instanceof ExecutionTask ? $task->id : null,
                'task_title' => $task->title,
                'due_date' => $dueDate ? \Carbon\Carbon::parse($dueDate)->toDateString() : null,
            ],
            $actor,
            [
                'dedupe_key' => "deadline_or_priority_changed:{$taskKey}:" . now()->format('Y-m-d-H-i'),
                'cooldown_minutes' => 2,
            ]
        );
    }

    public function notifyTaskCancelled(Task|ExecutionTask $task, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $targets = $this->recipients->resolveTaskAssignees($task, $actor);
        if ($targets->isEmpty()) {
            return;
        }

        $taskKey = $this->canonicalTaskDedupeKey($task, $project);

        $this->dispatcher->dispatch(
            'task_cancelled',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task instanceof Task ? $task->id : null,
                'execution_task_id' => $task instanceof ExecutionTask ? $task->id : null,
                'task_title' => $task->title,
            ],
            $actor,
            [
                'dedupe_key' => "task_cancelled:{$taskKey}",
                'cooldown_minutes' => 60,
            ]
        );
    }

    private function canonicalTaskDedupeKey(Task|ExecutionTask $task, ?Project $project): string
    {
        $taskCode = trim((string) ($task->task_code ?? ''));
        if ($taskCode !== '') {
            return "project:{$project?->id}:code:{$taskCode}";
        }

        return $task instanceof ExecutionTask
            ? "execution_task:{$task->id}"
            : "task:{$task->id}";
    }

    public function notifyTaskPausedOrResumed(Model $task, string $action, ?string $reason = null, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        if ($supervisors->isEmpty()) {
            return;
        }

        $eventKey = $action === 'resumed' ? 'task_resumed' : 'task_paused';

        $this->dispatcher->dispatch(
            $eventKey,
            $supervisors,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task->getKey(),
                'task_title' => $task->title ?? 'Task',
                'reason' => $reason,
                'actor_name' => $actor?->name ?? 'Surveyor',
            ],
            $actor,
            [
                'dedupe_key' => "{$eventKey}:" . $task::class . ':' . $task->getKey() . ':' . now()->format('Y-m-d-H-i'),
                'cooldown_minutes' => 2,
            ]
        );
    }

    public function notifyCompletionConfirmed(Task $task, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $this->resolveProjectFromTask($task);
        $targets = $this->recipients->resolveTaskAssignees($task, $actor);
        if ($targets->isEmpty() && $project) {
            $targets = $this->recipients->resolveProjectSurveyors($project, $actor);
        }
        if ($targets->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'completion_confirmed',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'task_id' => $task->id,
                'task_title' => $task->title,
            ],
            $actor,
            [
                'dedupe_key' => "completion_confirmed:task:{$task->id}",
                'cooldown_minutes' => 60,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyDailyWorkStarted(Project|ConstructionProject $project, Member $actor, int $dayNumber = 1, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $oversightRecipients = $this->recipients->resolveTaskOversightRecipients($project, null, $actor);
        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        if ($oversightRecipients->isEmpty() && $supervisors->isEmpty()) {
            return;
        }

        $today = now('Asia/Kolkata')->toDateString();

        if ($oversightRecipients->isNotEmpty()) {
            $this->dispatcher->dispatch(
                'daily_work_started',
                $oversightRecipients,
                array_merge([
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'member_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'day_number' => $dayNumber,
                ], $extra),
                $actor,
                [
                    'dedupe_key' => "daily_work_started:project:{$project->id}:member:{$actor->id}:{$today}",
                    'cooldown_minutes' => 720,
                ]
            );
        }

        if ($dayNumber >= 2 && $supervisors->isNotEmpty()) {
            $this->dispatcher->dispatch(
                'multi_day_work_continued',
                $supervisors,
                array_merge([
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'member_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'day_number' => $dayNumber,
                ], $extra),
                $actor,
                [
                    'dedupe_key' => "multi_day_work_continued:project:{$project->id}:day:{$dayNumber}:{$today}",
                    'cooldown_minutes' => 1440,
                ]
            );
        }
    }

    public function notifyDailyReportDecision(DailyProgressReport $report, string $decision, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $report->project_id ? Project::query()->find($report->project_id) : null;
        $submitter = $report->submitted_by_member_id
            ? Member::query()->find($report->submitted_by_member_id)
            : null;

        $targets = $submitter
            ? collect([$submitter])
            : ($project ? $this->recipients->resolveProjectSurveyors($project, $actor) : collect());

        if ($targets->isEmpty()) {
            return;
        }

        $eventKey = match ($decision) {
            'approved' => 'daily_report_approved',
            'correction_requested', 'revision_requested' => 'correction_requested',
            default => 'daily_report_rejected',
        };

        $this->dispatcher->dispatch(
            $eventKey,
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'submission_id' => $report->id,
                'reason' => $report->review_notes,
            ],
            $actor,
            [
                'dedupe_key' => "{$eventKey}:dpr:{$report->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyNewDocumentUploaded(ConstructionDocument $document): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $document->project_id ? Project::query()->find($document->project_id) : null;
        $uploader = $this->resolveUploadedBy($document);
        $recipients = $this->recipients->resolveTaskOversightRecipients($project, $document->company_id ? (int) $document->company_id : null, $uploader);

        if ($recipients->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'new_document_uploaded',
            $recipients,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $document->company_id ?? $project?->company_id,
                'document_id' => $document->id,
                'document_name' => $document->original_name ?? $document->file_name ?? 'Document',
                'actor_name' => $uploader?->name ?? 'Team Member',
            ],
            $uploader,
            [
                'dedupe_key' => "new_document_uploaded:doc:{$document->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyUploadFailed(Member $uploader, Project|ConstructionProject|null $project = null, ?string $reason = null, ?string $fileName = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $oversightRecipients = $project
            ? $this->recipients->resolveTaskOversightRecipients($project, null, $uploader)
            : collect();
        $recipients = collect([$uploader])->merge($oversightRecipients);

        $this->dispatcher->dispatch(
            'photo_document_upload_failed',
            $recipients,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'document_name' => $fileName,
                'actor_name' => $uploader->name,
                'reason' => $reason ?? 'Upload failed',
            ],
            $uploader,
            [
                'allow_self' => true,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyRequiredPhotosMissing(Member $surveyor, Project|ConstructionProject $project, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $this->dispatcher->dispatch(
            'required_photos_missing',
            [$surveyor],
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
            ], $extra),
            null,
            [
                'allow_self' => true,
                'dedupe_key' => "required_photos_missing:project:{$project->id}:member:{$surveyor->id}:" . now()->toDateString(),
                'cooldown_minutes' => 15,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyFieldDocumentationSubmitted(Project|ConstructionProject $project, ?Model $actor = null, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        if ($supervisors->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'field_documentation_submitted',
            $supervisors,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'actor_name' => $actor?->name ?? 'Surveyor',
            ], $extra),
            $actor,
            [
                'dedupe_key' => "field_documentation_submitted:project:{$project->id}:actor:" . ($actor?->getKey() ?? '0') . ':' . now()->format('Y-m-d-H'),
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyDocumentReviewed(ConstructionDocument $document, string $decision, ?string $notes = null, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $uploader = $this->resolveUploadedBy($document);
        if (! $uploader) {
            return;
        }

        $project = $document->project_id ? Project::query()->find($document->project_id) : null;
        $eventKey = $decision === 'correction_required'
            ? 'document_correction_required'
            : 'document_reviewed';

        $this->dispatcher->dispatch(
            $eventKey,
            [$uploader],
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $document->company_id ?? $project?->company_id,
                'document_id' => $document->id,
                'document_name' => $document->original_name ?? $document->file_name ?? 'Document',
                'reason' => $notes,
            ],
            $actor,
            [
                'dedupe_key' => "{$eventKey}:doc:{$document->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    private function resolveUploadedBy(ConstructionDocument $document): ?Model
    {
        if (! $document->uploaded_by_id) {
            return null;
        }

        $type = strtolower((string) $document->uploaded_by_type);
        if (str_contains($type, 'superadmin') || str_contains($type, 'super_admin')) {
            return SuperAdmin::query()->find($document->uploaded_by_id);
        }

        return Member::query()->find($document->uploaded_by_id);
    }

    private function resolveProjectFromTask(Model $task): ?Project
    {
        $projectId = $task->project_id ?? null;
        if (! $projectId && $task instanceof ExecutionTask) {
            $projectId = $task->project_id ?? null;
        }

        return $projectId ? Project::query()->find($projectId) : null;
    }

    public function notifyProjectCompletionSubmitted(Project|ConstructionProject $project, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $supervisors = $this->recipients->resolveSupervisors($project, null, $actor);
        if ($supervisors->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'project_completion_submitted',
            $supervisors,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'actor_name' => $actor?->name ?? 'Survey Team',
            ],
            $actor,
            [
                'dedupe_key' => "project_completion_submitted:project:{$project->id}",
                'cooldown_minutes' => 30,
            ]
        );
    }

    public function notifyProjectCompletionApproved(Project|ConstructionProject $project, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $team = $this->recipients->resolveProjectTeam($project, $actor);
        if ($team->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'project_completion_approved',
            $team,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'actor_name' => $actor?->name ?? 'Supervisor',
            ],
            $actor,
            [
                'dedupe_key' => "project_completion_approved:project:{$project->id}",
                'cooldown_minutes' => 60,
            ]
        );
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications');
    }
}
