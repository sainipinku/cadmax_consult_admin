<?php

namespace App\Services\Construction;

use App\Models\AttendanceRecord;
use App\Models\DailyProgressItem;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\SuperAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConstructionExecutionService
{
    public function __construct(
        private readonly ConstructionActivityService $activityService,
        private readonly ConstructionDocumentService $documentService
    ) {
    }

    public function createPlan(Project $project, array $validated, ?Model $actor, ?Request $request = null): ExecutionPlan
    {
        return DB::transaction(function () use ($project, $validated, $actor, $request) {
            $plan = ExecutionPlan::create([
                'project_id' => $project->id,
                'plan_code' => 'EXP-' . str_pad((string) ((ExecutionPlan::max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'planned_start_date' => $validated['planned_start_date'] ?? null,
                'planned_end_date' => $validated['planned_end_date'] ?? null,
                'planned_progress_percent' => 0,
                'actual_progress_percent' => 0,
                'created_by_type' => $actor ? $actor::class : null,
                'created_by_id' => $actor?->getKey(),
                'approved_by_type' => $validated['status'] === 'active' && $actor ? $actor::class : null,
                'approved_by_id' => $validated['status'] === 'active' ? $actor?->getKey() : null,
                'approved_at' => $validated['status'] === 'active' ? now() : null,
                'status' => $validated['status'],
            ]);

            if (in_array($project->current_stage, ['ready_for_construction', 'drawing_approval_pending'], true)) {
                $project->update(['current_stage' => 'execution_planned']);
            }

            $this->activityService->log(
                module: 'execution_plan',
                action: 'created',
                actor: $actor,
                reference: $plan,
                companyId: $project->company_id,
                projectId: $project->id,
                request: $request
            );

            return $plan;
        });
    }

    public function updatePlan(ExecutionPlan $plan, array $validated, ?Model $actor, ?Request $request = null): ExecutionPlan
    {
        return DB::transaction(function () use ($plan, $validated, $actor, $request) {
            $project = $plan->project;

            // Only update master-data fields. Workflow status, progress, and
            // lifecycle state are intentionally excluded and remain untouched.
            $plan->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'planned_start_date' => $validated['planned_start_date'] ?? null,
                'planned_end_date' => $validated['planned_end_date'] ?? null,
            ]);

            $this->activityService->log(
                module: 'execution_plan',
                action: 'updated',
                actor: $actor,
                reference: $plan,
                companyId: $project->company_id,
                projectId: $project->id,
                request: $request
            );

            return $plan;
        });
    }

    public function createTask(Project $project, array $validated, ?Model $actor, ?Request $request = null): ExecutionTask
    {
        return DB::transaction(function () use ($project, $validated, $actor, $request) {
            $this->ensurePlanBelongsToProject($project, (int) $validated['execution_plan_id']);

            if (!empty($validated['parent_task_id'])) {
                $this->ensureTaskBelongsToProject($project, (int) $validated['parent_task_id'], 'parent_task_id');
            }

            if (!empty($validated['supervisor_member_id'])) {
                $this->ensureMemberBelongsToProject($project, (int) $validated['supervisor_member_id'], 'supervisor_member_id');
            }

            $task = ExecutionTask::create([
                'project_id' => $project->id,
                'execution_plan_id' => $validated['execution_plan_id'],
                'parent_task_id' => $validated['parent_task_id'] ?? null,
                'task_code' => 'EXT-' . str_pad((string) ((ExecutionTask::max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'planned_start_date' => $validated['planned_start_date'] ?? null,
                'planned_end_date' => $validated['planned_end_date'] ?? null,
                'priority' => $validated['priority'],
                'planned_quantity' => $validated['planned_quantity'] ?? null,
                'completed_quantity' => 0,
                'unit' => $validated['unit'] ?? null,
                'progress_percent' => 0,
                'requires_daily_update' => (bool) ($validated['requires_daily_update'] ?? true),
                'requires_gps_verification' => (bool) ($validated['requires_gps_verification'] ?? true),
                'supervisor_member_id' => $validated['supervisor_member_id'] ?? null,
                'status' => 'planned',
            ]);

            foreach ($validated['assignee_member_ids'] ?? [] as $memberId) {
                $this->assignTask(
                    $task,
                    [
                        'member_id' => $memberId,
                        'assignment_role' => $this->normalizeAssignmentRole($validated['primary_assignment_role'] ?? null),
                        'assigned_from' => $validated['planned_start_date'] ?? null,
                        'assigned_to' => $validated['planned_end_date'] ?? null,
                        'is_primary' => count($validated['assignee_member_ids']) === 1,
                    ],
                    $actor,
                    $request
                );
            }

            $this->activityService->log(
                module: 'execution_task',
                action: 'created',
                actor: $actor,
                reference: $task,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: ['assignee_count' => count($validated['assignee_member_ids'] ?? [])],
                request: $request
            );

            return $task;
        });
    }

    public function updateTask(ExecutionTask $task, array $validated, ?Model $actor, ?Request $request = null): ExecutionTask
    {
        return DB::transaction(function () use ($task, $validated, $actor, $request) {
            $project = $task->project;

            if (!empty($validated['supervisor_member_id'])) {
                $this->ensureMemberBelongsToProject($project, (int) $validated['supervisor_member_id'], 'supervisor_member_id');
            }

            // Only update master-data fields. Workflow-controlled fields such as
            // progress_percent, completed_quantity, status, and actual dates are
            // intentionally excluded and remain untouched.
            $task->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'planned_start_date' => $validated['planned_start_date'] ?? null,
                'planned_end_date' => $validated['planned_end_date'] ?? null,
                'priority' => $validated['priority'],
                'planned_quantity' => $validated['planned_quantity'] ?? null,
                'unit' => $validated['unit'] ?? null,
                'supervisor_member_id' => $validated['supervisor_member_id'] ?? null,
            ]);

            // Sync assignee pivot without touching member master data or roles.
            $currentAssigneeIds = $task->assignees()->pluck('member_id')->all();
            $newAssigneeIds = $validated['assignee_member_ids'] ?? [];

            foreach (array_diff($currentAssigneeIds, $newAssigneeIds) as $removeId) {
                $task->assignees()->where('member_id', $removeId)->delete();
            }

            foreach ($newAssigneeIds as $memberId) {
                $this->ensureMemberBelongsToProject($project, (int) $memberId, 'assignee_member_ids');
                $this->assignTask(
                    $task,
                    [
                        'member_id' => $memberId,
                        'assignment_role' => $this->normalizeAssignmentRole($validated['primary_assignment_role'] ?? null),
                        'assigned_from' => $validated['planned_start_date'] ?? null,
                        'assigned_to' => $validated['planned_end_date'] ?? null,
                        'is_primary' => count($newAssigneeIds) === 1,
                    ],
                    $actor,
                    $request
                );
            }

            $this->activityService->log(
                module: 'execution_task',
                action: 'updated',
                actor: $actor,
                reference: $task,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: ['assignee_count' => count($newAssigneeIds)],
                request: $request
            );

            return $task;
        });
    }

    public function assignTask(ExecutionTask $task, array $validated, ?Model $actor, ?Request $request = null): ExecutionTaskAssignee
    {
        $this->ensureMemberBelongsToProject($task->project, (int) $validated['member_id'], 'member_id');

        $wasActive = ExecutionTaskAssignee::query()
            ->where('execution_task_id', $task->id)
            ->where('member_id', $validated['member_id'])
            ->where('status', 'active')
            ->exists();

        $assignment = ExecutionTaskAssignee::updateOrCreate(
            [
                'execution_task_id' => $task->id,
                'member_id' => $validated['member_id'],
            ],
            [
                'project_id' => $task->project_id,
                'assignment_role' => $this->normalizeAssignmentRole($validated['assignment_role'] ?? null),
                'assigned_from' => $validated['assigned_from'] ?? null,
                'assigned_to' => $validated['assigned_to'] ?? null,
                'is_primary' => (bool) ($validated['is_primary'] ?? false),
                'assigned_by_type' => $actor ? $actor::class : null,
                'assigned_by_id' => $actor?->getKey(),
                'status' => 'active',
            ]
        );

        $this->activityService->log(
            module: 'execution_task_assignment',
            action: 'assigned',
            actor: $actor,
            reference: $assignment,
            projectId: $task->project_id,
            request: $request
        );

        if (! $wasActive && ($assignee = Member::query()->find($validated['member_id']))) {
            $project = $task->project;
            app(TaskAssignmentNotificationService::class)->notifyTaskAssigned($assignee, [
                'task_key' => $task->task_code
                    ? "project:{$task->project_id}:code:{$task->task_code}"
                    : 'execution_task:' . $task->id,
                'execution_task_id' => $task->id,
                'task_code' => $task->task_code,
                'task_title' => $task->title,
                'task_source' => 'execution',
                'project_id' => $task->project_id,
                'project_name' => $project?->name,
                'assignment_role' => $assignment->assignment_role,
                'due_date' => $validated['assigned_to'] ?? ($task->planned_end_date ? \Illuminate\Support\Carbon::parse($task->planned_end_date)->toDateString() : null),
            ], $actor);
        }

        return $assignment;
    }

    public function submitDailyProgress(Project $project, array $validated, ?Model $actor, ?Request $request = null): DailyProgressReport
    {
        return DB::transaction(function () use ($project, $validated, $actor, $request) {
            if (!empty($validated['execution_task_id'])) {
                $this->ensureTaskBelongsToProject($project, (int) $validated['execution_task_id'], 'execution_task_id');
            }

            foreach ($validated['items'] ?? [] as $index => $item) {
                if (!empty($item['execution_task_id'])) {
                    $this->ensureTaskBelongsToProject(
                        $project,
                        (int) $item['execution_task_id'],
                        "items.{$index}.execution_task_id"
                    );
                }
            }

            $supportingDocumentId = null;
            if (!empty($validated['supporting_document']) && $validated['supporting_document'] instanceof UploadedFile) {
                $document = $this->documentService->storeDocument(
                    documentable: $project,
                    actor: $actor,
                    folder: 'construction/execution/dprs',
                    file: $validated['supporting_document'],
                    companyId: $project->company_id,
                    projectId: $project->id
                );

                $supportingDocumentId = $document->id;
            }

            $report = DailyProgressReport::create([
                'project_id' => $project->id,
                'execution_task_id' => $validated['execution_task_id'] ?? null,
                'report_date' => $validated['report_date'],
                'submitted_by_member_id' => $actor?->getKey(),
                'submitted_at' => now(),
                'summary' => $validated['summary'] ?? null,
                'work_completed' => $validated['work_completed'] ?? null,
                'blockers' => $validated['blockers'] ?? null,
                'workforce_count' => (int) ($validated['workforce_count'] ?? 0),
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'gps_accuracy_meters' => $validated['gps_accuracy_meters'] ?? null,
                'weather_summary' => $validated['weather_summary'] ?? null,
                'supporting_document_id' => $supportingDocumentId,
                'status' => 'submitted',
            ]);

            foreach ($validated['items'] ?? [] as $item) {
                DailyProgressItem::create([
                    'project_id' => $project->id,
                    'daily_progress_report_id' => $report->id,
                    'execution_task_id' => $item['execution_task_id'] ?? $validated['execution_task_id'] ?? null,
                    'title' => $item['title'],
                    'description' => $item['description'] ?? null,
                    'unit' => $item['unit'] ?? null,
                    'planned_quantity' => $item['planned_quantity'] ?? null,
                    'completed_quantity' => $item['completed_quantity'] ?? 0,
                    'percent_complete' => $item['percent_complete'] ?? 0,
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            if ($report->execution_task_id) {
                $task = ExecutionTask::find($report->execution_task_id);
                if ($task) {
                    $task->update([
                        'actual_start_date' => $task->actual_start_date ?: $report->report_date,
                        'status' => 'in_progress',
                    ]);
                }
            }

            if (in_array($project->current_stage, ['ready_for_construction', 'execution_planned'], true)) {
                $project->update(['current_stage' => 'construction_in_progress']);
            }

            $this->refreshPlanProgress($project);

            $this->activityService->log(
                module: 'daily_progress_report',
                action: 'submitted',
                actor: $actor,
                reference: $report,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: ['item_count' => count($validated['items'] ?? [])],
                request: $request
            );

            return $report->load(['items', 'supportingDocument']);
        });
    }

    public function reviewDailyProgress(DailyProgressReport $report, array $validated, ?Model $actor, ?Request $request = null): DailyProgressReport
    {
        $report->update([
            'status' => $validated['status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_by_member_id' => $actor?->getKey(),
            'reviewed_at' => now(),
        ]);

        $this->activityService->log(
            module: 'daily_progress_report',
            action: $validated['status'],
            actor: $actor,
            reference: $report,
            companyId: $report->project->company_id,
            projectId: $report->project_id,
            request: $request
        );

        return $report;
    }

    public function checkInAttendance(Project $project, array $validated, Model $actor, ?Request $request = null): AttendanceRecord
    {
        if (!empty($validated['execution_task_id'])) {
            $this->ensureTaskBelongsToProject($project, (int) $validated['execution_task_id'], 'execution_task_id');
        }

        $attendance = AttendanceRecord::updateOrCreate(
            [
                'project_id' => $project->id,
                'member_id' => $actor->getKey(),
                'attendance_date' => $validated['attendance_date'],
            ],
            [
                'execution_task_id' => $validated['execution_task_id'] ?? null,
                'check_in_at' => \App\Support\IstTime::now(),
                'check_in_latitude' => $validated['check_in_latitude'] ?? null,
                'check_in_longitude' => $validated['check_in_longitude'] ?? null,
                'gps_accuracy_meters' => $validated['gps_accuracy_meters'] ?? null,
                'attendance_type' => $validated['attendance_type'] ?? 'present',
                'notes' => $validated['notes'] ?? null,
                'status' => 'pending',
            ]
        );

        $this->activityService->log(
            module: 'attendance',
            action: 'check_in',
            actor: $actor,
            reference: $attendance,
            companyId: $project->company_id,
            projectId: $project->id,
            request: $request
        );

        if ($actor instanceof \App\Models\Member) {
            \App\Models\EmployeeLocation::recordIfValid(
                $actor,
                $validated['check_in_latitude'] ?? null,
                $validated['check_in_longitude'] ?? null,
                $validated['gps_accuracy_meters'] ?? null,
                $attendance->check_in_at ?? now()
            );
        }

        return $attendance;
    }

    public function checkOutAttendance(AttendanceRecord $attendance, array $validated, Model $actor, ?Request $request = null): AttendanceRecord
    {
        $attendance->update([
            'check_out_at' => \App\Support\IstTime::now(),
            'check_out_latitude' => $validated['check_out_latitude'] ?? null,
            'check_out_longitude' => $validated['check_out_longitude'] ?? null,
            'gps_accuracy_meters' => $validated['gps_accuracy_meters'] ?? $attendance->gps_accuracy_meters,
            'notes' => $validated['notes'] ?? $attendance->notes,
        ]);

        $this->activityService->log(
            module: 'attendance',
            action: 'check_out',
            actor: $actor,
            reference: $attendance,
            companyId: $attendance->project->company_id,
            projectId: $attendance->project_id,
            request: $request
        );

        if ($actor instanceof \App\Models\Member) {
            \App\Models\EmployeeLocation::recordIfValid(
                $actor,
                $validated['check_out_latitude'] ?? null,
                $validated['check_out_longitude'] ?? null,
                $validated['gps_accuracy_meters'] ?? null,
                $attendance->check_out_at ?? now()
            );
        }

        return $attendance;
    }

    public function reviewAttendance(AttendanceRecord $attendance, array $validated, ?Model $actor, ?Request $request = null): AttendanceRecord
    {
        $attendance->update([
            'status' => $validated['status'],
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_by_member_id' => $actor?->getKey(),
            'reviewed_at' => now(),
        ]);

        $this->activityService->log(
            module: 'attendance',
            action: $validated['status'],
            actor: $actor,
            reference: $attendance,
            companyId: $attendance->project->company_id,
            projectId: $attendance->project_id,
            request: $request
        );

        return $attendance;
    }

    public function updateTaskProgress(ExecutionTask $task, array $validated, Model $actor, ?Request $request = null): ExecutionTask
    {
        $progress = max(0, min(100, (float) ($validated['progress_percent'] ?? $task->progress_percent)));
        $completedQuantity = $validated['completed_quantity'] ?? $task->completed_quantity;
        $status = $validated['status'] ?? ($progress >= 100 ? 'completed' : 'in_progress');

        $task->update([
            'actual_start_date' => $task->actual_start_date ?: now()->toDateString(),
            'actual_end_date' => $status === 'completed' ? now()->toDateString() : null,
            'completed_quantity' => $completedQuantity,
            'progress_percent' => $progress,
            'status' => $status,
        ]);

        $this->refreshPlanProgress($task->project);

        $this->activityService->log(
            module: 'execution_task',
            action: 'progress_updated',
            actor: $actor,
            reference: $task,
            companyId: $task->project->company_id,
            projectId: $task->project_id,
            request: $request
        );

        return $task;
    }

    public function refreshPlanProgress(Project $project): void
    {
        foreach ($project->executionPlans()->with('tasks')->get() as $plan) {
            $averageProgress = (float) $plan->tasks()->avg('progress_percent');
            $plan->update([
                'actual_progress_percent' => round($averageProgress, 2),
                'status' => $averageProgress >= 100 ? 'completed' : ($averageProgress > 0 ? 'active' : $plan->status),
            ]);
        }
    }

    private function ensurePlanBelongsToProject(Project $project, int $planId): void
    {
        $belongsToProject = ExecutionPlan::whereKey($planId)
            ->where('project_id', $project->id)
            ->exists();

        if (!$belongsToProject) {
            throw ValidationException::withMessages([
                'execution_plan_id' => 'The selected execution plan does not belong to the chosen project.',
            ]);
        }
    }

    private function ensureTaskBelongsToProject(Project $project, int $taskId, string $field): void
    {
        $belongsToProject = ExecutionTask::whereKey($taskId)
            ->where('project_id', $project->id)
            ->exists();

        if (!$belongsToProject) {
            throw ValidationException::withMessages([
                $field => 'The selected task does not belong to the chosen project.',
            ]);
        }
    }

    private function ensureMemberBelongsToProject(Project $project, int $memberId, string $field): void
    {
        $belongsToProject = ProjectTeamMember::where('project_id', $project->id)
            ->where('member_id', $memberId)
            ->where('status', 'active')
            ->exists();

        if (!$belongsToProject) {
            if ($this->memberBelongsToProjectCompany($project, $memberId)) {
                $supervisorRoleId = ConstructionRole::where('slug', 'supervisor')->value('id')
                    ?? ConstructionRole::where('slug', 'project_admin')->value('id');

                ProjectTeamMember::updateOrCreate(
                    [
                        'project_id' => $project->id,
                        'member_id' => $memberId,
                    ],
                    [
                        'role_id' => $supervisorRoleId,
                        'status' => 'active',
                        'is_primary' => false,
                    ]
                );
                return;
            }

            throw ValidationException::withMessages([
                $field => 'The selected member is not assigned to the chosen project.',
            ]);
        }
    }

    private function memberBelongsToProjectCompany(Project $project, int $memberId): bool
    {
        $member = Member::find($memberId);
        if (!$member) {
            return false;
        }

        $companyId = $project->company_id;
        if (!$companyId && in_array($project->created_by_type, [SuperAdmin::class, 'App\Models\SuperAdmin', '\\App\\Models\\SuperAdmin'], true)) {
            $companyId = SuperAdmin::where('id', $project->created_by_id)->value('company_id');
        }

        $company = $project->company ?: ($companyId ? Company::find($companyId) : null);

        // If member explicitly has a company_name that belongs to another company, return false
        if (!empty($member->company_name) && $company) {
            if ($member->company_name !== $company->name && $member->company_name !== $company->legal_name) {
                return false;
            }
        }

        $companySuperAdminIds = SuperAdmin::query()
            ->when($companyId, fn($q) => $q->where('company_id', $companyId))
            ->pluck('id')
            ->toArray();

        // 1. Is the member created by a company SuperAdmin?
        if (!empty($companySuperAdminIds) && in_array((int) $member->created_by, $companySuperAdminIds, true)) {
            return true;
        }

        // 2. Is the member the SuperAdmin themselves (linked by email or phone)?
        if (!empty($companySuperAdminIds) && SuperAdmin::whereIn('id', $companySuperAdminIds)
            ->where(function ($q) use ($member) {
                $hasClause = false;
                if (!empty($member->email)) {
                    $q->where('email', $member->email);
                    $hasClause = true;
                }
                if (!empty($member->phone)) {
                    if ($hasClause) {
                        $q->orWhere('phone', $member->phone);
                    } else {
                        $q->where('phone', $member->phone);
                        $hasClause = true;
                    }
                }
                if (!$hasClause) {
                    $q->whereRaw('1 = 0');
                }
            })->exists()) {
            return true;
        }

        // 3. Is the member's company_name matching the project's company?
        if ($company && !empty($company->name) && $member->company_name === $company->name) {
            return true;
        }
        if ($company && !empty($company->legal_name) && $member->company_name === $company->legal_name) {
            return true;
        }

        // 4. Was the member created by an Admin of this company?
        if (!empty($companySuperAdminIds)) {
            $adminIds = Member::whereIn('created_by', $companySuperAdminIds)
                ->where(function ($q) {
                    $q->whereJsonContains('roles', 1)
                        ->orWhereJsonContains('roles', '1')
                        ->orWhereJsonContains('roles', 'admin')
                        ->orWhere('registration_source', 'admin_created');
                })
                ->pluck('id')
                ->toArray();

            if (!empty($adminIds) && in_array((int) $member->created_by, $adminIds, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize an optional assignment role string, returning null when blank.
     */
    private function normalizeAssignmentRole(mixed $role): ?string
    {
        if ($role === null) {
            return null;
        }

        $trimmed = trim((string) $role);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Resolve a valid, existing project for mobile attendance check-in.
     * Ignores stale/nonexistent project IDs and filters all fallbacks against active projects.
     *
     * @param  array<int, int>  $accessibleProjectIds
     * @return array{project: ?Project, error: ?string, error_code: ?string, status: int}
     */
    public function resolveCheckInProjectForMember(
        Member $member,
        mixed $requestedProjectId = null,
        array $accessibleProjectIds = []
    ): array {
        $companyIds = $this->resolveMemberCompanyIds($member);
        $validAccessibleIds = $this->filterExistingProjectIds($accessibleProjectIds);

        if (is_numeric($requestedProjectId) && (int) $requestedProjectId > 0) {
            $requestedProject = Project::query()->find((int) $requestedProjectId);
            if ($requestedProject) {
                $isAuthorized = $companyIds === []
                    || in_array((int) $requestedProject->company_id, $companyIds, true)
                    || $this->memberBelongsToProjectCompany($requestedProject, (int) $member->getKey())
                    || in_array((int) $requestedProject->id, $validAccessibleIds, true);

                if (!$isAuthorized) {
                    return [
                        'project' => null,
                        'error' => 'You do not have access to the selected project.',
                        'error_code' => 'PROJECT_ACCESS_DENIED',
                        'status' => 403,
                    ];
                }

                return [
                    'project' => $requestedProject,
                    'error' => null,
                    'error_code' => null,
                    'status' => 200,
                ];
            }
        }

        $activeProjectsSubquery = Project::query()->select('id');

        $teamProjectId = ProjectTeamMember::query()
            ->where('member_id', $member->getKey())
            ->where(function ($q) {
                $q->whereNull('status')
                    ->orWhereNotIn('status', ['inactive', 'removed', 'disabled', '0']);
            })
            ->whereIn('project_id', $activeProjectsSubquery)
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->value('project_id');

        if ($teamProjectId && ($project = Project::find((int) $teamProjectId))) {
            return ['project' => $project, 'error' => null, 'error_code' => null, 'status' => 200];
        }

        $roleProjectId = MemberRoleAssignment::query()
            ->where('member_id', $member->getKey())
            ->where('status', 1)
            ->whereNotNull('project_id')
            ->whereIn('project_id', Project::query()->select('id'))
            ->orderByDesc('id')
            ->value('project_id');

        if ($roleProjectId && ($project = Project::find((int) $roleProjectId))) {
            return ['project' => $project, 'error' => null, 'error_code' => null, 'status' => 200];
        }

        $draftingProjectId = DraftingJob::query()
            ->where('assigned_to_member_id', $member->getKey())
            ->whereIn('project_id', Project::query()->select('id'))
            ->orderByDesc('id')
            ->value('project_id');

        if ($draftingProjectId && ($project = Project::find((int) $draftingProjectId))) {
            return ['project' => $project, 'error' => null, 'error_code' => null, 'status' => 200];
        }

        if ($validAccessibleIds !== [] && ($project = Project::find($validAccessibleIds[0]))) {
            return ['project' => $project, 'error' => null, 'error_code' => null, 'status' => 200];
        }

        if ($companyIds !== []) {
            $companyProject = Project::query()
                ->whereIn('company_id', $companyIds)
                ->orderBy('id')
                ->first();

            if ($companyProject) {
                return ['project' => $companyProject, 'error' => null, 'error_code' => null, 'status' => 200];
            }

            return [
                'project' => null,
                'error' => 'No active project found to record check-in. Please ask an admin to create or assign a project first.',
                'error_code' => 'NO_ACTIVE_PROJECT_FOR_CHECKIN',
                'status' => 422,
            ];
        }

        $fallbackProject = Project::query()->orderBy('id')->first();
        if ($fallbackProject) {
            return ['project' => $fallbackProject, 'error' => null, 'error_code' => null, 'status' => 200];
        }

        return [
            'project' => null,
            'error' => 'No active project found to record check-in. Please ask an admin to create or assign a project first.',
            'error_code' => 'NO_ACTIVE_PROJECT_FOR_CHECKIN',
            'status' => 422,
        ];
    }

    /**
     * Validate that an optional execution_task_id exists and belongs to the check-in project.
     */
    public function resolveValidExecutionTaskId(int $projectId, mixed $executionTaskId): ?int
    {
        if (!is_numeric($executionTaskId) || (int) $executionTaskId <= 0) {
            return null;
        }

        $exists = ExecutionTask::query()
            ->where('id', (int) $executionTaskId)
            ->where('project_id', $projectId)
            ->exists();

        return $exists ? (int) $executionTaskId : null;
    }

    /**
     * @param  array<int, mixed>  $candidateIds
     * @return array<int, int>
     */
    private function filterExistingProjectIds(array $candidateIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $candidateIds))));
        if ($ids === []) {
            return [];
        }

        return Project::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /**
     * Resolve company IDs associated with a Member via direct link, creator, company name, or active roles.
     *
     * @return array<int, int>
     */
    private function resolveMemberCompanyIds(Member $member): array
    {
        $companyIds = [];

        if (!empty($member->company_id)) {
            $companyIds[] = (int) $member->company_id;
        }

        if ($member->created_by) {
            $creatorCompanyId = SuperAdmin::where('id', $member->created_by)->value('company_id');
            if ($creatorCompanyId) {
                $companyIds[] = (int) $creatorCompanyId;
            }
        }

        if (!empty($member->company_name)) {
            $matched = Company::query()
                ->where('name', $member->company_name)
                ->orWhere('legal_name', $member->company_name)
                ->pluck('id')
                ->all();
            foreach ($matched as $cid) {
                $companyIds[] = (int) $cid;
            }
        }

        $roleCompanyIds = MemberRoleAssignment::query()
            ->where('construction_member_role_assignments.member_id', $member->getKey())
            ->where('construction_member_role_assignments.status', 1)
            ->join('construction_roles', 'construction_roles.id', '=', 'construction_member_role_assignments.role_id')
            ->where('construction_roles.status', 'active')
            ->whereNull('construction_roles.deleted_at')
            ->whereNotNull('construction_roles.company_id')
            ->pluck('construction_roles.company_id')
            ->all();

        foreach ($roleCompanyIds as $cid) {
            $companyIds[] = (int) $cid;
        }

        return array_values(array_unique(array_filter($companyIds)));
    }
}
