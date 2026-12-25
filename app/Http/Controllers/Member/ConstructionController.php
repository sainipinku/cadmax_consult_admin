<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\SuperAdmin\Construction\ProjectTaskController;
use App\Enums\TaskAssignmentStatus;
use App\Models\ConstructionActivityLog;
use App\Models\AttendanceRecord;
use App\Models\ConstructionRole;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Material;
use App\Models\MaterialIssue;
use App\Models\MaterialStock;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SurveyPlan;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\TaskChecklist;
use App\Models\TaskChecklistItem;
use App\Models\TaskComment;
use App\Models\VehicleAssignment;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Services\Auth\MemberRoleRedirectResolver;
use App\Services\Construction\CadApprovalAssignmentService;
use App\Services\Construction\ConstructionActivityService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ConstructionExecutionService;
use App\Services\Construction\ConstructionMaterialService;
use App\Services\Construction\ConstructionMemberContextService;
use App\Services\Construction\MemberDashboardOverviewService;
use App\Services\Construction\ProjectIndexSummaryService;
use App\Services\Construction\SurveyDataService;
use App\Services\Construction\TaskAssignmentNotificationService;
use App\Services\Construction\TaskManagementService;
use App\Services\Construction\TaskMirrorSyncService;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ConstructionController extends Controller
{
    use ResolvesConstructionActor;

    public function dashboard(Request $request, ConstructionMemberContextService $contextService): Response
    {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $context = $this->resolveSafeWebContext($actor, $request, $contextService);

        return Inertia::render('Member/Construction/Dashboard', [
            ...$this->serializeContext($context),
            'dashboard' => $this->dashboardData($actor, $context),
        ]);
    }

    public function projects(
        Request $request,
        ConstructionMemberContextService $contextService,
        ProjectIndexSummaryService $projectIndexSummary
    ): Response
    {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $context = $this->resolveSafeWebContext($actor, $request, $contextService);
        $serializedContext = $this->serializeContext($context);

        return Inertia::render('Member/Construction/Projects/Index', [
            ...$serializedContext,
            'projects' => $projectIndexSummary->attachWorkflowCounts($context['projects']),
        ]);
    }

    /**
     * Resolve web role/project context safely for both global and project-scoped members.
     *
     * @return array<string, mixed>
     */
    private function resolveSafeWebContext(
        Member $actor,
        Request $request,
        ConstructionMemberContextService $contextService
    ): array {
        $requestedRole = $this->requestedRole($request);
        $requestedProjectId = $request->integer('project') ?: null;

        try {
            return $contextService->getWebContext(
                $actor,
                $requestedRole,
                $requestedProjectId
            );
        } catch (AuthorizationException $e) {
            if ($requestedProjectId !== null || $requestedRole === null) {
                throw $e;
            }

            $resolver = app(MemberRoleRedirectResolver::class);
            $aliases = $resolver->aliasesForSlug($requestedRole);

            $matchingProjectAssignment = MemberRoleAssignment::with('role:id,slug')
                ->where('member_id', $actor->getKey())
                ->where('status', 1)
                ->whereNotNull('project_id')
                ->whereHas('role', fn ($q) => $q->whereIn('slug', $aliases)->where('status', 'active'))
                ->first();

            if ($matchingProjectAssignment?->role) {
                return $contextService->getWebContext(
                    $actor,
                    $matchingProjectAssignment->role->slug,
                    (int) $matchingProjectAssignment->project_id
                );
            }

            $canonicalRequested = $resolver->normalizeRoleToken($requestedRole);
            $heldAliases = array_filter(array_map(
                fn ($item) => $resolver->normalizeRoleToken($item),
                array_merge(
                    is_array($actor->assigned_roles ?? null) ? $actor->assigned_roles : [],
                    is_array($actor->roles ?? null) ? $actor->roles : []
                )
            ));

            if ($canonicalRequested !== null && in_array($canonicalRequested, $heldAliases, true)) {
                return $contextService->getWebContext($actor, null, null);
            }

            throw $e;
        }
    }

    public function showProject(
        Project $project,
        Request $request,
        ConstructionMemberContextService $contextService,
        SurveyDataService $surveyData
    ): Response {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $context = $contextService->getWebContext(
            $actor,
            $this->requestedRole($request),
            $project->getKey()
        );

        $permissions = $context['permissions'];
        $activeRoleSlug = strtolower((string) ($context['active_role']?->slug ?? ''));
        $taskViewPermissions = match ($activeRoleSlug) {
            'surveyor' => ['execution.task.view', 'execution_task.manage', 'survey.view', 'survey_plan.manage'],
            'draft_person', 'draftsman', 'drafter', 'draft_man' => ['execution.task.view', 'execution_task.manage', 'drafting.manage'],
            default => ['execution.task.view', 'execution_task.manage'],
        };

        $draftingViewPermissions = array_values(array_unique([
            ...$taskViewPermissions,
            'drafting.manage',
            'drawing_approval.manage',
            'drawing_approval.approve',
        ]));
        $operationalMemberPermissions = [
            'project_team.manage',
            'project_team.view',
            'execution.edit',
            'execution_task.manage',
            'execution.manage',
            'survey_plan.manage',
            'survey.submit',
            'survey.create',
            'drafting.manage',
            'dpr.manage',
            'attendance.manage',
        ];
        $surveyDetailViewPermissions = array_values(array_unique([
            ...$taskViewPermissions,
            'survey.create',
            'survey.submit',
            'survey_submission.review',
        ]));

        $project->load([
            'company',
            'client',
            'latestBudget',
            'teamMembers' => fn ($query) => $this->withPermission(
                $query->with(['member', 'role'])->latest(),
                $operationalMemberPermissions,
                $permissions
            ),
            'surveyPlans' => fn ($query) => $this->withPermission(
                $query->with([
                    'planMembers.member',
                    'visits.checkedInBy',
                    'visits.entries.capturedBy',
                    'visits.measurements.capturedBy',
                    'visits.submission.submittedBy',
                    'visits.submission.reviewedBy',
                    'checklists.completedBy',
                ])->latest(),
                $surveyDetailViewPermissions,
                $permissions
            ),
            'surveySubmissions' => fn ($query) => $this->withPermission(
                $query->with([
                    'submittedBy',
                    'reviewedBy',
                    'surveyVisit.checkedInBy',
                ])->latest(),
                $surveyDetailViewPermissions,
                $permissions
            ),
            'executionTasks' => fn ($query) => $this->withPermission(
                $this->scopeExecutionTasksForRole(
                    $query->with([
                        'executionPlan',
                        'supervisor',
                        'assignees.member',
                        'checklists.completedBy',
                        'surveyVisits.checkedInBy',
                        'surveyVisits.submission.submittedBy',
                        'surveyVisits.submission.reviewedBy',
                    ])->latest(),
                    $actor,
                    $activeRoleSlug
                ),
                $taskViewPermissions,
                $permissions
            ),
            'tasks' => fn ($query) => $this->withPermission(
                $this->scopeUnifiedTasksForRole(
                    $query->with([
                        'checklistItems.completedBy',
                        'surveyVisits.checkedInBy',
                        'surveyVisits.submission.submittedBy',
                        'surveyVisits.submission.reviewedBy',
                        'assignments.assignee',
                        'supervisor',
                        'assignedMembers',
                    ])->latest(),
                    $actor,
                    $activeRoleSlug
                ),
                $taskViewPermissions,
                $permissions
            ),
            'surveyVisits' => fn ($query) => $this->withPermission(
                $query->with([
                    'checkedInBy',
                    'submission.submittedBy',
                    'submission.reviewedBy',
                ])->latest(),
                $taskViewPermissions,
                $permissions
            ),
            'draftingJobs' => fn ($query) => $this->withPermission(
                $query->with([
                    'assignedTo',
                    'surveySubmission.surveyVisit',
                    'drawingRevisions.uploadedBy',
                    'drawingRevisions.dwgDocument',
                    'drawingRevisions.pdfDocument',
                    'drawingRevisions.approvals.approvedBy',
                    'drawingRevisions.approvals.assignedTo',
                    'drawingRevisions.approvals.assignedBy',
                ])->latest(),
                $draftingViewPermissions,
                $permissions
            ),
            'drawingApprovals' => fn ($query) => $this->withPermission(
                $query->with([
                    'drawingRevision.draftingJob',
                    'assignedTo',
                    'assignedBy',
                ])->latest(),
                $draftingViewPermissions,
                $permissions
            ),
            'dailyProgressReports' => fn ($query) => $this->withPermission(
                $query->with(['submittedBy', 'executionTask', 'items'])->latest('report_date'),
                ['dpr.create', 'dpr.submit', 'dpr.manage', 'dpr.review'],
                $permissions
            ),
            'attendanceRecords' => fn ($query) => $this->withPermission(
                $query->with(['member', 'executionTask'])->latest('attendance_date'),
                ['attendance.view', 'attendance.details', 'attendance.mark', 'attendance.manage', 'attendance.review'],
                $permissions
            ),
            'materialStocks' => fn ($query) => $this->withPermission(
                $query->with(['material']),
                ['material.manage', 'material_stock.manage', ...$operationalMemberPermissions],
                $permissions
            ),
            'materialIssues' => fn ($query) => $this->withPermission(
                $query->with(['issuedBy', 'material'])->latest(),
                ['material.manage', 'material_issue.manage', ...$operationalMemberPermissions],
                $permissions
            ),
            'purchaseRequests' => fn ($query) => $this->withPermission(
                $query->with(['createdBy'])->latest(),
                ['purchase_request.manage', 'material.manage', ...$operationalMemberPermissions],
                $permissions
            ),
            'purchaseOrders' => fn ($query) => $this->withPermission(
                $query->with(['createdBy', 'vendor'])->latest(),
                ['purchase_order.manage', 'material.manage', ...$operationalMemberPermissions],
                $permissions
            ),
            'materialReceipts' => fn ($query) => $this->withPermission(
                $query->with(['receivedBy', 'material'])->latest(),
                ['material_receipt.manage', 'material.manage', ...$operationalMemberPermissions],
                $permissions
            ),
        ]);

        SurveySubmission::preloadProjectSubmissionChecklists($project);

        $rolesQuery = ConstructionRole::where('status', 'active')
            ->whereNotIn('slug', ['super_admin', 'superadmin', 'admin', 'member']);
        $roles = $project->company_id
            ? (clone $rolesQuery)->where('company_id', $project->company_id)->orderBy('name')->get(['id', 'name', 'slug', 'description', 'company_id'])
            : collect();
        if ($roles->isEmpty()) {
            $roles = (clone $rolesQuery)->whereNull('company_id')->orderBy('name')->get(['id', 'name', 'slug', 'description', 'company_id']);
        }

        // Self activity logs: show the current member's own actions on this project
        $actorMorphs = array_values(array_unique([$actor->getMorphClass(), Member::class]));
        $selfActivityLog = ConstructionActivityLog::with('actor')
            ->where('project_id', $project->id)
            ->where('actor_id', $actor->getKey())
            ->whereIn('actor_type', $actorMorphs)
            ->latest('created_at')
            ->take(15)
            ->get();

        $firstSurveyPlan = $project->surveyPlans->first();
        $cadApprovalAssignment = app(CadApprovalAssignmentService::class);
        $canAssignApprovalAdmin = $cadApprovalAssignment->canManageApprovalAssignment($actor, $project);
        $companyApprovalAdmins = ($canAssignApprovalAdmin || array_intersect(['drawing_approval.manage', 'drawing_approval.approve'], $permissions) !== [])
            ? $cadApprovalAssignment->getCompanyAdminApprovers($project)
            : [];

        return Inertia::render('Member/Construction/Projects/Show', [
            ...$this->serializeContext($context),
            'project' => $project,
            'roles' => $roles,
            'companyApprovalAdmins' => $companyApprovalAdmins,
            'canAssignApprovalAdmin' => $canAssignApprovalAdmin,
            'workflowSummary' => [
                'total_survey_days' => $surveyData->getTotalSurveyDays($firstSurveyPlan, $project),
                'default_shift' => $surveyData->getShiftConfig(),
                'default_checklist_items' => $surveyData->getDefaultChecklistItems(),
                'site_address' => $surveyData->resolveSiteAddress($firstSurveyPlan, $project),
                'site_coordinates' => $surveyData->resolveSiteCoordinates($firstSurveyPlan, $project),
                ...app(TaskMirrorSyncService::class)->computeProjectSummaryCounts(
                    $project->executionTasks,
                    $project->tasks,
                    $project->surveyPlans
                ),
            ],
            'activityLog' => $selfActivityLog,
        ]);
    }

    public function execution(Request $request, ConstructionMemberContextService $contextService): Response
    {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $context = $contextService->getWebContext(
            $actor,
            $this->requestedRole($request),
            $request->integer('project') ?: null
        );

        $activeProjectId = $context['active_project']?->getKey();
        $permissions = $context['permissions'];
        $activeRoleSlug = strtolower((string) ($context['active_role']?->slug ?? ''));

        $canViewExecution = array_intersect(
            match ($activeRoleSlug) {
                'surveyor' => ['execution.task.view', 'execution_task.manage', 'survey.view', 'survey_plan.manage'],
                'draft_person', 'draftsman', 'drafter', 'draft_man' => ['execution.task.view', 'execution_task.manage', 'drafting.manage'],
                default => ['execution.task.view', 'execution_task.manage'],
            },
            $permissions
        ) !== [];

        if ($activeProjectId === null || !$canViewExecution) {
            return Inertia::render('Member/Construction/Execution/Index', [
                ...$this->serializeContext($context),
                'tasks' => [],
                'latestAttendance' => [],
                'latestReports' => [],
                'openAttendance' => null,
            ]);
        }

        $assignedTaskIds = $this->assignedTaskIdsForActor($actor);

        return Inertia::render('Member/Construction/Execution/Index', [
            ...$this->serializeContext($context),
            'tasks' => $this->scopeExecutionTasksForRole(
                ExecutionTask::with(['project', 'executionPlan', 'supervisor']),
                $actor,
                $activeRoleSlug
            )
                ->whereIn('id', $assignedTaskIds)
                ->where('project_id', $activeProjectId)
                ->latest()
                ->get(),
            'latestAttendance' => AttendanceRecord::with(['project', 'executionTask'])
                ->where('member_id', $actor?->getKey())
                ->where('project_id', $activeProjectId)
                ->latest('attendance_date')
                ->take(10)
                ->get(),
            'latestReports' => DailyProgressReport::with(['project', 'executionTask', 'items', 'supportingDocument'])
                ->where('submitted_by_member_id', $actor?->getKey())
                ->where('project_id', $activeProjectId)
                ->latest('report_date')
                ->take(10)
                ->get(),
            'openAttendance' => AttendanceRecord::with(['project', 'executionTask'])
                ->where('member_id', $actor?->getKey())
                ->where('project_id', $activeProjectId)
                ->whereNull('check_out_at')
                ->latest('attendance_date')
                ->first(),
        ]);
    }

    public function attendanceCheckIn(
        Request $request,
        ConstructionExecutionService $executionService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $validated = $request->validate([
            'project_id' => ['required', 'exists:construction_projects,id'],
            'execution_task_id' => ['nullable', 'exists:construction_execution_tasks,id'],
            'attendance_date' => ['required', 'date'],
            'attendance_type' => ['required', 'in:present,half_day,overtime,site_visit'],
            'notes' => ['nullable', 'string'],
            'check_in_latitude' => ['required', 'numeric'],
            'check_in_longitude' => ['required', 'numeric'],
            'gps_accuracy_meters' => ['nullable', 'numeric', 'min:0'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeActionForContext($actor, $contextService, $project, $this->requestedRole($request), ['attendance.mark', 'attendance.manage']);

        $executionService->checkInAttendance($project, $validated, $actor, $request);

        return back()->with('success', 'Attendance check-in saved successfully.');
    }

    public function attendanceCheckOut(
        AttendanceRecord $attendance,
        Request $request,
        ConstructionExecutionService $executionService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        abort_unless((int) $attendance->member_id === (int) $actor->getKey(), 403);

        $project = $attendance->project;
        $this->authorizeActionForContext($actor, $contextService, $project, $this->requestedRole($request), ['attendance.mark', 'attendance.manage']);

        $validated = $request->validate([
            'check_out_latitude' => ['required', 'numeric'],
            'check_out_longitude' => ['required', 'numeric'],
            'gps_accuracy_meters' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $executionService->checkOutAttendance($attendance, $validated, $actor, $request);

        return back()->with('success', 'Attendance check-out saved successfully.');
    }

    public function updateTaskProgress(
        ExecutionTask $task,
        Request $request,
        ConstructionExecutionService $executionService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $this->ensureTaskAccess($task, $actor);

        $project = $task->project;
        $this->authorizeActionForContext($actor, $contextService, $project, $this->requestedRole($request), ['execution.task.update', 'execution_task.manage']);

        $validated = $request->validate([
            'progress_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'completed_quantity' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'in:planned,in_progress,completed,blocked'],
        ]);

        $executionService->updateTaskProgress($task, $validated, $actor, $request);

        return back()->with('success', 'Task progress updated successfully.');
    }

    public function updateProjectTaskStatus(
        Project $project,
        int|string $taskId,
        Request $request,
        ConstructionExecutionService $executionService,
        TaskManagementService $taskService,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.task.update', 'execution_task.manage', 'execution.edit', 'execution.manage', 'survey.submit', 'survey.create', 'survey_plan.manage', 'drafting.manage']
        );

        $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskId, $request, $sync);
        $legacyTask = $pair['legacy'];
        $unifiedTask = $pair['unified'];

        if (!$this->canActorOperateTask($actor, $rolePermissions, $isOwner, $legacyTask, $unifiedTask, ['execution_task.manage', 'execution.edit', 'execution.manage'])) {
            abort(403, 'You are not assigned to update this task.');
        }

        $validated = $request->validate([
            'status' => ['required', 'in:planned,pending,in_progress,completed,blocked'],
            'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'completed_quantity' => ['nullable', 'numeric', 'min:0'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'task_source' => ['nullable', 'string', 'max:32'],
            'legacy_task_id' => ['nullable', 'integer'],
            'unified_task_id' => ['nullable', 'integer'],
        ]);

        $status = (string) $validated['status'];
        $progress = array_key_exists('progress_percent', $validated) && $validated['progress_percent'] !== null
            ? (float) $validated['progress_percent']
            : ($status === 'completed' ? 100.0 : (float) ($unifiedTask?->progress_percent ?? $legacyTask?->progress_percent ?? 0));
        if ($status === 'completed' && !array_key_exists('progress_percent', $validated)) {
            $progress = 100.0;
        }
        $remarks = trim((string) ($validated['remarks'] ?? ''));

        $previousStatus = (string) ($unifiedTask?->status ?? $legacyTask?->status ?? 'planned');

        DB::transaction(function () use ($legacyTask, $unifiedTask, $status, $progress, $validated, $remarks, $actor, $request, $executionService, $taskService) {
            if ($legacyTask) {
                $legacyStatus = $status === 'pending' ? 'planned' : $status;
                $executionService->updateTaskProgress(
                    $legacyTask,
                    [
                        'progress_percent' => $progress,
                        'completed_quantity' => $validated['completed_quantity'] ?? $legacyTask->completed_quantity,
                        'status' => $legacyStatus,
                    ],
                    $actor,
                    $request
                );
            }

            if ($unifiedTask) {
                $patch = [
                    'status' => $status,
                    'progress_percent' => max(0, min(100, (int) round($progress))),
                ];
                if (array_key_exists('completed_quantity', $validated) && $validated['completed_quantity'] !== null) {
                    $patch['completed_qty'] = $validated['completed_quantity'];
                }

                $updated = $taskService->update($unifiedTask, $patch, $actor, $request);
                if ($status === 'completed' && $updated->completed_at === null) {
                    $updated->completed_at = now();
                    $updated->saveQuietly();
                } elseif (in_array($status, ['planned', 'pending', 'in_progress'], true) && $updated->completed_at !== null) {
                    $updated->completed_at = null;
                    $updated->saveQuietly();
                }

                if ($remarks !== '' && class_exists(TaskComment::class)) {
                    TaskComment::buildForTransition(
                        task: $updated,
                        actor: $actor,
                        from: $previousStatus,
                        to: $status,
                        note: $remarks,
                    )->save();
                }
            }
        });

        $targetTask = $unifiedTask ?? $legacyTask;
        if ($targetTask) {
            $activityService->log(
                module: 'execution_task',
                action: $status === 'completed' ? 'completed' : 'status_changed',
                actor: $actor,
                reference: $targetTask,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: [
                    'status' => $status,
                    'progress_percent' => $progress,
                    'remarks' => $remarks !== '' ? $remarks : null,
                ],
                request: $request
            );

            try {
                $coordinator = app(SurveyNotificationCoordinator::class);
                if ($status === 'in_progress' && $previousStatus !== 'in_progress') {
                    $coordinator->notifyTaskStarted($targetTask, $project, $actor);
                } elseif ($status === 'completed' && $previousStatus !== 'completed') {
                    $coordinator->notifyTaskCompletedOrIncomplete($targetTask, 'completed', $remarks ?: null, $project, $actor);
                } elseif ($status === 'blocked') {
                    $coordinator->notifyTaskCompletedOrIncomplete($targetTask, 'incomplete', $remarks ?: null, $project, $actor);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with(
            'success',
            $status === 'completed' ? 'Task marked as completed.' : 'Task progress updated successfully.'
        );
    }

    public function updateProjectTask(
        Project $project,
        int|string $taskId,
        Request $request,
        TaskManagementService $taskService,
        TaskMirrorSyncService $sync,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.edit', 'execution.task.update', 'execution_task.manage', 'execution.manage']
        );

        $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskId, $request, $sync);
        $legacyTask = $pair['legacy'];
        $unifiedTask = $pair['unified'];

        if (!$this->canActorOperateTask($actor, $rolePermissions, $isOwner, $legacyTask, $unifiedTask, ['execution.edit', 'execution_task.manage', 'execution.manage'])) {
            abort(403, 'You are not authorized to edit this task.');
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:10000'],
            'planned_start_date' => ['nullable', 'date'],
            'planned_end_date' => ['nullable', 'date', 'after_or_equal:planned_start_date'],
            'actual_start_date' => ['nullable', 'date'],
            'actual_end_date' => ['nullable', 'date', 'after_or_equal:actual_start_date'],
            'priority' => ['nullable', 'in:low,medium,high,critical'],
            'planned_quantity' => ['nullable', 'numeric', 'min:0'],
            'completed_quantity' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:50'],
            'progress_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'requires_daily_update' => ['nullable', 'boolean'],
            'requires_gps_verification' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:draft,planned,pending,in_progress,completed,blocked,cancelled'],
            'task_source' => ['nullable', 'string', 'max:32'],
            'legacy_task_id' => ['nullable', 'integer'],
            'unified_task_id' => ['nullable', 'integer'],
        ]);

        $rawStatus = strtolower((string) ($validated['status'] ?? ($unifiedTask?->status ?? $legacyTask?->status ?? 'planned')));
        $mappedUnifiedStatus = $rawStatus === 'draft' ? 'planned' : $rawStatus;

        if ($unifiedTask) {
            $patch = array_filter([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'start_date' => $validated['actual_start_date'] ?? $validated['planned_start_date'] ?? null,
                'end_date' => $validated['actual_end_date'] ?? $validated['planned_end_date'] ?? null,
                'priority' => $validated['priority'] ?? null,
                'planned_qty' => $validated['planned_quantity'] ?? null,
                'completed_qty' => $validated['completed_quantity'] ?? null,
                'qty_unit' => $validated['unit'] ?? null,
                'progress_percent' => isset($validated['progress_percent']) ? max(0, min(100, (int) round((float) $validated['progress_percent']))) : null,
                'requires_gps_verification' => array_key_exists('requires_gps_verification', $validated) ? (bool) $validated['requires_gps_verification'] : null,
                'status' => $mappedUnifiedStatus,
            ], static fn ($v) => $v !== null);

            $updated = $taskService->update($unifiedTask, $patch, $actor, $request);
            $sync->syncUnifiedToLegacy($updated, $legacyTask);
        } elseif ($legacyTask) {
            $legacyTask->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'planned_start_date' => $validated['planned_start_date'] ?? $legacyTask->planned_start_date,
                'planned_end_date' => $validated['planned_end_date'] ?? $legacyTask->planned_end_date,
                'actual_start_date' => $validated['actual_start_date'] ?? $legacyTask->actual_start_date,
                'actual_end_date' => $validated['actual_end_date'] ?? $legacyTask->actual_end_date,
                'priority' => $validated['priority'] ?? $legacyTask->priority,
                'planned_quantity' => $validated['planned_quantity'] ?? $legacyTask->planned_quantity,
                'completed_quantity' => $validated['completed_quantity'] ?? $legacyTask->completed_quantity,
                'unit' => $validated['unit'] ?? $legacyTask->unit,
                'progress_percent' => $validated['progress_percent'] ?? $legacyTask->progress_percent,
                'requires_daily_update' => (bool) ($validated['requires_daily_update'] ?? $legacyTask->requires_daily_update),
                'requires_gps_verification' => (bool) ($validated['requires_gps_verification'] ?? $legacyTask->requires_gps_verification),
                'status' => in_array($rawStatus, ['draft', 'pending'], true) ? 'planned' : $rawStatus,
            ]);
        }

        return back()->with('success', 'Task updated successfully.');
    }

    public function destroyProjectTask(
        Project $project,
        int|string $taskId,
        Request $request,
        TaskManagementService $taskService,
        TaskMirrorSyncService $sync,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.delete', 'execution.manage']
        );

        $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskId, $request, $sync);
        $legacyTask = $pair['legacy'];
        $unifiedTask = $pair['unified'];

        if ($unifiedTask) {
            $taskService->deleteTask($unifiedTask, $actor, $request);
        }
        if ($legacyTask) {
            $sync->deleteLegacyCounterpart($legacyTask);
        }

        return back()->with('success', 'Task deleted successfully.');
    }

    public function transferProjectTask(
        Project $project,
        int|string $taskId,
        Request $request,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.edit', 'execution_task.manage', 'execution.manage']
        );

        $validated = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'role' => ['nullable', 'string', 'max:80'],
            'task_source' => ['nullable', 'string', 'max:32'],
            'legacy_task_id' => ['nullable', 'integer'],
            'unified_task_id' => ['nullable', 'integer'],
        ]);

        $memberId = (int) $validated['member_id'];
        $belongsToProject = ProjectTeamMember::query()
            ->where('project_id', $project->id)
            ->where('member_id', $memberId)
            ->where('status', 'active')
            ->exists();
        if (!$belongsToProject) {
            throw ValidationException::withMessages([
                'member_id' => 'Selected member is not an active team member of this project.',
            ]);
        }

        $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskId, $request, $sync);
        $legacyTask = $pair['legacy'];
        $unifiedTask = $pair['unified'];
        $dueDate = !empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null;
        $notes = trim((string) ($validated['notes'] ?? ''));

        $requestedTransferRole = strtolower(trim((string) ($validated['role'] ?? '')));
        $draftRoleSlugs = ['draft_person', 'draftsman', 'drafter', 'draft_man'];
        $targetHasDraftRole = in_array($requestedTransferRole, $draftRoleSlugs, true)
            || MemberRoleAssignment::query()
                ->where('member_id', $memberId)
                ->where('status', 1)
                ->where(fn ($q) => $q->where('project_id', $project->id)->orWhereNull('project_id'))
                ->whereHas('role', fn ($rq) => $rq->whereIn('slug', $draftRoleSlugs))
                ->exists();
        $assignmentRole = $targetHasDraftRole ? 'draft_person' : 'executor';

        DB::transaction(function () use ($project, $legacyTask, $unifiedTask, $memberId, $dueDate, $notes, $actor, $assignmentRole, $targetHasDraftRole) {
            if ($legacyTask) {
                $legacyTask->supervisor_member_id = $memberId;
                if ($dueDate) {
                    $legacyTask->planned_end_date = $dueDate->toDateString();
                }
                if ($notes !== '') {
                    $legacyTask->description = $legacyTask->description
                        ? $legacyTask->description . "\n\n[Transfer Note: " . $notes . "]"
                        : $notes;
                }
                $legacyTask->status = 'in_progress';
                $legacyTask->save();

                ExecutionTaskAssignee::where('execution_task_id', $legacyTask->id)
                    ->where('member_id', '!=', $memberId)
                    ->update(['status' => 'inactive']);

                ExecutionTaskAssignee::updateOrCreate(
                    ['execution_task_id' => $legacyTask->id, 'member_id' => $memberId],
                    [
                        'project_id' => $project->id,
                        'assignment_role' => $assignmentRole,
                        'is_primary' => true,
                        'assigned_from' => now()->toDateString(),
                        'assigned_to' => $dueDate?->toDateString(),
                        'assigned_by_type' => $actor->getMorphClass(),
                        'assigned_by_id' => $actor->getKey(),
                        'status' => 'active',
                    ]
                );
            }

            if ($unifiedTask) {
                $unifiedTask->assigned_supervisor_member_id = $memberId;
                $unifiedTask->member_id = $memberId;
                if ($dueDate) {
                    $unifiedTask->end_date = $dueDate;
                }
                if ($notes !== '') {
                    $unifiedTask->description = $unifiedTask->description
                        ? $unifiedTask->description . "\n\n[Transfer Note: " . $notes . "]"
                        : $notes;
                }
                $unifiedTask->status = 'in_progress';
                $unifiedTask->save();

                TaskAssignment::where('task_id', $unifiedTask->id)
                    ->whereNull('deleted_at')
                    ->whereIn('status', [TaskAssignmentStatus::ACTIVE->value, TaskAssignmentStatus::PENDING_ACCEPTANCE->value])
                    ->where('assigned_to', '!=', $memberId)
                    ->update([
                        'status' => TaskAssignmentStatus::REVOKED->value,
                        'is_transferred' => true,
                        'is_primary' => false,
                    ]);

                TaskAssignment::updateOrCreate(
                    ['task_id' => $unifiedTask->id, 'assigned_to' => $memberId],
                    [
                        'project_id' => $project->id,
                        'assignment_role' => $assignmentRole,
                        'is_primary' => true,
                        'assigned_from' => now(),
                        'assigned_until' => $dueDate,
                        'assigned_by' => (int) $actor->getKey(),
                        'assigned_by_type' => $actor->getMorphClass(),
                        'assigned_by_uid' => $actor->getKey(),
                        'status' => TaskAssignmentStatus::ACTIVE->value,
                        'is_transferred' => false,
                        'uuid' => (string) Str::uuid(),
                    ]
                );
            }

            if ($targetHasDraftRole) {
                $assigneeMember = Member::find($memberId);
                if ($assigneeMember) {
                    $this->ensureDraftingJobForTask($project, $legacyTask, $unifiedTask, $assigneeMember, $actor, $dueDate?->toDateString());
                    $project->update(['current_stage' => 'drafting_in_progress']);
                }
            }
        });

        $reference = $unifiedTask ?? $legacyTask;
        if ($reference) {
            $activityService->log(
                module: 'execution_task',
                action: 'task_transferred',
                actor: $actor,
                reference: $reference,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: ['transferred_to_member_id' => $memberId, 'due_date' => $dueDate?->toDateString()],
                request: $request
            );
        }

        if ($assignee = Member::query()->find($memberId)) {
            try {
                app(TaskAssignmentNotificationService::class)->notifyTaskAssigned($assignee, [
                    'task_key' => ($unifiedTask?->task_code ?? $legacyTask?->task_code)
                        ? "project:{$project->id}:code:" . ($unifiedTask?->task_code ?? $legacyTask?->task_code)
                        : 'task:' . ($unifiedTask?->id ?? $legacyTask?->id),
                    'task_id' => $unifiedTask?->id,
                    'execution_task_id' => $legacyTask?->id,
                    'task_code' => $unifiedTask?->task_code ?? $legacyTask?->task_code,
                    'task_title' => $unifiedTask?->title ?? $legacyTask?->title,
                    'task_source' => $unifiedTask ? 'task' : 'execution',
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'due_date' => $dueDate?->toDateString(),
                ], $actor);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('success', 'Task successfully assigned / transferred.');
    }

    public function submitProjectDraftDrawing(
        Project $project,
        Request $request,
        ConstructionMemberContextService $contextService,
        CadApprovalAssignmentService $cadApprovalAssignment,
        TaskMirrorSyncService $sync
    ): RedirectResponse {
        [$actor, $permissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['drafting.manage', 'document.manage', 'execution_task.manage', 'execution.manage']
        );

        $isManager = $isOwner || array_intersect(['execution_task.manage', 'execution.manage'], $permissions) !== [];
        $draftingJobId = $request->filled('drafting_job_id') ? (int) $request->input('drafting_job_id') : null;
        $draftingJob = $draftingJobId
            ? DraftingJob::where('project_id', $project->id)->findOrFail($draftingJobId)
            : null;

        $taskIdInput = $request->input('task_id')
            ?? $request->input('execution_task_id')
            ?? $request->input('legacy_task_id')
            ?? $request->input('unified_task_id');
        $legacyTask = null;
        $unifiedTask = null;

        if ($taskIdInput !== null && $taskIdInput !== '') {
            $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskIdInput, $request, $sync);
            $legacyTask = $pair['legacy'];
            $unifiedTask = $pair['unified'];
        }

        if ($draftingJob) {
            $assignedToJob = (int) $draftingJob->assigned_to_member_id === (int) $actor->getKey();
            $assignedToTask = ($legacyTask || $unifiedTask)
                && $this->memberAssignedToResolvedPair($legacyTask, $unifiedTask, $actor);

            abort_unless($isManager || $assignedToJob || $assignedToTask, 403, 'You are not assigned to submit drawings for this task.');
        } else {
            if ($legacyTask || $unifiedTask) {
                abort_unless(
                    $isManager || $this->memberAssignedToResolvedPair($legacyTask, $unifiedTask, $actor),
                    403,
                    'You are not assigned to this task.'
                );
                $draftingJob = $this->ensureDraftingJobForTask($project, $legacyTask, $unifiedTask, $actor, $actor);
            } else {
                $draftingJob = DraftingJob::where('project_id', $project->id)
                    ->when(!$isManager, fn ($q) => $q->where('assigned_to_member_id', $actor->getKey()))
                    ->latest()
                    ->first();

                if (!$draftingJob) {
                    $draftingJob = $this->ensureDraftingJobForTask($project, null, null, $actor, $actor);
                }
            }

            if ($draftingJob) {
                $request->merge(['drafting_job_id' => $draftingJob->id]);
            }
        }

        return app(ProjectTaskController::class)->submitDraftDrawing($request, $project, $cadApprovalAssignment);
    }

    public function reviewProjectSurvey(
        Project $project,
        int|string $taskId,
        Request $request,
        ConstructionMemberContextService $contextService,
        TaskMirrorSyncService $sync
    ): RedirectResponse {
        [$actor, $permissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['drafting.manage', 'survey_submission.review', 'execution_task.manage', 'execution.manage']
        );

        $pair = $this->resolveProjectTaskPairOrAbort($project, (int) $taskId, $request, $sync);
        $legacyTask = $pair['legacy'];
        $unifiedTask = $pair['unified'];

        $canReviewSurvey = $isOwner
            || array_intersect(['survey_submission.review', 'execution_task.manage', 'execution.manage'], $permissions) !== [];
        $decision = strtolower(trim((string) $request->input('decision', '')));

        if (!$canReviewSurvey) {
            abort_unless(
                $decision === 'revision_requested',
                403,
                'Only authorized reviewers can approve or reject survey submissions.'
            );
            $hasDraftJob = DraftingJob::where('project_id', $project->id)
                ->where('assigned_to_member_id', $actor->getKey())
                ->exists();
            abort_unless(
                $this->memberAssignedToResolvedPair($legacyTask, $unifiedTask, $actor) || $hasDraftJob,
                403,
                'You are not assigned to this task.'
            );
        }

        return app(ProjectTaskController::class)->reviewSurvey($request, $project, $taskId);
    }

    public function reviewProjectDraftingJob(
        Project $project,
        DraftingJob $draftingJob,
        Request $request,
        ConstructionMemberContextService $contextService,
        CadApprovalAssignmentService $cadApprovalAssignment
    ): RedirectResponse {
        [$actor, $permissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['drawing_approval.manage', 'drawing_approval.approve', 'execution_task.manage', 'execution.manage']
        );

        abort_unless((int) $draftingJob->project_id === (int) $project->id, 404);

        $isManager = $isOwner
            || array_intersect(['execution_task.manage', 'execution.manage', 'drawing_approval.manage'], $permissions) !== [];
        $isAssignedApprover = $cadApprovalAssignment->canActorReviewAssignedApproval($actor, $project, $draftingJob, null);

        abort_unless($isManager || $isAssignedApprover, 403, 'You are not authorized to review this CAD drawing.');

        return app(ProjectTaskController::class)->reviewDraftingJob($request, $project, $draftingJob);
    }

    public function storeChecklistItem(
        Project $project,
        Request $request,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.create', 'execution.edit', 'execution_task.manage', 'execution.task.update', 'execution.manage', 'survey_plan.manage', 'survey.create', 'survey.submit']
        );

        $validated = $request->validate([
            'scope' => ['required', 'in:execution_task,unified_task,survey_plan'],
            'execution_task_id' => ['nullable', 'integer', 'exists:construction_execution_tasks,id'],
            'unified_task_id' => ['nullable', 'integer', 'exists:tasks,id'],
            'survey_plan_id' => ['nullable', 'integer', 'exists:construction_survey_plans,id'],
            'day_number' => ['required', 'integer', 'min:1', 'max:366'],
            'item_title' => ['required', 'string', 'max:255'],
            'assign_hours' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:pending,in_progress,completed'],
            'is_completed' => ['nullable', 'boolean'],
            'image_1' => ['nullable', 'image', 'max:10240'],
            'image_2' => ['nullable', 'image', 'max:10240'],
        ]);

        $surveyPlan = null;
        $execTask = null;
        $unifiedTask = null;

        if ($validated['scope'] === 'survey_plan') {
            $planId = (int) ($validated['survey_plan_id'] ?? 0);
            if ($planId <= 0) {
                return back()->with('error', 'Target survey plan not specified.');
            }
            $surveyPlan = SurveyPlan::where('id', $planId)->where('project_id', $project->id)->first();
            abort_unless($surveyPlan !== null, 404, 'Survey plan not found in this project.');
            if (!$this->canActorOperateSurveyPlan($actor, $rolePermissions, $isOwner, $surveyPlan)) {
                abort(403, 'You are not assigned to add checklist items to this survey plan.');
            }
        } else {
            $targetId = $validated['scope'] === 'unified_task'
                ? (int) ($validated['unified_task_id'] ?? $validated['execution_task_id'] ?? 0)
                : (int) ($validated['execution_task_id'] ?? $validated['unified_task_id'] ?? 0);
            if ($targetId <= 0) {
                return back()->with('error', 'Target execution task not specified.');
            }

            $pair = $this->resolveProjectTaskPairOrAbort($project, $targetId, $request, $sync);
            $execTask = $pair['legacy'];
            $unifiedTask = $pair['unified'];

            if (!$this->canActorOperateTask($actor, $rolePermissions, $isOwner, $execTask, $unifiedTask, ['execution.create', 'execution.edit', 'execution_task.manage', 'execution.manage'])) {
                abort(403, 'You are not assigned to add checklist items to this task.');
            }
        }

        $isDone = !empty($validated['is_completed']) || ($validated['status'] ?? '') === 'completed';
        $statusVal = $validated['status'] ?? ($isDone ? 'completed' : 'pending');
        $completedAt = $isDone ? now() : null;
        $completedBy = $isDone ? $actor->getKey() : null;

        $imageUrl1 = $request->hasFile('image_1')
            ? '/storage/' . $request->file('image_1')->store('checklists', 'public')
            : null;
        $imageUrl2 = $request->hasFile('image_2')
            ? '/storage/' . $request->file('image_2')->store('checklists', 'public')
            : null;

        $created = null;
        DB::transaction(function () use ($project, $execTask, $unifiedTask, $surveyPlan, $validated, $statusVal, $isDone, $completedAt, $completedBy, $imageUrl1, $imageUrl2, $actor, &$created) {
            if ($surveyPlan) {
                $created = TaskChecklist::create([
                    'execution_task_id' => null,
                    'survey_plan_id' => $surveyPlan->id,
                    'day_number' => (int) $validated['day_number'],
                    'item_title' => $validated['item_title'],
                    'assign_hours' => $validated['assign_hours'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'status' => $statusVal,
                    'image_url_1' => $imageUrl1,
                    'image_url_2' => $imageUrl2,
                    'is_completed' => $isDone,
                    'completed_by_member_id' => $completedBy,
                    'completed_at' => $completedAt,
                ]);
                return;
            }

            if ($unifiedTask) {
                $created = TaskChecklistItem::create([
                    'task_id' => $unifiedTask->id,
                    'project_id' => $project->id,
                    'day_number' => (int) $validated['day_number'],
                    'item_title' => $validated['item_title'],
                    'assign_hours' => $validated['assign_hours'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'status' => $statusVal,
                    'image_url_1' => $imageUrl1,
                    'image_url_2' => $imageUrl2,
                    'is_completed' => $isDone,
                    'completed_by_member_id' => $completedBy,
                    'completed_at' => $completedAt,
                    'source' => 'member_added',
                    'created_by_type' => $actor->getMorphClass(),
                    'created_by_id' => $actor->getKey(),
                ]);
            }

            if ($execTask) {
                $legacyItem = TaskChecklist::create([
                    'execution_task_id' => $execTask->id,
                    'survey_plan_id' => null,
                    'day_number' => (int) $validated['day_number'],
                    'item_title' => $validated['item_title'],
                    'assign_hours' => $validated['assign_hours'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'status' => $statusVal,
                    'image_url_1' => $imageUrl1,
                    'image_url_2' => $imageUrl2,
                    'is_completed' => $isDone,
                    'completed_by_member_id' => $completedBy,
                    'completed_at' => $completedAt,
                ]);
                $created ??= $legacyItem;
            }
        });

        if ($created) {
            $activityService->log(
                module: 'task_checklist',
                action: 'created',
                actor: $actor,
                reference: $created,
                companyId: $project->company_id,
                projectId: $project->id,
                meta: ['day_number' => (int) $validated['day_number']],
                request: $request
            );
        }

        return back()->with('success', "Checklist item added for Day {$validated['day_number']}.");
    }

    public function toggleChecklistItem(
        Project $project,
        int|string $checklist,
        Request $request,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.create', 'execution.edit', 'execution_task.manage', 'execution.task.update', 'execution.manage', 'survey_plan.manage', 'survey.create', 'survey.submit', 'drafting.manage']
        );

        [$legacyItem, $unifiedItem, $execTask, $unifiedTask, $surveyPlan] = $this->resolveChecklistItemsForProject(
            $project,
            (int) $checklist,
            $request,
            $sync
        );

        if (!$legacyItem && !$unifiedItem) {
            return back()->with('error', 'The selected checklist item does not belong to this project.');
        }

        $allowed = $surveyPlan
            ? $this->canActorOperateSurveyPlan($actor, $rolePermissions, $isOwner, $surveyPlan)
            : $this->canActorOperateTask($actor, $rolePermissions, $isOwner, $execTask, $unifiedTask, ['execution.edit', 'execution_task.manage', 'execution.manage']);
        if (!$allowed) {
            abort(403, 'You are not assigned to update checklists for this task.');
        }

        $activeItem = $unifiedItem ?? $legacyItem;
        $nextCompleted = !((bool) $activeItem->is_completed);
        $attrs = [
            'is_completed' => $nextCompleted,
            'status' => $nextCompleted ? 'completed' : 'pending',
            'completed_by_member_id' => $nextCompleted ? $actor->getKey() : null,
            'completed_at' => $nextCompleted ? now() : null,
        ];

        DB::transaction(function () use ($legacyItem, $unifiedItem, $execTask, $unifiedTask, $project, $attrs, $actor) {
            if ($legacyItem) {
                $legacyItem->update($attrs);
                if ($unifiedTask) {
                    TaskChecklistItem::where('task_id', $unifiedTask->id)
                        ->where('item_title', $legacyItem->item_title)
                        ->where('day_number', $legacyItem->day_number)
                        ->update([...$attrs, 'updated_by_type' => $actor->getMorphClass(), 'updated_by_id' => $actor->getKey()]);
                }
            }
            if ($unifiedItem) {
                $unifiedItem->update([...$attrs, 'updated_by_type' => $actor->getMorphClass(), 'updated_by_id' => $actor->getKey()]);
                if ($execTask) {
                    TaskChecklist::where('execution_task_id', $execTask->id)
                        ->where('item_title', $unifiedItem->item_title)
                        ->where('day_number', $unifiedItem->day_number)
                        ->update($attrs);
                } elseif (!$legacyItem && $unifiedTask) {
                    TaskChecklist::whereHas('executionTask', fn ($q) => $q->where('project_id', $project->id))
                        ->where('item_title', $unifiedItem->item_title)
                        ->update($attrs);
                }
            }
        });

        $activityService->log(
            module: 'task_checklist',
            action: $nextCompleted ? 'completed' : 'reopened',
            actor: $actor,
            reference: $activeItem,
            companyId: $project->company_id,
            projectId: $project->id,
            meta: ['day_number' => $activeItem->day_number, 'item_title' => $activeItem->item_title],
            request: $request
        );

        return back()->with('success', $nextCompleted ? 'Checklist item marked complete.' : 'Checklist item reopened.');
    }

    public function updateChecklistItem(
        Project $project,
        int|string $checklist,
        Request $request,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.edit', 'execution_task.manage', 'execution.task.update', 'execution.manage', 'survey_plan.manage', 'survey.create', 'survey.submit']
        );

        [$legacyItem, $unifiedItem, $execTask, $unifiedTask, $surveyPlan] = $this->resolveChecklistItemsForProject(
            $project,
            (int) $checklist,
            $request,
            $sync
        );

        if (!$legacyItem && !$unifiedItem) {
            return back()->with('error', 'The selected checklist item does not belong to this project.');
        }

        $allowed = $surveyPlan
            ? $this->canActorOperateSurveyPlan($actor, $rolePermissions, $isOwner, $surveyPlan)
            : $this->canActorOperateTask($actor, $rolePermissions, $isOwner, $execTask, $unifiedTask, ['execution.edit', 'execution_task.manage', 'execution.manage']);
        if (!$allowed) {
            abort(403, 'You are not authorized to update this checklist item.');
        }

        $validated = $request->validate([
            'day_number' => ['nullable', 'integer', 'min:1', 'max:366'],
            'item_title' => ['nullable', 'string', 'max:255'],
            'assign_hours' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:pending,in_progress,completed'],
            'is_completed' => ['nullable', 'boolean'],
            'image_1' => ['nullable', 'image', 'max:10240'],
            'image_2' => ['nullable', 'image', 'max:10240'],
            'remove_image_1' => ['nullable', 'boolean'],
            'remove_image_2' => ['nullable', 'boolean'],
        ]);

        $activeItem = $unifiedItem ?? $legacyItem;
        $attrs = [];
        if (isset($validated['day_number'])) $attrs['day_number'] = (int) $validated['day_number'];
        if (array_key_exists('item_title', $validated)) $attrs['item_title'] = $validated['item_title'];
        if (array_key_exists('assign_hours', $validated)) $attrs['assign_hours'] = $validated['assign_hours'];
        if (array_key_exists('notes', $validated)) $attrs['notes'] = $validated['notes'];

        $isCompleted = array_key_exists('is_completed', $validated)
            ? (bool) $validated['is_completed']
            : (($validated['status'] ?? null) === 'completed' ? true : (bool) $activeItem->is_completed);

        if (array_key_exists('status', $validated) || array_key_exists('is_completed', $validated)) {
            $attrs['is_completed'] = $isCompleted;
            $attrs['status'] = $isCompleted ? 'completed' : ($validated['status'] ?? 'pending');
            $attrs['completed_at'] = $isCompleted ? ($activeItem->completed_at ?? now()) : null;
            $attrs['completed_by_member_id'] = $isCompleted ? ($activeItem->completed_by_member_id ?? $actor->getKey()) : null;
        }

        if ($request->hasFile('image_1')) {
            $attrs['image_url_1'] = '/storage/' . $request->file('image_1')->store('checklists', 'public');
        } elseif ($request->boolean('remove_image_1')) {
            $attrs['image_url_1'] = null;
        }
        if ($request->hasFile('image_2')) {
            $attrs['image_url_2'] = '/storage/' . $request->file('image_2')->store('checklists', 'public');
        } elseif ($request->boolean('remove_image_2')) {
            $attrs['image_url_2'] = null;
        }

        DB::transaction(function () use ($legacyItem, $unifiedItem, $attrs, $actor) {
            if ($legacyItem) {
                $legacyItem->update($attrs);
            }
            if ($unifiedItem) {
                $unifiedItem->update([...$attrs, 'updated_by_type' => $actor->getMorphClass(), 'updated_by_id' => $actor->getKey()]);
            }
        });

        $activityService->log(
            module: 'task_checklist',
            action: 'updated',
            actor: $actor,
            reference: $activeItem,
            companyId: $project->company_id,
            projectId: $project->id,
            meta: ['day_number' => $activeItem->day_number, 'item_title' => $activeItem->item_title],
            request: $request
        );

        return back()->with('success', 'Checklist item updated successfully.');
    }

    public function updateScopeOfWork(
        Project $project,
        Request $request,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['project.edit', 'project.manage']
        );

        $validated = $request->validate([
            'scope_of_work' => ['nullable', 'string', 'max:5000'],
        ]);

        $scopeValue = isset($validated['scope_of_work']) ? trim($validated['scope_of_work']) : null;
        $project->update([
            'scope_of_work' => $scopeValue !== '' ? $scopeValue : null,
        ]);

        $activityService->log(
            module: 'project',
            action: 'scope_updated',
            actor: $actor,
            reference: $project,
            companyId: $project->company_id,
            projectId: $project->id,
            meta: ['scope_of_work' => $project->scope_of_work],
            request: $request
        );

        return back()->with('success', 'Project scope of work updated successfully.');
    }

    public function destroyChecklistItem(
        Project $project,
        int|string $checklist,
        Request $request,
        TaskMirrorSyncService $sync,
        ConstructionActivityService $activityService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        [$actor, $rolePermissions, $isOwner] = $this->authorizeAndResolvePermissions(
            $request,
            $contextService,
            $project,
            ['execution.delete', 'execution.edit', 'execution_task.manage', 'execution.manage']
        );

        [$legacyItem, $unifiedItem, $execTask, $unifiedTask, $surveyPlan] = $this->resolveChecklistItemsForProject(
            $project,
            (int) $checklist,
            $request,
            $sync
        );

        if (!$legacyItem && !$unifiedItem) {
            return back()->with('error', 'The selected checklist item does not belong to this project.');
        }

        $allowed = $surveyPlan
            ? $this->canActorOperateSurveyPlan($actor, $rolePermissions, $isOwner, $surveyPlan)
            : $this->canActorOperateTask($actor, $rolePermissions, $isOwner, $execTask, $unifiedTask, ['execution.delete', 'execution.edit', 'execution_task.manage', 'execution.manage']);
        if (!$allowed) {
            abort(403, 'You are not authorized to delete this checklist item.');
        }

        $activeItem = $unifiedItem ?? $legacyItem;
        $title = $activeItem->item_title;
        $dayNumber = (int) ($activeItem->day_number ?? 1);

        DB::transaction(function () use ($legacyItem, $unifiedItem, $execTask, $unifiedTask, $title, $dayNumber) {
            if ($legacyItem) {
                $legacyItem->delete();
                if ($unifiedTask) {
                    TaskChecklistItem::where('task_id', $unifiedTask->id)
                        ->where('item_title', $title)
                        ->where('day_number', $dayNumber)
                        ->delete();
                }
            }
            if ($unifiedItem) {
                $unifiedItem->delete();
                if ($execTask) {
                    TaskChecklist::where('execution_task_id', $execTask->id)
                        ->where('item_title', $title)
                        ->where('day_number', $dayNumber)
                        ->delete();
                }
            }
        });

        $activityService->log(
            module: 'task_checklist',
            action: 'deleted',
            actor: $actor,
            reference: null,
            companyId: $project->company_id,
            projectId: $project->id,
            meta: ['item_title' => $title, 'day_number' => $dayNumber],
            request: $request
        );

        return back()->with('success', "Checklist item removed from Day {$dayNumber}.");
    }

    public function submitDailyProgress(
        Request $request,
        ConstructionExecutionService $executionService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $validated = $request->validate([
            'project_id' => ['required', 'exists:construction_projects,id'],
            'execution_task_id' => ['nullable', 'exists:construction_execution_tasks,id'],
            'report_date' => ['required', 'date'],
            'summary' => ['nullable', 'string'],
            'work_completed' => ['nullable', 'string'],
            'blockers' => ['nullable', 'string'],
            'workforce_count' => ['nullable', 'integer', 'min:0'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'gps_accuracy_meters' => ['nullable', 'numeric', 'min:0'],
            'weather_summary' => ['nullable', 'string'],
            'supporting_document' => ['nullable', 'file', 'max:20480'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.execution_task_id' => ['nullable', 'exists:construction_execution_tasks,id'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.planned_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.completed_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.percent_complete' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.remarks' => ['nullable', 'string'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeActionForContext($actor, $contextService, $project, $this->requestedRole($request), ['dpr.create', 'dpr.submit', 'dpr.manage']);

        $executionService->submitDailyProgress($project, $validated, $actor, $request);

        return back()->with('success', 'Daily progress report submitted successfully.');
    }

    public function materials(Request $request, ConstructionMemberContextService $contextService): Response
    {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $context = $contextService->getWebContext(
            $actor,
            $this->requestedRole($request),
            $request->integer('project') ?: null
        );

        $permissions = $context['permissions'];
        $activeProjectId = $context['active_project']?->getKey();

        $canViewMaterials = array_intersect(
            ['material.manage', 'material_issue.manage', 'material_stock.manage'],
            $permissions
        ) !== [];

        if ($activeProjectId === null || !$canViewMaterials) {
            return Inertia::render('Member/Construction/Materials/Index', [
                ...$this->serializeContext($context),
                'materials' => [],
                'stocks' => [],
                'myIssues' => [],
            ]);
        }

        return Inertia::render('Member/Construction/Materials/Index', [
            ...$this->serializeContext($context),
            'materials' => Material::where('project_id', $activeProjectId)
                ->orderBy('name')
                ->get(['id', 'project_id', 'material_code', 'name', 'unit']),
            'stocks' => MaterialStock::with(['project', 'material'])
                ->where('project_id', $activeProjectId)
                ->orderByDesc('updated_at')
                ->take(150)
                ->get(),
            'myIssues' => MaterialIssue::with(['project', 'items.material'])
                ->where('issued_by_member_id', $actor?->getKey())
                ->where('project_id', $activeProjectId)
                ->latest()
                ->take(50)
                ->get(),
        ]);
    }

    public function submitMaterialIssue(
        Request $request,
        ConstructionMaterialService $materialService,
        ConstructionMemberContextService $contextService
    ): RedirectResponse {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor, 403);

        $validated = $request->validate([
            'project_id' => ['required', 'exists:construction_projects,id'],
            'issue_date' => ['required', 'date'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'gps_accuracy_meters' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.material_id' => ['required', 'exists:construction_materials,id'],
            'items.*.execution_task_id' => ['nullable', 'exists:construction_execution_tasks,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.remarks' => ['nullable', 'string'],
        ]);

        $project = Project::findOrFail($validated['project_id']);
        $this->authorizeActionForContext($actor, $contextService, $project, $this->requestedRole($request), ['material_issue.manage']);

        $materialService->issueMaterials($project, $validated, $actor);

        return back()->with('success', 'Material issue saved successfully.');
    }

    private function requestedRole(Request $request): ?string
    {
        $role = $request->query('role') ?? $request->input('role');

        return is_string($role) && $role !== '' ? $role : null;
    }

    private function assignedTaskIdsForActor(?Member $actor)
    {
        return ExecutionTaskAssignee::where('member_id', $actor?->getKey())
            ->where('status', 'active')
            ->pluck('execution_task_id');
    }

    private function pendingCadApprovalLinkedTaskIds(Member $member, string $column): array
    {
        if (!Schema::hasTable('construction_drawing_approvals') || !Schema::hasTable('construction_drawing_revisions') || !Schema::hasTable('construction_drafting_jobs')) {
            return [];
        }

        $subIds = DrawingApproval::query()
            ->where('decision', 'pending')
            ->where('assigned_to_type', Member::class)
            ->where('assigned_to_id', $member->getKey())
            ->with('drawingRevision.draftingJob:id,survey_submission_id')
            ->get()
            ->map(fn (DrawingApproval $a) => $a->drawingRevision?->draftingJob?->survey_submission_id)
            ->filter()
            ->unique()
            ->values();

        if ($subIds->isEmpty()) {
            return [];
        }

        $ids = collect();
        $submissions = SurveySubmission::whereIn('id', $subIds)->get(['id', 'survey_visit_id', 'task_id', 'execution_task_id']);
        foreach ($submissions as $sub) {
            if ($column === 'execution_task_id' && !empty($sub->execution_task_id)) {
                $ids->push((int) $sub->execution_task_id);
            }
            if ($column === 'task_id' && !empty($sub->task_id)) {
                $ids->push((int) $sub->task_id);
            }
        }

        $visitIds = $submissions->pluck('survey_visit_id')->filter()->unique()->values();
        if ($visitIds->isNotEmpty() && Schema::hasColumn('construction_survey_visits', $column)) {
            $visitTaskIds = SurveyVisit::whereIn('id', $visitIds)
                ->whereNotNull($column)
                ->pluck($column)
                ->map(fn ($id) => (int) $id);
            $ids = $ids->merge($visitTaskIds);
        }

        return $ids->unique()->values()->all();
    }

    private function scopeExecutionTasksForRole($query, Member $member, string $roleSlug)
    {
        if (in_array(strtolower(trim($roleSlug)), [
            'admin',
            'project_admin',
            'project-admin',
            'senior_survey_men',
            'senior-survey-men',
            'senior_survey_man',
            'senior-survey-man',
            'super_admin',
            'superadmin',
        ], true)) {
            return $query;
        }

        $assignments = fn ($assignmentQuery) => $assignmentQuery
            ->where('member_id', $member->getKey())
            ->where('status', 'active');
        $approvalLinkedExecIds = $this->pendingCadApprovalLinkedTaskIds($member, 'execution_task_id');

        if (in_array($roleSlug, ['surveyor', 'survey_man', 'survey-man', 'survey', 'survey_person', 'surveyman'], true)) {
            return $query->where(function ($q) use ($assignments, $approvalLinkedExecIds) {
                $q->whereHas('assignees', $assignments);
                if (!empty($approvalLinkedExecIds)) {
                    $q->orWhereIn('id', $approvalLinkedExecIds);
                }
            });
        }

        if (in_array($roleSlug, ['draft_person', 'draftsman', 'drafter', 'draft_man', 'draftperson'], true)) {
            $linkedSubIds = DraftingJob::where('assigned_to_member_id', $member->getKey())
                ->whereNotNull('survey_submission_id')
                ->pluck('survey_submission_id');
            $linkedVisitIds = $linkedSubIds->isNotEmpty()
                ? SurveySubmission::whereIn('id', $linkedSubIds)
                    ->whereNotNull('survey_visit_id')
                    ->pluck('survey_visit_id')
                : collect();
            $linkedExecIds = ($linkedVisitIds->isNotEmpty() && Schema::hasColumn('construction_survey_visits', 'execution_task_id'))
                ? SurveyVisit::whereIn('id', $linkedVisitIds)
                    ->whereNotNull('execution_task_id')
                    ->pluck('execution_task_id')
                : collect();
            $allLinkedExecIds = array_values(array_unique(array_merge($linkedExecIds->map(fn ($id) => (int) $id)->all(), $approvalLinkedExecIds)));

            return $query->where(function ($q) use ($assignments, $allLinkedExecIds) {
                $q->whereHas('assignees', fn ($assignmentQuery) => $assignments($assignmentQuery)
                    ->whereIn('assignment_role', ['draft_person', 'draftsman', 'drafter', 'draft_man']));

                if (!empty($allLinkedExecIds)) {
                    $q->orWhereIn('id', $allLinkedExecIds);
                }
            });
        }

        if (in_array($roleSlug, ['driver', 'vehicle_driver', 'car_driver', 'truck_driver'], true)) {
            return $query->where(function ($q) use ($assignments, $approvalLinkedExecIds) {
                $q->where(function ($inner) use ($assignments) {
                    $inner->whereHas('assignees', $assignments)
                        ->whereDoesntHave('assignees', fn ($assignmentQuery) => $assignmentQuery
                            ->where('status', 'active')
                            ->whereIn('assignment_role', ['draft_person', 'draftsman', 'drafter', 'draft_man']));
                });
                if (!empty($approvalLinkedExecIds)) {
                    $q->orWhereIn('id', $approvalLinkedExecIds);
                }
            });
        }

        // For all other roles: strictly require active assignment, supervision, or pending CAD approval assignment.
        return $query->where(function ($q) use ($assignments, $member, $approvalLinkedExecIds) {
            $q->whereHas('assignees', $assignments)
                ->orWhere('supervisor_member_id', $member->getKey());
            if (!empty($approvalLinkedExecIds)) {
                $q->orWhereIn('id', $approvalLinkedExecIds);
            }
        });
    }

    private function scopeUnifiedTasksForRole($query, Member $member, string $roleSlug)
    {
        if (in_array(strtolower(trim($roleSlug)), [
            'admin',
            'project_admin',
            'project-admin',
            'senior_survey_men',
            'senior-survey-men',
            'senior_survey_man',
            'senior-survey-man',
            'super_admin',
            'superadmin',
        ], true)) {
            return $query;
        }

        $assignments = fn ($assignmentQuery) => $assignmentQuery
            ->where('assigned_to', $member->getKey())
            ->where('status', 'active')
            ->whereNull('deleted_at');
        $approvalLinkedTaskIds = $this->pendingCadApprovalLinkedTaskIds($member, 'task_id');

        if (in_array($roleSlug, ['surveyor', 'survey_man', 'survey-man', 'survey', 'survey_person', 'surveyman'], true)) {
            return $query->where(function ($q) use ($assignments, $member, $approvalLinkedTaskIds) {
                $q->whereHas('activeAssignments', $assignments)
                    ->orWhere('assigned_supervisor_member_id', $member->getKey());
                if (!empty($approvalLinkedTaskIds)) {
                    $q->orWhereIn('id', $approvalLinkedTaskIds);
                }
            });
        }

        if (in_array($roleSlug, ['draft_person', 'draftsman', 'drafter', 'draft_man', 'draftperson'], true)) {
            $linkedSubIds = DraftingJob::where('assigned_to_member_id', $member->getKey())
                ->whereNotNull('survey_submission_id')
                ->pluck('survey_submission_id');
            $linkedVisitIds = $linkedSubIds->isNotEmpty()
                ? SurveySubmission::whereIn('id', $linkedSubIds)
                    ->whereNotNull('survey_visit_id')
                    ->pluck('survey_visit_id')
                : collect();
            $linkedTaskIds = ($linkedVisitIds->isNotEmpty() && Schema::hasColumn('construction_survey_visits', 'task_id'))
                ? SurveyVisit::whereIn('id', $linkedVisitIds)
                    ->whereNotNull('task_id')
                    ->pluck('task_id')
                : collect();
            $allLinkedTaskIds = array_values(array_unique(array_merge($linkedTaskIds->map(fn ($id) => (int) $id)->all(), $approvalLinkedTaskIds)));

            return $query->where(function ($q) use ($assignments, $allLinkedTaskIds) {
                $q->whereHas('activeAssignments', fn ($assignmentQuery) => $assignments($assignmentQuery)
                    ->whereIn('assignment_role', ['draft_person', 'draftsman', 'drafter', 'draft_man']));

                if (!empty($allLinkedTaskIds)) {
                    $q->orWhereIn('id', $allLinkedTaskIds);
                }
            });
        }

        if (in_array($roleSlug, ['driver', 'vehicle_driver', 'car_driver', 'truck_driver'], true)) {
            return $query->where(function ($q) use ($assignments, $approvalLinkedTaskIds) {
                $q->where(function ($inner) use ($assignments) {
                    $inner->whereHas('activeAssignments', $assignments)
                        ->whereDoesntHave('activeAssignments', fn ($assignmentQuery) => $assignmentQuery
                            ->whereIn('assignment_role', ['draft_person', 'draftsman', 'drafter', 'draft_man']));
                });
                if (!empty($approvalLinkedTaskIds)) {
                    $q->orWhereIn('id', $approvalLinkedTaskIds);
                }
            });
        }

        return $query->where(function ($q) use ($assignments, $member, $approvalLinkedTaskIds) {
            $q->whereHas('activeAssignments', $assignments)
                ->orWhere('assigned_supervisor_member_id', $member->getKey())
                ->orWhere('member_id', $member->getKey());
            if (!empty($approvalLinkedTaskIds)) {
                $q->orWhereIn('id', $approvalLinkedTaskIds);
            }
        });
    }

    private function ensureTaskAccess(ExecutionTask $task, ?Member $actor): void
    {
        abort_unless(
            $actor && ExecutionTaskAssignee::where('execution_task_id', $task->id)
                ->where('member_id', $actor->getKey())
                ->where('status', 'active')
                ->exists(),
            403
        );
    }

    /**
     * Resolve an existing task-linked DraftingJob or create its prerequisite SurveySubmission + DraftingJob.
     */
    private function ensureDraftingJobForTask(
        Project $project,
        ?ExecutionTask $legacyTask,
        ?Task $unifiedTask,
        Member $draftsman,
        ?Member $assignedBy = null,
        ?string $dueDate = null
    ): DraftingJob {
        $taskIds = array_values(array_unique(array_filter([$legacyTask?->id, $unifiedTask?->id])));
        $assignedByActor = $assignedBy ?? $draftsman;
        $hasVisitExecCol = Schema::hasColumn('construction_survey_visits', 'execution_task_id');
        $hasVisitTaskCol = Schema::hasColumn('construction_survey_visits', 'task_id');

        $surveyVisit = null;
        if ($taskIds !== [] && ($hasVisitExecCol || $hasVisitTaskCol)) {
            $surveyVisit = SurveyVisit::where('project_id', $project->id)
                ->where(function ($q) use ($taskIds, $hasVisitExecCol, $hasVisitTaskCol) {
                    if ($hasVisitExecCol) {
                        $q->whereIn('execution_task_id', $taskIds);
                    }
                    if ($hasVisitTaskCol) {
                        $hasVisitExecCol
                            ? $q->orWhereIn('task_id', $taskIds)
                            : $q->whereIn('task_id', $taskIds);
                    }
                })
                ->latest()
                ->first();
        }

        if (!$surveyVisit) {
            $surveyVisit = SurveyVisit::where('project_id', $project->id)->latest()->first();
        }

        if (!$surveyVisit) {
            $visitPayload = [
                'project_id' => $project->id,
                'checked_in_by_member_id' => $legacyTask?->supervisor_member_id ?? $draftsman->id,
                'check_in_at' => now(),
                'check_out_at' => now(),
                'status' => SurveyVisit::STATUS_APPROVED,
                'notes' => 'Auto-created for drafting workflow.',
            ];
            if ($hasVisitTaskCol) {
                $visitPayload['task_id'] = $unifiedTask?->id ?? $legacyTask?->id;
            }
            if ($hasVisitExecCol) {
                $visitPayload['execution_task_id'] = $legacyTask?->id;
            }
            $surveyVisit = SurveyVisit::create($visitPayload);
        }

        $surveySubmission = SurveySubmission::where('project_id', $project->id)
            ->where('survey_visit_id', $surveyVisit->id)
            ->latest()
            ->first();

        if (!$surveySubmission) {
            $surveySubmission = SurveySubmission::create([
                'project_id' => $project->id,
                'survey_visit_id' => $surveyVisit->id,
                'submitted_by_member_id' => $surveyVisit->checked_in_by_member_id ?? $draftsman->id,
                'submitted_at' => now(),
                'status' => SurveySubmission::STATUS_APPROVED,
                'review_notes' => 'Auto-approved for CAD drafting.',
                'reviewed_by_member_id' => $assignedByActor->id,
                'reviewed_at' => now(),
            ]);
        } elseif ((int) $surveySubmission->status !== SurveySubmission::STATUS_APPROVED) {
            $surveySubmission->status = SurveySubmission::STATUS_APPROVED;
            $surveySubmission->reviewed_at = now();
            $surveySubmission->saveQuietly();
        }

        return DraftingJob::updateOrCreate(
            [
                'project_id' => $project->id,
                'survey_submission_id' => $surveySubmission->id,
            ],
            [
                'assigned_to_member_id' => $draftsman->id,
                'assigned_by_type' => $assignedByActor->getMorphClass(),
                'assigned_by_id' => $assignedByActor->getKey(),
                'assigned_at' => now(),
                'due_date' => $dueDate,
                'status' => 'queued',
            ]
        );
    }

    /**
     * Authorize actor in project context and return [$actor, $permissions, $isOwner].
     *
     * @return array{0: Member, 1: array<int, string>, 2: bool}
     */
    private function authorizeAndResolvePermissions(
        Request $request,
        ConstructionMemberContextService $contextService,
        Project $project,
        array $requiredPermissions
    ): array {
        /** @var Member|null $actor */
        $actor = $this->constructionActor();
        abort_unless($actor instanceof Member, 403);

        /** @var ConstructionAuthorizationService $authorization */
        $authorization = app(ConstructionAuthorizationService::class);
        if ($authorization->isProjectOwnerOrSuperAdminEmulating($actor)) {
            return [$actor, ['*'], true];
        }

        try {
            $context = $contextService->getWebContext($actor, $this->requestedRole($request), $project->getKey());
        } catch (AuthorizationException) {
            abort(403);
        }

        $activeRole = $context['active_role'];
        if ($activeRole === null) {
            abort(403);
        }

        $rolePermissions = $authorization->getPermissionsForRole($actor, $activeRole, $project->getKey());
        if (!$authorization->matchesAnyPermission($rolePermissions, $requiredPermissions)) {
            abort(403);
        }

        return [$actor, $rolePermissions, false];
    }

    /**
     * @return array{legacy: ?ExecutionTask, unified: ?Task}
     */
    private function resolveProjectTaskPairOrAbort(
        Project $project,
        int $taskId,
        Request $request,
        TaskMirrorSyncService $sync
    ): array {
        $pair = $sync->resolvePair(
            $taskId,
            $project->id,
            $request->input('task_source'),
            $request->filled('legacy_task_id') ? (int) $request->input('legacy_task_id') : null,
            $request->filled('unified_task_id') ? (int) $request->input('unified_task_id') : null
        );

        if (!$pair['legacy'] && !$pair['unified']) {
            $wrongLegacy = ExecutionTask::find($taskId);
            $wrongUnified = Task::find($taskId);
            if (($wrongLegacy && (int) $wrongLegacy->project_id !== (int) $project->id)
                || ($wrongUnified && (int) $wrongUnified->project_id !== (int) $project->id)) {
                abort(403, 'Task does not belong to this project.');
            }
            abort(404, 'Task not found in this project.');
        }

        return $pair;
    }

    private function memberAssignedToResolvedPair(?ExecutionTask $legacyTask, ?Task $unifiedTask, Member $actor): bool
    {
        $memberId = $actor->getKey();
        if ($legacyTask) {
            if ((int) ($legacyTask->supervisor_member_id ?? 0) === $memberId) {
                return true;
            }
            if ($legacyTask->assignees()->where('member_id', $memberId)->where('status', 'active')->exists()) {
                return true;
            }
        }
        if ($unifiedTask) {
            if ((int) ($unifiedTask->assigned_supervisor_member_id ?? 0) === $memberId
                || (int) ($unifiedTask->member_id ?? 0) === $memberId) {
                return true;
            }
            if ($unifiedTask->assignments()
                ->where('assigned_to', $memberId)
                ->whereNull('deleted_at')
                ->where(fn ($sq) => $sq->whereNull('is_transferred')->orWhere('is_transferred', 0))
                ->whereNotIn('status', ['revoked', 'transferred', 'cancelled'])
                ->exists()) {
                return true;
            }
        }

        return false;
    }

    private function canActorOperateTask(
        Member $actor,
        array $rolePermissions,
        bool $isOwner,
        ?ExecutionTask $legacyTask,
        ?Task $unifiedTask,
        array $managerPermissions
    ): bool {
        if ($isOwner) {
            return true;
        }
        if (app(ConstructionAuthorizationService::class)->matchesAnyPermission($rolePermissions, $managerPermissions)) {
            return true;
        }

        return $this->memberAssignedToResolvedPair($legacyTask, $unifiedTask, $actor);
    }

    private function canActorOperateSurveyPlan(
        Member $actor,
        array $rolePermissions,
        bool $isOwner,
        SurveyPlan $surveyPlan
    ): bool {
        if ($isOwner) {
            return true;
        }
        if (app(ConstructionAuthorizationService::class)->matchesAnyPermission(
            $rolePermissions,
            ['execution.edit', 'execution_task.manage', 'execution.manage', 'survey_plan.manage']
        )) {
            return true;
        }

        return $surveyPlan->planMembers()->where('member_id', $actor->getKey())->exists();
    }

    /**
     * @return array{0: ?TaskChecklist, 1: ?TaskChecklistItem, 2: ?ExecutionTask, 3: ?Task, 4: ?SurveyPlan}
     */
    private function resolveChecklistItemsForProject(
        Project $project,
        int $checklistId,
        Request $request,
        TaskMirrorSyncService $sync
    ): array {
        $legacyItem = null;
        $unifiedItem = null;
        $execTask = null;
        $unifiedTask = null;
        $surveyPlan = null;

        if ($request->filled('task_id') || $request->filled('legacy_task_id') || $request->filled('unified_task_id')) {
            $hintId = (int) ($request->input('task_id') ?: $request->input('unified_task_id') ?: $request->input('legacy_task_id'));
            $pair = $sync->resolvePair(
                $hintId,
                $project->id,
                $request->input('task_source'),
                $request->filled('legacy_task_id') ? (int) $request->input('legacy_task_id') : null,
                $request->filled('unified_task_id') ? (int) $request->input('unified_task_id') : null
            );
            $execTask = $pair['legacy'];
            $unifiedTask = $pair['unified'];

            if ($unifiedTask) {
                $unifiedItem = TaskChecklistItem::where('id', $checklistId)
                    ->where('task_id', $unifiedTask->id)
                    ->where('project_id', $project->id)
                    ->first();
            }
            if ($execTask) {
                $legacyItem = TaskChecklist::where('id', $checklistId)
                    ->where('execution_task_id', $execTask->id)
                    ->first();
            }
        }

        if (!$unifiedItem && !$legacyItem) {
            $unifiedItem = TaskChecklistItem::where('id', $checklistId)->where('project_id', $project->id)->first();
            if ($unifiedItem) {
                $unifiedTask = Task::where('project_id', $project->id)->find($unifiedItem->task_id);
                $execTask = $unifiedTask ? $sync->findMatchingLegacyForUnified($unifiedTask) : null;
            }
        }

        if (!$legacyItem && !$unifiedItem) {
            $candidateLegacy = TaskChecklist::find($checklistId);
            if ($candidateLegacy) {
                if ($candidateLegacy->execution_task_id) {
                    $et = ExecutionTask::where('id', $candidateLegacy->execution_task_id)->where('project_id', $project->id)->first();
                    if ($et) {
                        $legacyItem = $candidateLegacy;
                        $execTask = $et;
                        $unifiedTask = $sync->findMatchingUnifiedForLegacy($et);
                    }
                } elseif ($candidateLegacy->survey_plan_id) {
                    $sp = SurveyPlan::where('id', $candidateLegacy->survey_plan_id)->where('project_id', $project->id)->first();
                    if ($sp) {
                        $legacyItem = $candidateLegacy;
                        $surveyPlan = $sp;
                    }
                }
            }
        }

        return [$legacyItem, $unifiedItem, $execTask, $unifiedTask, $surveyPlan];
    }

    /**
     * Returns an empty relation when the active role lacks any required permission.
     */
    private function withPermission($query, array $permissions, array $activePermissions)
    {
        if (array_intersect($permissions, $activePermissions) === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * Enforces member + exact project + active role + role permission.
     */
    private function authorizeActionForContext(
        Member $actor,
        ConstructionMemberContextService $contextService,
        Project $project,
        ?string $requestedRole,
        array $permissions
    ): void {
        /** @var ConstructionAuthorizationService $authorization */
        $authorization = app(ConstructionAuthorizationService::class);
        if ($authorization->isProjectOwnerOrSuperAdminEmulating($actor)) {
            return;
        }

        try {
            $context = $contextService->getWebContext($actor, $requestedRole, $project->getKey());
        } catch (AuthorizationException) {
            abort(403);
        }

        $activeRole = $context['active_role'];

        if ($activeRole === null) {
            abort(403);
        }

        /** @var ConstructionAuthorizationService $authorization */
        $authorization = app(ConstructionAuthorizationService::class);

        $rolePermissions = $authorization->getPermissionsForRole(
            $actor,
            $activeRole,
            $project->getKey()
        );

        if (array_intersect($permissions, $rolePermissions) === []) {
            abort(403);
        }
    }

    private function serializeContext(array $context): array
    {
        /** @var ConstructionAuthorizationService $authorization */
        $authorization = app(ConstructionAuthorizationService::class);

        $activeProject = $context['active_project'];

        $availableRoles = $activeProject !== null
            ? $authorization->getRoles($context['member'], $activeProject->getKey())
            : $authorization->getGlobalRoles($context['member']);

        return [
            'member' => $context['member'],
            'roles' => $context['roles'],
            'available_roles' => $availableRoles,
            'projects' => $context['projects']->load(['company', 'client']),
            'permissions' => $context['permissions'],
            'active_role' => $context['active_role'],
            'active_project' => $context['active_project'],
        ];
    }

    private function dashboardData(Member $member, array $context): array
    {
        $overview = app(MemberDashboardOverviewService::class)->buildOverview($member, $context);
        $activeRole = $context['active_role'];
        $activeProject = $context['active_project'];
        $permissions = $context['permissions'];

        if ($activeRole === null || $activeProject === null) {
            return [
                'overview' => $overview,
            ];
        }

        $projectId = $activeProject->getKey();
        $assignedTaskIds = $this->assignedTaskIdsForActor($member);

        $canonicalSlug = app(MemberRoleRedirectResolver::class)->normalizeRoleToken($activeRole->slug) ?? $activeRole->slug;
        $roleMetrics = [];

        if ($canonicalSlug === 'surveyor' && array_intersect(['survey.view', 'survey_plan.manage'], $permissions)) {
            $roleMetrics = [
                'assigned_surveys' => SurveyPlan::where('project_id', $projectId)
                    ->whereHas('planMembers', fn ($q) => $q->where('member_id', $member->getKey()))
                    ->count(),
            ];
        } elseif ($canonicalSlug === 'vehicle_driver' && in_array('vehicle_tracking.manage', $permissions)) {
            // Separate assigned vehicles section removed per driver home page requirements
            $roleMetrics = [];
        } elseif ($canonicalSlug === 'site_employee'
            && array_intersect(['execution.task.view', 'execution_task.manage'], $permissions)) {
            $roleMetrics = [
                'active_tasks' => ExecutionTask::whereIn('id', $assignedTaskIds)
                    ->where('project_id', $projectId)
                    ->whereIn('status', ['planned', 'in_progress', 'blocked'])
                    ->count(),
                'open_attendance' => in_array('attendance.mark', $permissions)
                    ? AttendanceRecord::where('member_id', $member->getKey())
                        ->where('project_id', $projectId)
                        ->whereNull('check_out_at')
                        ->count()
                    : 0,
                'submitted_reports' => in_array('dpr.submit', $permissions)
                    ? DailyProgressReport::where('submitted_by_member_id', $member->getKey())
                        ->where('project_id', $projectId)
                        ->count()
                    : 0,
            ];
        } elseif ($canonicalSlug === 'draft_person' && in_array('drafting.manage', $permissions)) {
            $roleMetrics = [
                'drafting_jobs' => DraftingJob::where('project_id', $projectId)
                    ->where('assigned_to_member_id', $member->getKey())
                    ->count(),
            ];
        } elseif ($canonicalSlug === 'review_approver' && in_array('drawing_approval.manage', $permissions)) {
            $roleMetrics = [
                'pending_approvals' => DrawingApproval::where('project_id', $projectId)
                    ->where('decision', 'pending')
                    ->count(),
            ];
        }

        return [
            'overview' => $overview,
            ...$roleMetrics,
        ];
    }
}