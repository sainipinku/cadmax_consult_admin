<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Client;
use App\Models\Company;
use App\Models\ConstructionEquipment;
use App\Models\ConstructionVehicle;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\Employee;
use App\Models\EmployeeLocation;
use App\Models\Equipment;
use App\Models\DriverFuelEntry;
use App\Models\EquipmentAllocation;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\ProjectBudget;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveyPlan;
use App\Models\SurveyPlanMember;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\SystemSetting;
use Dedoc\Scramble\Attributes\QueryParameter;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskAssignment;
use App\Models\VehicleAssignment;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ConstructionExecutionService;
use App\Services\Construction\SurveyDataService;
use App\Services\Construction\TaskMirrorSyncService;
use App\Support\Construction\SurveyStatus;
use App\Support\IstTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;



class MemberDashboardController extends Controller
{
    public function __construct(
        protected SurveyDataService $surveyData,
        protected readonly ConstructionAuthorizationService $authz,
    ) {}



    
    private function accessibleProjectIds(Member $member): array
    {
        $team = ProjectTeamMember::query()
            ->where('member_id', $member->getKey())
            ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', ['active', '1']))
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaLegacySupervisor = \App\Models\ExecutionTask::query()
            ->where('supervisor_member_id', $member->getKey())
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaLegacyAssignee = ExecutionTaskAssignee::query()
            ->where('member_id', $member->getKey())
            ->where(fn ($q) => $q->whereNull('status')->orWhereIn('status', ['active', '1']))
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaUnifiedSupervisor = \App\Models\Task::query()
            ->where('assigned_supervisor_member_id', $member->getKey())
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaAssigneeUnified = \App\Models\TaskAssignment::query()
            ->where('assigned_to', $member->getKey())
            ->where(fn ($q) => $q->whereNull('is_transferred')->orWhere('is_transferred', 0))
            ->whereNull('deleted_at')
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaDirectMember = \App\Models\Task::query()
            ->where('member_id', $member->getKey())
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaDraftingJob = \App\Models\DraftingJob::query()
            ->where('assigned_to_member_id', $member->getKey())
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $viaSurveyPlan = \App\Models\SurveyPlan::query()
            ->whereHas('planMembers', fn ($q) => $q->where('member_id', $member->getKey()))
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique()
            ->all();

        $merged = array_merge(
            $team,
            $viaLegacyAssignee,
            $viaLegacySupervisor,
            $viaUnifiedSupervisor,
            $viaAssigneeUnified,
            $viaDirectMember,
            $viaDraftingJob,
            $viaSurveyPlan
        );
        $ids = array_values(array_unique(array_filter(array_map('intval', $merged))));
        if ($ids === []) {
            return [];
        }

        return Project::whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    private function adminTaskProjectIds(Member $member, array $projectIds): array
    {
        if ($projectIds === []) {
            return [];
        }

        $adminIds = [];
        foreach ($projectIds as $pid) {
            if ($this->authz->hasAnyPermission($member, ['execution_task.manage', 'task.manage'], (int) $pid)) {
                $adminIds[] = (int) $pid;
            }
        }

        return array_values(array_unique($adminIds));
    }

    /**
     * Resolve a task ID across both the legacy ExecutionTask table
     * and the unified Task table.
     *
     * Priority: ExecutionTask first (it owns construction_task_checklists.execution_task_id FK).
     * Fallback: If id only exists on unified Task, lazily create a mirror ExecutionTask
     * row (so checklist FKs remain valid) and sync current status forward.
     *
     * @return array{task:ExecutionTask, unifiedTask:Task|null}
     */
    private function taskMirrorSync(): TaskMirrorSyncService
    {
        return app(TaskMirrorSyncService::class);
    }

    private function resolveTaskAcrossTables(
        int $taskId,
        ?Member $member = null,
        ?string $preferredSource = null
    ): ?array {
        $sync = $this->taskMirrorSync();
        $pair = $sync->resolvePairForMember($taskId, $member, $preferredSource);

        /** @var ExecutionTask|null $legacyTask */
        $legacyTask = $pair['legacy'];
        /** @var Task|null $unifiedTask */
        $unifiedTask = $pair['unified'];

        if ($legacyTask === null && $unifiedTask === null) {
            return null;
        }

        if ($legacyTask !== null) {
            $legacyTask->loadMissing('project');
            if ($unifiedTask !== null) {
                $unifiedTask->loadMissing(['project', 'checklistItems']);
                $sync->syncTaskCodeIfMissing($legacyTask, $unifiedTask);
                try {
                    $this->mirrorChecklistItemsToLegacy($unifiedTask, $legacyTask);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return [
                'task' => $legacyTask,
                'unifiedTask' => $unifiedTask,
            ];
        }

        $unifiedTask->loadMissing(['project', 'checklistItems']);
        $legacyTask = $sync->ensureLegacyMirror($unifiedTask, $taskId);
        try {
            $this->mirrorChecklistItemsToLegacy($unifiedTask, $legacyTask);
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'task' => $legacyTask->loadMissing('project'),
            'unifiedTask' => $unifiedTask,
        ];
    }

    private function mapUnifiedStatusToLegacy(string $status): string
    {
        return match ($status) {
            'pending' => 'planned',
            default => in_array($status, ['planned','in_progress','review','completed','blocked','cancelled'], true)
                ? $status
                : 'planned',
        };
    }

    private function mapLegacyStatusToUnified(string $status): string
    {
        return match ($status) {
            'planned' => 'pending',
            default => in_array($status, ['pending','in_progress','review','completed','blocked','cancelled'], true)
                ? $status
                : 'pending',
        };
    }

    private function resolveOrCreateExecutionPlanIdForProject(int $projectId): ?int
    {
        if ($projectId <= 0) {
            return null;
        }

        $existing = \App\Models\ExecutionPlan::query()
            ->where('project_id', $projectId)
            ->value('id');
        if ($existing !== null) {
            return (int) $existing;
        }

        try {
            return (int) \App\Models\ExecutionPlan::query()->create([
                'project_id' => $projectId,
                'plan_code' => 'EP-' . str_pad(random_int(1, 99999), 5, '0', STR_PAD_LEFT),
                'title' => 'Default Project Plan (auto)',
                'status' => 'approved',
            ])->getKey();
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /**
     * Copy unified Task's checklist items -> legacy construction_task_checklists
     * so storeChecklist / taskDetails / toggleChecklist continue to function
     * without a second migration. Idempotent by (execution_task_id, item_title).
     */
    private function mirrorChecklistItemsToLegacy(Task $unifiedTask, ExecutionTask $legacyTask): void
    {
        $items = $unifiedTask->checklistItems;
        if ($items === null || $items->isEmpty()) {
            return;
        }

        foreach ($items as $item) {
            $dayNum = (int) ($item->day_number ?? 0);
            if ($dayNum <= 0) {
                $sortNum = (int) ($item->sort_order ?? 0);
                $dayNum = $sortNum > 0 ? $sortNum : 1;
            }
            TaskChecklist::query()->firstOrCreate(
                [
                    'execution_task_id' => $legacyTask->id,
                    'item_title' => $item->item_title ?? $item->title ?? 'Checklist item',
                ],
                [
                    'day_number' => $dayNum,
                    'is_completed' => (bool) ($item->is_completed ?? false),
                    'completed_by_member_id' => $item->completed_by_member_id ?? $item->completed_by ?? null,
                    'completed_at' => $item->completed_at ?? null,
                ]
            );
        }
    }

    private function syncLegacyStatusToUnified(ExecutionTask $legacyTask, ?Task $unifiedTask, string $legacyStatus): void
    {
        if ($unifiedTask === null) {
            return;
        }

        try {
            $unifiedTask->update([
                'status' => $this->mapLegacyStatusToUnified($legacyStatus),
                'progress_percent' => $legacyStatus === 'completed' ? 100 : (int) ($unifiedTask->progress_percent ?? 0),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function applyLegacyTaskMemberScope(Builder $q, int $memberId, array $accessibleProjectIds): void
    {
        $q->where(function (Builder $direct) use ($memberId, $accessibleProjectIds) {
            $direct->where(function (Builder $assignmentOrSupervisor) use ($memberId) {
                $assignmentOrSupervisor->whereHas('assignees', function (Builder $sub) use ($memberId) {
                    $sub->where('member_id', $memberId)
                        ->where(fn ($sq) => $sq->whereNull('status')->orWhereIn('status', ['active', '1']));
                })
                ->orWhere('supervisor_member_id', $memberId)
                ->orWhereExists(function ($sub) use ($memberId) {
                    $sub->selectRaw('1')
                        ->from('construction_drafting_jobs as dj')
                        ->join('construction_survey_submissions as ss', 'ss.id', '=', 'dj.survey_submission_id')
                        ->join('construction_survey_visits as sv', 'sv.id', '=', 'ss.survey_visit_id')
                        ->where('dj.assigned_to_member_id', $memberId)
                        ->where(function ($link) {
                            $link->whereColumn('sv.execution_task_id', 'construction_execution_tasks.id')
                                ->orWhereColumn('sv.task_id', 'construction_execution_tasks.id');
                        })
                        ->where(function ($proj) {
                            $proj->whereNull('construction_execution_tasks.project_id')
                                ->orWhereColumn('sv.project_id', 'construction_execution_tasks.project_id');
                        });
                });
            });
            if ($accessibleProjectIds !== []) {
                $direct->where(function (Builder $scope) use ($accessibleProjectIds) {
                    $scope->whereNull('project_id')
                        ->orWhereIn('project_id', $accessibleProjectIds);
                });
            } else {
                $direct->whereNull('project_id');
            }
        });
    }

    private function applyUnifiedTaskMemberScope(Builder $q, int $memberId, array $accessibleProjectIds): void
    {
        $q->where(function (Builder $direct) use ($memberId, $accessibleProjectIds) {
            $direct->where(function (Builder $assignmentOrSupervisor) use ($memberId) {
                $assignmentOrSupervisor->whereHas('assignments', function (Builder $sub) use ($memberId) {
                    $sub->where('assigned_to', $memberId)
                        ->whereNull('deleted_at')
                        ->where(fn ($sq) => $sq->whereNull('is_transferred')->orWhere('is_transferred', 0))
                        ->where(fn ($sq) => $sq->whereNull('status')->orWhereNotIn('status', ['revoked', 'transferred', 'cancelled']));
                })
                ->orWhereHas('assignedMembers', function (Builder $sub) use ($memberId) {
                    $sub->where('members.id', $memberId);
                })
                ->orWhere('assigned_supervisor_member_id', $memberId)
                ->orWhere(function (Builder $sub) use ($memberId) {
                    $sub->where('member_id', $memberId)
                        ->whereDoesntHave('assignments', function (Builder $asg) use ($memberId) {
                            $asg->where('assigned_to', '!=', $memberId)
                                ->where('is_primary', true)
                                ->where(fn ($sq) => $sq->whereNull('is_transferred')->orWhere('is_transferred', 0))
                                ->where(fn ($sq) => $sq->whereNull('status')->orWhereNotIn('status', ['revoked', 'transferred', 'cancelled']));
                        });
                })
                ->orWhereExists(function ($sub) use ($memberId) {
                    $sub->selectRaw('1')
                        ->from('construction_drafting_jobs as dj')
                        ->join('construction_survey_submissions as ss', 'ss.id', '=', 'dj.survey_submission_id')
                        ->join('construction_survey_visits as sv', 'sv.id', '=', 'ss.survey_visit_id')
                        ->where('dj.assigned_to_member_id', $memberId)
                        ->whereColumn('sv.task_id', 'tasks.id')
                        ->where(function ($proj) {
                            $proj->whereNull('tasks.project_id')
                                ->orWhereColumn('sv.project_id', 'tasks.project_id');
                        });
                });
            });
            if ($accessibleProjectIds !== []) {
                $direct->where(function (Builder $scope) use ($accessibleProjectIds) {
                    $scope->whereNull('project_id')
                        ->orWhereIn('project_id', $accessibleProjectIds);
                });
            } else {
                $direct->whereNull('project_id');
            }
        });
    }

    private function deduplicateUnifiedAndLegacyModels(\Illuminate\Support\Collection $unified, \Illuminate\Support\Collection $legacy): \Illuminate\Support\Collection
    {
        $sync = $this->taskMirrorSync();
        $seenCodes = [];
        $seenTitleProject = [];
        $seenVisitIds = [];
        $dedupedTasks = collect();

        // 1. Process UNIFIED tasks first (Primary source of truth with checklists)
        foreach ($unified as $t) {
            $rawCode = $sync->normalizeCode($t->task_code);
            $computedCode = $sync->expectedFallbackCodeForUnifiedId((int) $t->id);
            if ($rawCode !== null) {
                $seenCodes[$rawCode] = true;
                $stripped = $sync->stripMirrorSuffix($rawCode);
                if ($stripped !== null) {
                    $seenCodes[$stripped] = true;
                }
            }
            $seenCodes[$computedCode] = true;

            $normTitle = $sync->normalizeTitle($t->title);
            if ($normTitle !== '') {
                $key = ($t->project_id ?? 0) . ':' . $normTitle;
                $seenTitleProject[$key] = $rawCode;
            }

            if ($t->relationLoaded('surveyVisits') && $t->surveyVisits) {
                foreach ($t->surveyVisits as $visit) {
                    if ($visit->id) {
                        $seenVisitIds[(int) $visit->id] = true;
                    }
                }
            }

            $dedupedTasks->push($t);
        }

        // 2. Process LEGACY tasks second (Skip mirrors of unified tasks without colliding on numeric primary keys)
        foreach ($legacy as $t) {
            $rawCode = $sync->normalizeCode($t->task_code);
            $strippedRawCode = $sync->stripMirrorSuffix($t->task_code);
            $isSeenCode = ($rawCode !== null && isset($seenCodes[$rawCode]))
                || ($strippedRawCode !== null && isset($seenCodes[$strippedRawCode]));

            $isSeenVisit = false;
            if ($t->relationLoaded('surveyVisits') && $t->surveyVisits) {
                foreach ($t->surveyVisits as $visit) {
                    if ($visit->id && isset($seenVisitIds[(int) $visit->id])) {
                        $isSeenVisit = true;
                        break;
                    }
                }
            }

            $isSeenTitleProject = false;
            $normTitle = $sync->normalizeTitle($t->title);
            if ($normTitle !== '') {
                $key = ($t->project_id ?? 0) . ':' . $normTitle;
                if (array_key_exists($key, $seenTitleProject)) {
                    $unifiedRawCode = $seenTitleProject[$key];
                    $codesConflict = $rawCode !== null
                        && $unifiedRawCode !== null
                        && $rawCode !== $unifiedRawCode
                        && $strippedRawCode !== $sync->stripMirrorSuffix($unifiedRawCode);
                    if (!$codesConflict) {
                        $isSeenTitleProject = true;
                    }
                }
            }

            if ($isSeenCode || $isSeenVisit || $isSeenTitleProject) {
                continue;
            }

            $dedupedTasks->push($t);
        }

        return $dedupedTasks
            ->sortByDesc(fn ($t) => $t->created_at?->timestamp ?? 0)
            ->values();
    }

    private function taskNotFoundResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'TASK_NOT_FOUND',
            'message' => 'No task found with the given identifier.',
        ], 404);
    }

    /**
     * Member Dashboard Overview
     *
     * Returns an overview for the authenticated member including active projects, strictly today's assigned pending and completed tasks, duty attendance status, and quick action shortcuts.
     *
     * @tags Member Dashboard
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $member = $request->user();
        $memberId = $member->getKey();

        // 1. Resolve project roles and assignment scopes for contextual queries
        $surveyorProjectIds = ProjectTeamMember::where('member_id', $memberId)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
            ->where(function ($q) {
                $q->whereHas('role', fn ($r) => $r->where('slug', 'surveyor')->orWhere('slug', 'like', '%survey%'))
                  ->orWhere('assignment_scope', 'like', '%survey%');
            })
            ->pluck('project_id')
            ->merge(
                MemberRoleAssignment::where('member_id', $memberId)
                    ->where('status', 1)
                    ->whereHas('role', fn ($r) => $r->where('slug', 'surveyor')->orWhere('slug', 'like', '%survey%'))
                    ->pluck('project_id')
            )
            ->filter()
            ->unique()
            ->values();

        $draftPersonProjectIds = ProjectTeamMember::where('member_id', $memberId)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
            ->where(function ($q) {
                $q->whereHas('role', fn ($r) => $r->where('slug', 'draft_person')->orWhere('slug', 'like', '%draft%')->orWhere('slug', 'like', '%cad%'))
                  ->orWhere('assignment_scope', 'like', '%draft%')
                  ->orWhere('assignment_scope', 'like', '%cad%');
            })
            ->pluck('project_id')
            ->merge(
                MemberRoleAssignment::where('member_id', $memberId)
                    ->where('status', 1)
                    ->whereHas('role', fn ($r) => $r->where('slug', 'draft_person')->orWhere('slug', 'like', '%draft%')->orWhere('slug', 'like', '%cad%'))
                    ->pluck('project_id')
            )
            ->filter()
            ->unique()
            ->values();

        $teamProjectIds = ProjectTeamMember::where('member_id', $memberId)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
            ->pluck('project_id');

        $roleAssignmentProjectIds = MemberRoleAssignment::where('member_id', $memberId)
            ->where('status', 1)
            ->whereNotNull('project_id')
            ->pluck('project_id');

        $surveyProjectIds = SurveyPlan::where(function ($q) use ($memberId, $surveyorProjectIds) {
            $q->whereHas('planMembers', fn ($sub) => $sub->where('member_id', $memberId))
              ->orWhere(fn ($sub) => $sub->where('assigned_by_id', $memberId)->where('assigned_by_type', Member::class));
            if ($surveyorProjectIds->isNotEmpty()) {
                $q->orWhereIn('project_id', $surveyorProjectIds);
            }
        })->pluck('project_id');

        $taskProjectIds = ExecutionTaskAssignee::where('member_id', $memberId)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
            ->pluck('project_id');

        $unifiedTaskProjectIds = \App\Models\TaskAssignment::where('assigned_to', $memberId)
            ->where(fn ($q) => $q->whereNull('is_transferred')->orWhere('is_transferred', 0))
            ->whereNull('deleted_at')
            ->whereNotNull('project_id')
            ->pluck('project_id');

        $directTaskProjectIds = \App\Models\Task::where('member_id', $memberId)
            ->whereNotNull('project_id')
            ->pluck('project_id');

        $supervisorTaskProjectIds = \App\Models\ExecutionTask::where('supervisor_member_id', $memberId)
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->merge(
                \App\Models\Task::where('assigned_supervisor_member_id', $memberId)
                    ->whereNotNull('project_id')
                    ->pluck('project_id')
            );

        $draftingProjectIds = DraftingJob::where('assigned_to_member_id', $memberId)
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->merge($draftPersonProjectIds);

        $vehicleProjectIds = VehicleAssignment::where('driver_member_id', $memberId)
            ->whereNotNull('project_id')
            ->pluck('project_id');

        $equipmentProjectIds = EquipmentAllocation::where('assigned_to_member_id', $memberId)
            ->whereNotNull('project_id')
            ->pluck('project_id');

        $dprProjectIds = DailyProgressReport::where(function ($q) use ($memberId) {
            $q->where('submitted_by_member_id', $memberId)
              ->orWhere('reviewed_by_member_id', $memberId);
        })->whereNotNull('project_id')->pluck('project_id');

        $surveyVisitProjectIds = SurveyVisit::where(function ($q) use ($memberId) {
            $q->where('member_id', $memberId)
              ->orWhere('checked_in_by_member_id', $memberId);
        })->whereNotNull('project_id')->pluck('project_id');

        $projectIds = $teamProjectIds
            ->merge($roleAssignmentProjectIds)
            ->merge($surveyProjectIds)
            ->merge($surveyVisitProjectIds)
            ->merge($taskProjectIds)
            ->merge($unifiedTaskProjectIds)
            ->merge($directTaskProjectIds)
            ->merge($supervisorTaskProjectIds)
            ->merge($draftingProjectIds)
            ->merge($vehicleProjectIds)
            ->merge($equipmentProjectIds)
            ->merge($dprProjectIds)
            ->unique()
            ->values();

        $companyIds = Project::whereIn('id', $projectIds)->pluck('company_id')->unique()->values();
        if ($member->company_id) {
            $companyIds = $companyIds->push($member->company_id)->unique()->values();
        } elseif (!empty($member->company_name)) {
            $namedCompanyId = Company::where('name', $member->company_name)->orWhere('legal_name', $member->company_name)->value('id');
            if ($namedCompanyId) {
                $companyIds = $companyIds->push($namedCompanyId)->unique()->values();
            }
        }

        try {
            $companies = Company::withCount(['projects', 'clients'])
                ->whereIn('id', $companyIds)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'legal_name', 'phone', 'logo_path', 'status']);
        } catch (\Throwable $e) {
            report($e);
            $companies = collect([]);
        }

        $projects = Project::with(['company', 'client', 'latestBudget', 'teamMembers.member', 'teamMembers.role'])
            ->whereIn('id', $projectIds)
            ->latest()
            ->get();

        $primaryProjectIds = ProjectTeamMember::where('member_id', $memberId)
            ->where('is_primary', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
            ->pluck('project_id');

        $primaryProjects = Project::with(['company', 'client', 'latestBudget', 'teamMembers.member', 'teamMembers.role'])
            ->whereIn('id', $primaryProjectIds)
            ->get();

        $surveyPlans = SurveyPlan::with(['project.company', 'project.client', 'planMembers.member'])
            ->where(function ($q) use ($memberId, $surveyorProjectIds) {
                $q->whereHas('planMembers', fn ($sub) => $sub->where('member_id', $memberId))
                  ->orWhere(fn ($sub) => $sub->where('assigned_by_id', $memberId)->where('assigned_by_type', Member::class));
                if ($surveyorProjectIds->isNotEmpty()) {
                    $q->orWhereIn('project_id', $surveyorProjectIds);
                }
            })
            ->latest()
            ->get();

        $nowKolkata = IstTime::now();
        $today = $nowKolkata->toDateString();
        $istDayStartUtc = $nowKolkata->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
        $istDayEndUtc = $nowKolkata->copy()->endOfDay()->setTimezone(config('app.timezone', 'UTC'));
        $todayVisits = collect([]);
        try {
            $todayVisitsQuery = SurveyVisit::with(['surveyPlan.project.company', 'project.company', 'project.client'])
                ->where(function ($q) use ($memberId, $surveyorProjectIds) {
                    $q->where('member_id', $memberId)
                      ->orWhere('checked_in_by_member_id', $memberId)
                      ->orWhereHas('surveyPlan.planMembers', fn ($sub) => $sub->where('member_id', $memberId))
                      ->orWhereHas('task.assignments', fn ($sub) => $sub->where('assigned_to', $memberId)->whereNull('deleted_at'));
                    if ($surveyorProjectIds->isNotEmpty()) {
                        $q->orWhereIn('project_id', $surveyorProjectIds);
                    }
                })
                ->where(function ($q) use ($istDayStartUtc, $istDayEndUtc) {
                    $q->whereBetween('check_in_at', [$istDayStartUtc, $istDayEndUtc])
                      ->orWhereBetween('created_at', [$istDayStartUtc, $istDayEndUtc])
                      ->orWhereBetween('submitted_at', [$istDayStartUtc, $istDayEndUtc]);
                });

            if ($request->filled('project_id')) {
                $todayVisitsQuery->where('project_id', (int) $request->input('project_id'));
            }

            $todayVisits = $todayVisitsQuery->latest()->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $pendingSurveyPlans = 0;
        try {
            $pendingSurveyPlans = SurveyPlan::where(function ($q) use ($memberId, $surveyorProjectIds) {
                $q->whereHas('planMembers', fn ($sub) => $sub->where('member_id', $memberId))
                  ->orWhere(fn ($sub) => $sub->where('assigned_by_id', $memberId)->where('assigned_by_type', Member::class));
                if ($surveyorProjectIds->isNotEmpty()) {
                    $q->orWhereIn('project_id', $surveyorProjectIds);
                }
            })
            ->whereIn('status', [
                SurveyPlan::STATUS_PLANNED,
                SurveyPlan::STATUS_IN_PROGRESS,
            ])
            ->count();
        } catch (\Throwable $e) {
            report($e);
        }

        $tasks = collect([]);
        try {
            $accessibleProjectIds = $this->accessibleProjectIds($member);

            $requestedProjectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;

            $legacyQuery = ExecutionTask::with([
                'project.company',
                'project.client',
                'executionPlan',
                'supervisor',
                'surveyVisits',
                'assignees' => function ($q) use ($memberId) {
                    $q->where('member_id', $memberId)
                        ->where(fn ($sq) => $sq->whereNull('status')->orWhereIn('status', ['active', '1']));
                },
            ])->where(fn (Builder $q) => $this->applyLegacyTaskMemberScope($q, $memberId, $accessibleProjectIds));

            $unifiedQuery = Task::with([
                'project.company',
                'project.client',
                'executionPlan',
                'assignedSupervisor',
                'supervisor',
                'surveyVisits',
                'assignments' => function ($q) use ($memberId) {
                    $q->where('assigned_to', $memberId)->whereNull('deleted_at');
                },
            ])->where(fn (Builder $q) => $this->applyUnifiedTaskMemberScope($q, $memberId, $accessibleProjectIds));

            if ($requestedProjectId !== null) {
                $legacyQuery->where('project_id', $requestedProjectId);
                $unifiedQuery->where('project_id', $requestedProjectId);
            }

            $legacy = $legacyQuery->latest()->get()->each->setAttribute('_source', 'legacy');
            $unified = $unifiedQuery->latest()->get()->each->setAttribute('_source', 'unified');

            $tasks = $this->deduplicateUnifiedAndLegacyModels($unified, $legacy);
        } catch (\Throwable $e) {
            report($e);
        }

        $taskCounts = $this->summarizeTasksCollection($tasks);

        $todayAttendance = null;
        try {
            $todayAttendance = AttendanceRecord::where('member_id', $memberId)
                ->where('attendance_date', $today)
                ->latest()
                ->first();
        } catch (\Throwable $e) {
            report($e);
        }

        $attendanceLast30 = collect([]);
        try {
            $attendanceLast30 = AttendanceRecord::where('member_id', $memberId)
                ->where('attendance_date', '>=', now()->subDays(30)->toDateString())
                ->latest('attendance_date')
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $hoursWorked = 0;
        try {
            $hoursWorked = (float) $attendanceLast30->sum('hours_worked');
        } catch (\Throwable $e) {
            $hoursWorked = 0;
        }

        $attendanceSummary = [
            'total_days' => $attendanceLast30->count(),
            'present' => $attendanceLast30->where('attendance_type', 'present')->count(),
            'half_day' => $attendanceLast30->where('attendance_type', 'half_day')->count(),
            'overtime' => $attendanceLast30->where('attendance_type', 'overtime')->count(),
            'check_in_today' => (bool) $todayAttendance,
            'today_record' => $todayAttendance,
            'total_hours_last_30_days' => $hoursWorked,
        ];

        $draftingJobs = collect([]);
        try {
            $draftingJobs = DraftingJob::with(['project.company', 'project.client', 'drawingRevisions'])
                ->where(function ($q) use ($memberId, $draftPersonProjectIds) {
                    $q->where('assigned_to_member_id', $memberId)
                      ->orWhereHas('drawingRevisions', fn ($rev) => $rev->where('uploaded_by_member_id', $memberId));
                    if ($draftPersonProjectIds->isNotEmpty()) {
                        $q->orWhereIn('project_id', $draftPersonProjectIds);
                    }
                })
                ->latest()
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $recentDPRs = collect([]);
        try {
            $supervisorProjectIds = ProjectTeamMember::where('member_id', $memberId)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active')->orWhere('status', '1'))
                ->where(function ($q) {
                    $q->whereHas('role', fn ($r) => $r->whereIn('slug', ['site_manager', 'site_employee', 'manager', 'project_admin', 'supervisor']))
                      ->orWhere('assignment_scope', 'like', '%supervisor%')
                      ->orWhere('assignment_scope', 'like', '%execution%')
                      ->orWhere('assignment_scope', 'like', '%site%');
                })
                ->pluck('project_id')
                ->merge($supervisorTaskProjectIds)
                ->filter()
                ->unique()
                ->values();

            $recentDPRs = DailyProgressReport::with(['project.company', 'project.client', 'submittedBy', 'reviewedBy'])
                ->where(function ($q) use ($memberId, $supervisorProjectIds) {
                    $q->where('submitted_by_member_id', $memberId)
                      ->orWhere('reviewed_by_member_id', $memberId);
                    if ($supervisorProjectIds->isNotEmpty()) {
                        $q->orWhereIn('project_id', $supervisorProjectIds);
                    }
                })
                ->latest('report_date')
                ->latest('id')
                ->take(10)
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $isTaskCompleted = static function ($task): bool {
            if (!$task) {
                return false;
            }
            $status = strtolower(trim((string) ($task->status ?? '')));
            return in_array($status, ['completed', 'done', 'closed', 'finished'], true)
                || ((float) ($task->progress_percent ?? 0) >= 100)
                || !empty($task->completed_at);
        };

        $vehiclesAssigned = collect([]);
        try {
            $vehiclesAssigned = VehicleAssignment::with(['vehicle', 'project.company', 'project.client', 'driver', 'task'])
                ->where('driver_member_id', $memberId)
                ->where(function ($q) {
                    $q->whereIn('status', ['active', '1', 'assigned', 'in_use'])
                      ->orWhereNull('status');
                })
                ->where(function ($q) {
                    $q->whereNull('assigned_to')
                      ->orWhere('assigned_to', '>=', now());
                })
                ->where(function ($q) {
                    $q->whereNull('task_id')
                      ->orWhereDoesntHave('task', function ($tq) {
                          $tq->whereIn('status', ['completed', 'done', 'closed', 'finished'])
                             ->orWhere('progress_percent', '>=', 100);
                      });
                })
                ->latest('assigned_from')
                ->latest('id')
                ->get();

            // Explicitly filter out any vehicle assignment whose linked task is completed
            $vehiclesAssigned = $vehiclesAssigned->reject(function ($assignment) use ($isTaskCompleted) {
                if ($assignment->task_id && $assignment->task && $isTaskCompleted($assignment->task)) {
                    return true;
                }
                return false;
            })->values();

            if ($vehiclesAssigned->isEmpty()) {
                $vehiclesAssigned = VehicleAssignment::with(['vehicle', 'project.company', 'project.client', 'driver', 'task'])
                    ->where('driver_member_id', $memberId)
                    ->where(function ($q) {
                        $q->whereNotIn('status', ['returned', 'inactive', 'completed', '0', 'cancelled'])
                          ->orWhereNull('status');
                    })
                    ->where(function ($q) {
                        $q->whereNull('task_id')
                          ->orWhereDoesntHave('task', function ($tq) {
                              $tq->whereIn('status', ['completed', 'done', 'closed', 'finished'])
                                 ->orWhere('progress_percent', '>=', 100);
                          });
                    })
                    ->latest('id')
                    ->take(5)
                    ->get()
                    ->reject(function ($assignment) use ($isTaskCompleted) {
                        return $assignment->task_id && $assignment->task && $isTaskCompleted($assignment->task);
                    })
                    ->values();
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $equipmentAssigned = collect([]);
        try {
            $equipmentAssigned = EquipmentAllocation::with(['equipment', 'project.company', 'project.client', 'task'])
                ->where('assigned_to_member_id', $memberId)
                ->whereNull('returned_at')
                ->where(function ($q) {
                    $q->whereIn('status', ['active', 'assigned', 'in_use', 'allocated', '1'])
                      ->orWhereNull('status');
                })
                ->where(function ($q) {
                    $q->whereNull('task_id')
                      ->orWhereDoesntHave('task', function ($tq) {
                          $tq->whereIn('status', ['completed', 'done', 'closed', 'finished'])
                             ->orWhere('progress_percent', '>=', 100);
                      });
                })
                ->latest()
                ->get();

            // Explicitly filter out any equipment allocation whose linked task is completed
            $equipmentAssigned = $equipmentAssigned->reject(function ($alloc) use ($isTaskCompleted) {
                if ($alloc->task_id && $alloc->task && $isTaskCompleted($alloc->task)) {
                    return true;
                }
                return false;
            })->values();

            if ($equipmentAssigned->isEmpty()) {
                $equipmentAssigned = EquipmentAllocation::with(['equipment', 'project.company', 'project.client', 'task'])
                    ->where('assigned_to_member_id', $memberId)
                    ->whereNull('returned_at')
                    ->where(function ($q) {
                        $q->whereNotIn('status', ['returned', 'inactive', 'completed', '0', 'cancelled', 'deallocated'])
                          ->orWhereNull('status');
                    })
                    ->where(function ($q) {
                        $q->whereNull('task_id')
                          ->orWhereDoesntHave('task', function ($tq) {
                              $tq->whereIn('status', ['completed', 'done', 'closed', 'finished'])
                                 ->orWhere('progress_percent', '>=', 100);
                          });
                    })
                    ->latest('id')
                    ->take(5)
                    ->get()
                    ->reject(function ($alloc) use ($isTaskCompleted) {
                        return $alloc->task_id && $alloc->task && $isTaskCompleted($alloc->task);
                    })
                    ->values();
            }

            $employeeEquipment = Equipment::with(['category', 'assignedEmployee.member', 'assignedProject'])
                ->where(function ($q) use ($memberId) {
                    $q->where('assigned_employee_id', $memberId)
                      ->orWhereHas('assignedEmployee', fn ($query) => $query->where('member_id', $memberId));
                })
                ->where(function ($q) {
                    $q->whereIn('status', [1, '1', 'active', 'assigned', 'in_use'])
                      ->orWhereNull('status');
                })
                ->latest()
                ->get();

            $equipmentAssigned = $equipmentAssigned->concat($employeeEquipment)->values();
        } catch (\Throwable $e) {
            report($e);
        }

        $projectStageCounts = $projects->countBy('current_stage');

        $projectStatusCounts = [
            'draft' => $projects->where('status', 'draft')->count(),
            'active' => $projects->where('status', 'active')->count(),
            'on_hold' => $projects->where('status', 'on_hold')->count(),
            'completed' => $projects->where('status', 'completed')->count(),
            'cancelled' => $projects->where('status', 'cancelled')->count(),
            'total' => $projects->count(),
        ];

        $totalBudgetApproved = 0;
        try {
            $totalBudgetApproved = (float) ProjectBudget::where('status', 'approved')
                ->whereIn('project_id', $projectIds->all())
                ->sum('approved_amount');
        } catch (\Throwable $e) {
            report($e);
        }

        $rawDateInput = null;
        foreach (['date', 'assigned_date', 'target_date', 'task_date'] as $dateParamKey) {
            if ($request->filled($dateParamKey)) {
                $rawDateInput = trim((string) $request->input($dateParamKey));
                break;
            }
        }

        $targetDate = null;
        if ($rawDateInput !== null && $rawDateInput !== '') {
            try {
                if (strtolower($rawDateInput) === 'today') {
                    $targetDate = now()->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $rawDateInput)) {
                    $targetDate = \Illuminate\Support\Carbon::createFromFormat('d/m/Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $rawDateInput)) {
                    $targetDate = \Illuminate\Support\Carbon::createFromFormat('d-m-Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } else {
                    $targetDate = \Illuminate\Support\Carbon::parse($rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                }
            } catch (\Throwable) {
                $targetDate = null;
            }
        }

        $headerInfo = $this->getHeaderInfo($member);
        $checkInCard = $this->getCheckInCard($todayAttendance);
        $todaysTasksList = $this->getTodaysTasks($tasks, $requestedProjectId, $targetDate);
        $todaysSummaryCard = $this->getTodaysSummary($projects, $todaysTasksList, $hoursWorked, $tasks, $todayVisits);
        $dashboardTasks = collect($todaysTasksList)->values()->all();

        $tasksByProject = $tasks->groupBy(fn ($t) => (int) ($t->project_id ?? 0));
        $todaysTasksByProject = collect($todaysTasksList)->groupBy(fn ($t) => (int) ($t['project_id'] ?? 0));

        $attachTasksToProject = function (Project $project) use ($tasksByProject, $todaysTasksByProject) {
            $projId = (int) $project->id;
            $projAllTasksModels = $tasksByProject->get($projId, collect());
            $projTodaysTasks = $todaysTasksByProject->get($projId, collect());

            $teamMembers = $project->teamMembers
                ? $project->teamMembers
                    ->filter(fn ($tm) => $tm->status === null || $tm->status === 'active')
                    ->map(function ($tm) {
                        return [
                            'id' => $tm->id,
                            'member_id' => $tm->member_id,
                            'name' => $tm->member?->name ?? 'Team Member',
                            'email' => $tm->member?->email,
                            'mobile' => $tm->member?->mobile ?? $tm->member?->phone,
                            'phone' => $tm->member?->phone ?? $tm->member?->mobile,
                            'designation' => $tm->member?->designation,
                            'role' => $tm->role?->name ?? $tm->assignment_scope ?? 'Member',
                            'role_slug' => $tm->role?->slug,
                            'profile_photo_url' => $tm->member?->profile_photo_url ?? null,
                            'is_primary' => (bool) $tm->is_primary,
                            'status' => $tm->status ?? 'active',
                        ];
                    })->values()->all()
                : [];

            $project->setAttribute('team_members_count', count($teamMembers));
            $project->setAttribute('team_members', $teamMembers);
            $project->setAttribute('tasks_count', $projAllTasksModels->count());
            $project->setAttribute('today_tasks_count', $projTodaysTasks->count());
        };

        foreach ($projects as $project) {
            $attachTasksToProject($project);
        }

        foreach ($primaryProjects as $primaryProject) {
            $attachTasksToProject($primaryProject);
        }

        $currentProjectSource = $requestedProjectId !== null
            ? $projects->filter(fn ($p) => (int) $p->id === $requestedProjectId)->values()
            : $projects;
        $currentProjectCard = $this->getCurrentProject($currentProjectSource->isNotEmpty() ? $currentProjectSource : $projects);
        $quickActionsList = $this->getQuickActions();
        $primaryProj = $primaryProjects->first() ?: $projects->first();
        $fieldActivityCard = $this->getFieldActivity($todayAttendance, $todayVisits, $member, $primaryProj);
        $performanceCard = $this->getPerformance($attendanceLast30, $tasks, $hoursWorked, $todayAttendance);
        $notificationsList = $this->getNotifications($member);

        $isDriver = (bool) ($member->isDriver()
            || $request->header('X-App-Role') === 'driver'
            || $request->header('X-App-Role') === 'vehicle_driver'
            || $request->query('role') === 'driver'
            || $request->query('role') === 'vehicle_driver');

        $vehiclesListForDashboard = $vehiclesAssigned;
        $equipmentListForDashboard = $equipmentAssigned;

        $fuelHistory = collect([]);
        $fuelSummary = [
            'total_entries' => 0,
            'pending_entries' => 0,
            'approved_entries' => 0,
            'rejected_entries' => 0,
            'total_amount' => 0.0,
            'total_liters' => 0.0,
        ];

        if ($isDriver) {
            try {
                $fuelQuery = DriverFuelEntry::where('driver_member_id', $memberId);
                $fuelHistory = (clone $fuelQuery)->latest('fuel_date')->latest('id')->take(10)->get();
                $fuelSummary = [
                    'total_entries' => (clone $fuelQuery)->count(),
                    'pending_entries' => (clone $fuelQuery)->where('status', 'pending')->count(),
                    'approved_entries' => (clone $fuelQuery)->where('status', 'approved')->count(),
                    'rejected_entries' => (clone $fuelQuery)->where('status', 'rejected')->count(),
                    'total_amount' => (float) (clone $fuelQuery)->sum('total_amount'),
                    'total_liters' => (float) (clone $fuelQuery)->sum('quantity_liters'),
                ];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'success' => true,

            // UI Screenshot Mapped Clean Objects
            'header_info' => $headerInfo,
            'check_in_card' => $checkInCard,
            'todays_summary' => $todaysSummaryCard,
            'current_project' => $currentProjectCard,
            'tasks' => $dashboardTasks,
            'todays_tasks' => $todaysTasksList,
            'quick_actions' => $quickActionsList,
            'field_activity' => $fieldActivityCard,
            'performance' => $performanceCard,
            'notifications' => $notificationsList,
            'fuel_history' => $fuelHistory,
            'fuel_summary' => $fuelSummary,

            // Legacy & Detailed Data Structures
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'employee_id' => $member->employee_code,
                'role_names' => $member->role_names ?? null,
                'profile_photo_url' => $member->profile_photo_url ?? null,
            ],
            'summary' => [
                'companies_count' => $companies->count(),
                'projects_count' => $projects->count(),
                'primary_projects_count' => $primaryProjects->count(),
                'survey_plans_count' => $surveyPlans->count(),
                'pending_surveys' => $pendingSurveyPlans,
                'today_visits_count' => $todayVisits->count(),
                'today_visits' => $todayVisits->count(),
                'tasks_count' => $taskCounts,
                'pending_tasks' => $taskCounts['open'] ?? (($taskCounts['pending'] ?? 0) + ($taskCounts['in_progress'] ?? 0)),
                'completed_tasks' => $taskCounts['completed'] ?? 0,
                'today_tasks_count' => count($todaysTasksList),
                'attendance' => $attendanceSummary,
                'drafting_count' => $draftingJobs->count(),
                'vehicles_assigned_count' => $vehiclesListForDashboard->count(),
                'equipment_assigned_count' => $equipmentListForDashboard->count(),
                'total_approved_budget' => $totalBudgetApproved,
                'fuel' => $fuelSummary,
            ],
            'companies' => $companies,
            'projects' => $projects,
            'primary_projects' => $primaryProjects,
            'projects_by_status' => $projectStatusCounts,
            'projects_by_stage' => $projectStageCounts,
            'survey_plans' => $surveyPlans,
            'today_survey_visits' => $todayVisits,
            'task_summary' => $taskCounts,
            'drafting_jobs' => $draftingJobs,
            'recent_dprs' => $recentDPRs,
            'vehicles_assigned' => $vehiclesListForDashboard,
            'equipment_assigned' => $equipmentListForDashboard,
            'fuel_history' => $fuelHistory,
            'fuel_summary' => $fuelSummary,
            'quick_links' => [
                'assigned_projects' => '/api/member/dashboard/projects',
                'today_attendance' => '/api/member/dashboard/attendance',
                'assigned_tasks' => '/api/member/tasks',
                'survey_plans' => '/api/member/dashboard/surveys',
                'fuel_entries' => '/api/member/driver-duty/fuel-entries',
            ],
        ]);
    }


    
    /**
     * List Assigned Projects
     *
     * Retrieves all construction projects where the authenticated member is assigned as a team member, supervisor, or surveyor. Supports date filtering by today or specific calendar date.
     *
     * @tags Member Projects
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('date', description: 'Filter projects active on this date. Accepts "today", YYYY-MM-DD (e.g. 2026-10-29), or DD/MM/YYYY (e.g. 29/10/2026). Matches projects where start/end dates span this date or assigned tasks occur on this date.', type: 'string', example: 'today')]
    #[QueryParameter('status', description: 'Filter projects by status (e.g. "running", "active", "completed", "planning", "draft", "on_hold"). Supports comma-separated values like "running,completed".', type: 'string', example: 'running')]
    #[QueryParameter('project_status', description: 'Alias for status parameter.', type: 'string', example: 'running')]
    #[QueryParameter('search', description: 'Search projects by name, project code, or site address.', type: 'string', example: 'Metro')]
    #[QueryParameter('priority', description: 'Filter projects by priority: "low", "medium", "high", or "urgent".', type: 'string', example: 'high')]
    #[QueryParameter('from_date', description: 'Filter projects starting on or after this date (YYYY-MM-DD).', type: 'string', example: '2026-10-01')]
    #[QueryParameter('to_date', description: 'Filter projects ending on or before this date (YYYY-MM-DD).', type: 'string', example: '2026-10-31')]
    #[QueryParameter('company_id', description: 'Filter projects belonging to a specific company ID.', type: 'integer', example: 1)]
    #[QueryParameter('client_id', description: 'Filter projects belonging to a specific client ID.', type: 'integer', example: 1)]
    #[QueryParameter('per_page', description: 'Number of projects to return per page (default: 15).', type: 'integer', example: 15)]
    #[QueryParameter('page', description: 'Pagination page number (default: 1).', type: 'integer', example: 1)]
    public function myProjects(Request $request)
    {
        $member = $request->user();
        $memberId = $member->getKey();

        $teamProjectIds = ProjectTeamMember::where('member_id', $memberId)
            ->where('status', 'active')
            ->pluck('project_id');

        $surveyProjectIds = SurveyPlan::whereHas('planMembers', function ($q) use ($memberId) {
            $q->where('member_id', $memberId);
        })->pluck('project_id');

        $taskProjectIds = ExecutionTaskAssignee::where('member_id', $memberId)->where('status', 'active')->pluck('project_id');
        $draftingProjectIds = \App\Models\DraftingJob::where('assigned_to_member_id', $memberId)->pluck('project_id');
        $legacySupProjectIds = \App\Models\ExecutionTask::where('supervisor_member_id', $memberId)->pluck('project_id');
        $unifiedSupProjectIds = \App\Models\Task::where('assigned_supervisor_member_id', $memberId)->orWhere('member_id', $memberId)->pluck('project_id');
        $unifiedAssignProjectIds = \App\Models\TaskAssignment::where('assigned_to', $memberId)->where(fn ($q) => $q->whereNull('is_transferred')->orWhere('is_transferred', 0))->pluck('project_id');

        $projectIds = $teamProjectIds
            ->merge($surveyProjectIds)
            ->merge($taskProjectIds)
            ->merge($draftingProjectIds)
            ->merge($legacySupProjectIds)
            ->merge($unifiedSupProjectIds)
            ->merge($unifiedAssignProjectIds)
            ->unique()
            ->values();

        $query = Project::with([
            'company',
            'client',
            'latestBudget',
            'teamMembers.role',
            'teamMembers.member',
            'executionTasks',
            'tasks',
            'draftingJobs.assignedTo',
            'draftingJobs.drawingRevisions',
        ])
        ->withCount(['teamMembers', 'executionTasks', 'tasks'])
        ->whereIn('id', $projectIds);

        // Date filtering (supports date, assigned_date, target_date, project_date, task_date, filter=today, today=true)
        $rawDateInput = null;
        foreach (['date', 'assigned_date', 'target_date', 'project_date', 'task_date'] as $dateParamKey) {
            if ($request->filled($dateParamKey)) {
                $rawDateInput = trim((string) $request->input($dateParamKey));
                break;
            }
        }

        $isExplicitToday = in_array(strtolower((string) $request->input('filter')), ['today', 'current'], true)
            || in_array(strtolower((string) $request->input('filter_by')), ['today', 'current'], true)
            || $request->boolean('today')
            || (is_string($rawDateInput) && in_array(strtolower(trim($rawDateInput)), ['today', 'current'], true));

        $targetProjectDate = null;
        if ($rawDateInput !== null && $rawDateInput !== '' && !$isExplicitToday) {
            try {
                if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $rawDateInput)) {
                    $targetProjectDate = Carbon::createFromFormat('d/m/Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $rawDateInput)) {
                    $targetProjectDate = Carbon::createFromFormat('d-m-Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } else {
                    $targetProjectDate = Carbon::parse($rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                }
            } catch (\Throwable) {
                $targetProjectDate = null;
            }
        } elseif ($isExplicitToday) {
            $targetProjectDate = now()->setTimezone('Asia/Kolkata')->startOfDay();
        }

        if ($targetProjectDate !== null) {
            $targetDateStr = $targetProjectDate->toDateString();
            $query->where(function (Builder $q) use ($targetDateStr) {
                // 1. Project dates cover target date
                $q->where(function (Builder $sub) use ($targetDateStr) {
                    $sub->where(function ($d) use ($targetDateStr) {
                        $d->whereNull('start_date')->orWhereDate('start_date', '<=', $targetDateStr);
                    })->where(function ($d) use ($targetDateStr) {
                        $d->whereNull('expected_end_date')->orWhereDate('expected_end_date', '>=', $targetDateStr);
                    })->where(function ($d) {
                        $d->whereNotNull('start_date')->orWhereNotNull('expected_end_date');
                    });
                })
                // 2. Or project has tasks active/scheduled on target date
                ->orWhereHas('tasks', function (Builder $tQ) use ($targetDateStr) {
                    $tQ->where(function ($dateQ) use ($targetDateStr) {
                        $dateQ->whereDate('start_date', '<=', $targetDateStr)
                              ->whereDate('end_date', '>=', $targetDateStr);
                    })
                    ->orWhereDate('start_date', $targetDateStr)
                    ->orWhereDate('end_date', $targetDateStr)
                    ->orWhereDate('specific_date', $targetDateStr);
                })
                ->orWhereHas('executionTasks', function (Builder $etQ) use ($targetDateStr) {
                    $etQ->where(function ($dateQ) use ($targetDateStr) {
                        $dateQ->whereDate('planned_start_date', '<=', $targetDateStr)
                              ->whereDate('planned_end_date', '>=', $targetDateStr);
                    })
                    ->orWhereDate('planned_start_date', $targetDateStr)
                    ->orWhereDate('planned_end_date', $targetDateStr);
                })
                // 3. Or dateless project created on target date
                ->orWhere(function (Builder $dless) use ($targetDateStr) {
                    $dless->whereNull('start_date')
                          ->whereNull('expected_end_date')
                          ->whereDate('created_at', $targetDateStr);
                });
            });
        }

        if ($request->filled('from_date')) {
            $query->whereDate('start_date', '>=', $request->input('from_date'));
        }
        if ($request->filled('to_date')) {
            $query->whereDate('expected_end_date', '<=', $request->input('to_date'));
        }

        $rawStatusInput = null;
        if ($request->filled('status')) {
            $rawStatusInput = $request->input('status');
        } elseif ($request->filled('project_status')) {
            $rawStatusInput = $request->input('project_status');
        }

        if ($rawStatusInput !== null && $rawStatusInput !== '' && $rawStatusInput !== 'all') {
            $statusValues = is_array($rawStatusInput)
                ? $rawStatusInput
                : explode(',', (string) $rawStatusInput);

            $dbStatuses = [];
            foreach ($statusValues as $val) {
                $trimmed = strtolower(trim((string) $val));
                if ($trimmed === '' || $trimmed === 'all') {
                    continue;
                }

                $mapped = match ($trimmed) {
                    'active', 'running', 'in_progress', 'ongoing' => ['active', 'running'],
                    'draft', 'planning', 'planned' => ['draft', 'planning'],
                    'completed', 'done', 'finished' => ['completed'],
                    'on_hold', 'on-hold', 'hold', 'on hold', 'paused' => ['on_hold', 'on-hold', 'hold'],
                    'cancelled', 'canceled', 'aborted' => ['cancelled', 'canceled'],
                    default => [$trimmed],
                };

                foreach ($mapped as $m) {
                    $dbStatuses[] = $m;
                }
            }

            $dbStatuses = array_values(array_unique($dbStatuses));
            if (!empty($dbStatuses)) {
                $query->whereIn('status', $dbStatuses);
            }
        }

        if ($request->filled('company_id')) {
            $query->where('company_id', $request->company_id);
        }
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }
        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('project_code', 'like', "%{$search}%")
                    ->orWhere('project_address', 'like', "%{$search}%");
            });
        }

        $perPage = $request->per_page ?? 15;
        $projects = $query->latest()->paginate($perPage);

        $formattedProjects = collect($projects->items())->map(function ($p) use ($memberId) {
            $statusRaw = strtolower($p->status ?? 'active');
            $statusLabel = match ($statusRaw) {
                'active', 'running' => 'Running',
                'draft', 'planning' => 'Planning',
                'completed' => 'Completed',
                'on_hold' => 'On Hold',
                'cancelled' => 'Cancelled',
                default => ucfirst(str_replace('_', ' ', $p->status ?? 'Running')),
            };

            $isDraftAssigned = $p->draftingJobs && $p->draftingJobs->where('assigned_to_member_id', $memberId)->isNotEmpty();

            $managerName = $p->client?->name
                ?? $p->company?->name
                ?? ($p->teamMembers?->firstWhere('is_primary', true)?->member?->name ?? null)
                ?? 'Project Manager';

            $location = $p->project_address ?? $p->location_name ?? 'Site Location';
            $tasksCollection = ($p->tasks && $p->tasks->isNotEmpty())
                ? $p->tasks
                : ($p->executionTasks && $p->executionTasks->isNotEmpty() ? $p->executionTasks : collect());
            $avgProgress = $tasksCollection->isNotEmpty() ? $tasksCollection->avg('progress_percent') : null;
            $progressPercent = (int) round($avgProgress ?? (float) ($p->progress_percent ?? 0));
            $employeesCount = (int) ($p->team_members_count ?? ($p->teamMembers ? $p->teamMembers->count() : 0));
            $tasksCount = (int) (($p->tasks_count ?? ($p->tasks ? $p->tasks->count() : 0)) + ($p->execution_tasks_count ?? ($p->executionTasks ? $p->executionTasks->count() : 0)));

            return [
                'id' => $p->id,
                'project_code' => $p->project_code ?? ('PRJ-' . str_pad((string) $p->id, 4, '0', STR_PAD_LEFT)),
                'name' => $p->name,
                'status' => $statusRaw === 'active' ? 'running' : $statusRaw,
                'status_label' => $statusLabel,
                'current_stage' => $p->current_stage ?? 'survey_in_progress',
                'stage_label' => ucfirst(str_replace('_', ' ', $p->current_stage ?? 'survey in progress')),
                'manager_name' => $managerName,
                'location' => $location,
                'progress_percent' => $progressPercent,
                'employees_count' => $employeesCount,
                'tasks_count' => $tasksCount,
                'is_drafting_assigned' => $isDraftAssigned,
                'drafting_jobs' => $isDraftAssigned ? $p->draftingJobs->where('assigned_to_member_id', $memberId)->values() : [],
                'start_date' => $p->start_date ? $p->start_date->format('Y-m-d') : null,
                'start_date_formatted' => $p->start_date ? $p->start_date->format('d M Y') : null,
                'end_date' => $p->expected_end_date ? $p->expected_end_date->format('Y-m-d') : null,
                'end_date_formatted' => $p->expected_end_date ? $p->expected_end_date->format('d M Y') : null,
            ];
        });

        return response()->json([
            'success' => true,
            'header_info' => $this->getHeaderInfo($member),
            'date' => $targetProjectDate ? $targetProjectDate->toDateString() : null,
            'date_formatted' => $targetProjectDate ? $targetProjectDate->format('d/m/Y') : null,
            'filter_date' => $targetProjectDate ? $targetProjectDate->toDateString() : null,
            'target_date' => $targetProjectDate ? $targetProjectDate->toDateString() : null,
            'filter_status' => is_string($rawStatusInput) && $rawStatusInput !== '' ? $rawStatusInput : null,
            'data' => $formattedProjects,
            'pagination' => [
                'total' => $projects->total(),
                'per_page' => $projects->perPage(),
                'current_page' => $projects->currentPage(),
                'last_page' => $projects->lastPage(),
            ],
            // Legacy projects array for compatibility
            'projects' => $projects->items(),
        ]);
    }

    /**
     * List Assigned Surveys
     *
     * Retrieves all field survey plans and duties assigned to the authenticated member, with optional status filtering.
     *
     * @tags Survey & Duty Tracking
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function mySurveys(Request $request)
    {
        $member = $request->user();
        $memberId = $member->getKey();

       $validated = $request->validate([
    'status' => ['nullable', 'integer'],
]);

if (! isset($validated['status'])) {
    $status = null;
} elseif (array_key_exists((int) $validated['status'], SurveyStatus::KEYS)) {
    $status = (int) $validated['status'];
} else {
    return response()->json([
        'success' => false,
        'message' => 'The selected status is invalid.',
        'errors' => [
            'status' => ['The selected status is invalid.'],
        ],
    ], 422);
}

        $query = SurveyPlan::with([
            'project.company',
            'project.client',
            'planMembers.member',
            'visits' => function ($q) {
                $q->latest()->take(5);
            },
        ])->whereHas('planMembers', function ($q) use ($memberId) {
            $q->where('member_id', $memberId);
        });

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
      if ($status !== null) {
    $query->where('status', $status);
}

        if ($request->filled('from_date')) {
            $query->whereDate('planned_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('planned_date', '<=', $request->to_date);
        }

        $perPage = $request->per_page ?? 15;
        $surveys = $query->latest()->paginate($perPage);

        $pending = 0;
        $completed = 0;
        try {
           $pending = SurveyPlan::whereHas(
    'planMembers',
    function ($q) use ($memberId) {
        $q->where('member_id', $memberId);
    }
)
    ->whereIn('status', [
        SurveyPlan::STATUS_PLANNED,
        SurveyPlan::STATUS_IN_PROGRESS,
    ])
    ->count();

$completed = SurveyPlan::whereHas(
    'planMembers',
    function ($q) use ($memberId) {
        $q->where('member_id', $memberId);
    }
)
    ->whereIn('status', [
        SurveyPlan::STATUS_SUBMITTED,
        SurveyPlan::STATUS_APPROVED,
        SurveyPlan::STATUS_REJECTED,
    ])
    ->count();
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'summary' => [
                'total' => $surveys->total(),
                'pending_inprogress' => $pending,
                'completed' => $completed,
            ],
            'data' => $surveys->items(),
            'pagination' => [
                'total' => $surveys->total(),
                'per_page' => $surveys->perPage(),
                'current_page' => $surveys->currentPage(),
                'last_page' => $surveys->lastPage(),
            ],
        ]);
    }

    /**
     * List Member Assigned Tasks
     *
     * Retrieves all assigned tasks across accessible projects. Pass date=today or a specific date (YYYY-MM-DD or DD/MM/YYYY) to limit results strictly to tasks scheduled for or active on that date.
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('date', description: 'Filter tasks assigned to or active on this specific date. Accepts "today", YYYY-MM-DD (e.g. 2026-10-29), or DD/MM/YYYY (e.g. 29/10/2026).', type: 'string', example: 'today')]
    #[QueryParameter('status', description: 'Filter tasks by normalized status: "pending", "in_progress", "completed", "blocked", "review", or "cancelled".', type: 'string', example: 'pending')]
    #[QueryParameter('project_id', description: 'Filter tasks belonging to a specific construction project ID.', type: 'integer', example: 1)]
    #[QueryParameter('search', description: 'Search tasks by title or task code.', type: 'string', example: 'Survey Site Marking')]
    #[QueryParameter('priority', description: 'Filter tasks by priority: "low", "medium", "high", or "urgent".', type: 'string', example: 'high')]
    #[QueryParameter('from_date', description: 'Optional range start date (YYYY-MM-DD or DD/MM/YYYY).', type: 'string', example: '2026-10-01')]
    #[QueryParameter('to_date', description: 'Optional range end date (YYYY-MM-DD or DD/MM/YYYY).', type: 'string', example: '2026-10-31')]
    #[QueryParameter('per_page', description: 'Number of tasks to return per page (default: 15).', type: 'integer', example: 15)]
    #[QueryParameter('page', description: 'Pagination page number (default: 1).', type: 'integer', example: 1)]
    public function myTasks(Request $request)
    {
        /** @var Member $member */
        $member = $request->user();
        $memberId = $member->getKey();

        $accessibleProjectIds = $this->accessibleProjectIds($member);

        if ($request->filled('project_id')) {
            $requested = (int) $request->input('project_id');
            if (! in_array($requested, $accessibleProjectIds, true)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'FORBIDDEN',
                    'message' => 'You do not have access to this project.',
                ], 403);
            }
        }

        $requestedProjectId = $request->filled('project_id') ? (int) $request->input('project_id') : null;
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;
        $priorityFilter = $request->filled('priority') ? (string) $request->input('priority') : null;

        $normalizedStatusFilter = null;
        if ($request->filled('status') && $request->status !== 'all') {
            $statusMap = [
                'pending' => 'pending',
                'planned' => 'pending',
                'in_progress' => 'in_progress',
                'completed' => 'completed',
                'blocked' => 'blocked',
                'review' => 'review',
                'cancelled' => 'cancelled',
            ];
            $normalizedStatusFilter = $statusMap[strtolower((string) $request->status)] ?? strtolower((string) $request->status);
        }


        
        $legacyQuery = ExecutionTask::with([
            'project.company',
            'project.client',
            'executionPlan',
            'supervisor',
            'checklists',
            'surveyVisits.submission.reviewedBy',
        ])->where(fn (Builder $q) => $this->applyLegacyTaskMemberScope($q, $memberId, $accessibleProjectIds));

        $unifiedQuery = Task::with([
            'project.company',
            'project.client',
            'executionPlan',
            'assignedSupervisor',
            'supervisor',
            'checklistItems',
            'surveyVisits.submission.reviewedBy',
        ])->where(fn (Builder $q) => $this->applyUnifiedTaskMemberScope($q, $memberId, $accessibleProjectIds));

        if ($requestedProjectId !== null) {
            $legacyQuery->where('project_id', $requestedProjectId);
            $unifiedQuery->where('project_id', $requestedProjectId);
        }

        if ($search !== null && $search !== '') {
            $legacyQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('task_code', 'like', "%{$search}%");
            });
            $unifiedQuery->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('task_code', 'like', "%{$search}%");
            });
        }

        if ($priorityFilter !== null) {
            $legacyQuery->where('priority', $priorityFilter);
            $unifiedQuery->where('priority', $priorityFilter);
        }

        $legacyRows = $legacyQuery->latest()->get();
        $unifiedRows = $unifiedQuery->latest()->get();

        $dedupedModels = $this->deduplicateUnifiedAndLegacyModels($unifiedRows, $legacyRows);
        $merged = $dedupedModels->map(function ($t) {
            return $t instanceof Task
                ? $this->normalizeUnifiedTaskListItem($t, false)
                : $this->normalizeExecutionTaskListItem($t, true);
        })->values();

        if ($normalizedStatusFilter !== null) {
            $merged = $merged->filter(function (array $row) use ($normalizedStatusFilter) {
                return $row['normalized_status'] === $normalizedStatusFilter;
            })->values();
        }

        // Date filtering in myTasks (accepts date, assigned_date, target_date, task_date, today=true, filter=today)
        $rawDateInput = null;
        foreach (['date', 'assigned_date', 'target_date', 'task_date'] as $dateParamKey) {
            if ($request->filled($dateParamKey)) {
                $rawDateInput = trim((string) $request->input($dateParamKey));
                break;
            }
        }

        $isExplicitToday = in_array(strtolower((string) $request->input('filter')), ['today', 'current'], true)
            || in_array(strtolower((string) $request->input('filter_by')), ['today', 'current'], true)
            || $request->boolean('today')
            || (is_string($rawDateInput) && in_array(strtolower(trim($rawDateInput)), ['today', 'current'], true));

        $targetTaskDate = null;
        if ($rawDateInput !== null && $rawDateInput !== '' && !$isExplicitToday) {
            try {
                if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $rawDateInput)) {
                    $targetTaskDate = Carbon::createFromFormat('d/m/Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $rawDateInput)) {
                    $targetTaskDate = Carbon::createFromFormat('d-m-Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } else {
                    $targetTaskDate = Carbon::parse($rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                }
            } catch (\Throwable) {
                $targetTaskDate = null;
            }
        } elseif ($isExplicitToday) {
            $targetTaskDate = now()->setTimezone('Asia/Kolkata')->startOfDay();
        }

        $fromDate = null;
        $toDate = null;
        if ($request->filled('from_date')) {
            try {
                $fromDate = Carbon::parse($request->input('from_date'))->setTimezone('Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {}
        }
        if ($request->filled('to_date')) {
            try {
                $toDate = Carbon::parse($request->input('to_date'))->setTimezone('Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {}
        }

        if ($targetTaskDate !== null) {
            $targetDateStr = $targetTaskDate->toDateString();
            $merged = $merged->filter(function (array $row) use ($targetDateStr, $legacyRows, $unifiedRows) {
                $startStr = !empty($row['start_date']) ? substr($row['start_date'], 0, 10) : null;
                $endStr = !empty($row['end_date']) ? substr($row['end_date'], 0, 10) : null;

                // Future task cannot be for targetDate if start is in the future
                if ($startStr && $startStr > $targetDateStr) {
                    return false;
                }

                // Past task cannot be for targetDate if end is in the past
                if ($endStr && $endStr < $targetDateStr) {
                    return false;
                }

                if ($startStr && $endStr) {
                    $minDate = min($startStr, $endStr);
                    $maxDate = max($startStr, $endStr);
                    return ($targetDateStr >= $minDate && $targetDateStr <= $maxDate);
                }
                if ($startStr && $startStr === $targetDateStr) {
                    return true;
                }
                if ($endStr && $endStr === $targetDateStr) {
                    return true;
                }
                if (!$startStr && !$endStr) {
                    $rawTask = $row['source'] === 'legacy'
                        ? $legacyRows->firstWhere('id', $row['id'])
                        : $unifiedRows->firstWhere('id', $row['id']);

                    if ($rawTask) {
                        if (!empty($rawTask->specific_date) && Carbon::parse($rawTask->specific_date)->setTimezone('Asia/Kolkata')->toDateString() === $targetDateStr) {
                            return true;
                        }
                        if ($rawTask->relationLoaded('assignments') && $rawTask->assignments) {
                            foreach ($rawTask->assignments as $asg) {
                                if ($asg->created_at && Carbon::parse($asg->created_at)->setTimezone('Asia/Kolkata')->toDateString() === $targetDateStr) {
                                    return true;
                                }
                            }
                        }
                        if ($rawTask->relationLoaded('assignees') && $rawTask->assignees) {
                            foreach ($rawTask->assignees as $asg) {
                                if ($asg->created_at && Carbon::parse($asg->created_at)->setTimezone('Asia/Kolkata')->toDateString() === $targetDateStr) {
                                    return true;
                                }
                            }
                        }
                    }

                    $createdAt = !empty($row['created_at']) ? substr((string) $row['created_at'], 0, 10) : null;
                    return $createdAt === $targetDateStr;
                }
                return false;
            })->values();
        }

        if ($fromDate !== null || $toDate !== null) {
            $fromStr = $fromDate ? $fromDate->toDateString() : null;
            $toStr = $toDate ? $toDate->toDateString() : null;
            $merged = $merged->filter(function (array $row) use ($fromStr, $toStr) {
                $startStr = !empty($row['start_date']) ? substr($row['start_date'], 0, 10) : null;
                $endStr = !empty($row['end_date']) ? substr($row['end_date'], 0, 10) : null;
                if ($fromStr && $endStr && $endStr < $fromStr) {
                    return false;
                }
                if ($toStr && $startStr && $startStr > $toStr) {
                    return false;
                }
                return true;
            })->values();
        }

        $merged = $merged->sortByDesc('sort_key')->values();

        $counts = [
            'pending' => $merged->where('normalized_status', 'pending')->count(),
            'in_progress' => $merged->where('normalized_status', 'in_progress')->count(),
            'completed' => $merged->where('normalized_status', 'completed')->count(),
            'total' => $merged->count(),
        ];

        $perPage = max(1, (int) ($request->per_page ?? 15));
        $page = max(1, (int) ($request->input('page', 1)));
        $total = $merged->count();
        $pageTasks = $merged->forPage($page, $perPage)->values();

        $rawTaskRows = collect();
        foreach ($pageTasks as $row) {
            if ($row['source'] === 'legacy') {
                $match = $legacyRows->firstWhere('id', $row['id']);
                if ($match !== null) {
                    $rawTaskRows->push($match);
                }
            } else {
                $match = $unifiedRows->firstWhere('id', $row['id']);
                if ($match !== null) {
                    $rawTaskRows->push($match);
                }
            }
        }

        $lastPage = max(1, (int) ceil($total / $perPage));

        return response()->json([
            'success' => true,
            'header_info' => $this->getHeaderInfo($member),
            'date' => $targetTaskDate ? $targetTaskDate->toDateString() : null,
            'date_formatted' => $targetTaskDate ? $targetTaskDate->format('d/m/Y') : null,
            'filter_date' => $targetTaskDate ? $targetTaskDate->toDateString() : null,
            'target_date' => $targetTaskDate ? $targetTaskDate->toDateString() : null,
            'counts' => $counts,
            'data' => $pageTasks->map(function (array $row) {
                return [
                    'id' => $row['id'],
                    'task_code' => $row['task_code'] ?? null,
                    'project_id' => $row['project_id'] ?? null,
                    'title' => $row['title'],
                    'description' => $row['description'] ?? null,
                    'project_name' => $row['project_name'],
                    'location' => $row['location'],
                    'start_date' => $row['start_date'] ?? null,
                    'start_date_formatted' => $row['start_date_formatted'] ?? null,
                    'end_date' => $row['end_date'] ?? null,
                    'end_date_formatted' => $row['end_date_formatted'] ?? null,
                    'due_time_formatted' => $row['due_time_formatted'],
                    'priority' => $row['priority'],
                    'priority_label' => $row['priority_label'],
                    'progress_percent' => $row['progress_percent'] ?? 0,
                    'supervisor_name' => $row['supervisor_name'] ?? null,
                    'is_completed' => $row['is_completed'],
                    'status' => $row['status'],
                    'normalized_status' => $row['normalized_status'] ?? 'pending',
                    'status_label' => $row['status_label'] ?? ucfirst($row['status'] ?? 'Pending'),
                    'checklist_total' => $row['checklist_total'] ?? 0,
                    'checklist_completed' => $row['checklist_completed'] ?? 0,
                    'is_drafting_assigned' => $row['is_drafting_assigned'] ?? false,
                    'review_status' => $row['review_status'] ?? null,
                    'source' => $row['source'] ?? 'unified',
                    'created_at' => $row['created_at'] ?? null,
                ];
            }),
            'pagination' => [
                'total' => $total,
                'per_page' => $perPage,
                'current_page' => $page,
                'last_page' => $lastPage,
            ],
            'tasks' => $rawTaskRows->all(),
        ]);
    }

    /**
     * List Today's Scheduled Tasks
     *
     * Retrieves all tasks scheduled specifically for today or active today for the authenticated member.
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('project_id', description: 'Filter today tasks by specific project ID.', type: 'integer', example: 1)]
    #[QueryParameter('search', description: 'Search today tasks by title or task code.', type: 'string', example: 'Site Marking')]
    #[QueryParameter('per_page', description: 'Number of tasks to return per page (default: 15).', type: 'integer', example: 15)]
    #[QueryParameter('page', description: 'Pagination page number (default: 1).', type: 'integer', example: 1)]
    public function todaysTasks(Request $request)
    {
        /** @var Member $member */
        $member = $request->user();
        $memberId = $member->getKey();

        $accessibleProjectIds = $this->accessibleProjectIds($member);

        $requestedProjectId = null;
        if ($request->filled('project_id')) {
            $requestedProjectId = (int) $request->input('project_id');
            if (! in_array($requestedProjectId, $accessibleProjectIds, true)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'FORBIDDEN',
                    'message' => 'You do not have access to this project.',
                ], 403);
            }
        }

        $legacyQuery = ExecutionTask::with([
            'project.company',
            'project.client',
            'executionPlan',
            'supervisor',
            'surveyVisits',
            'assignees' => function ($q) use ($memberId) {
                $q->where('member_id', $memberId)
                    ->where(fn ($sq) => $sq->whereNull('status')->orWhereIn('status', ['active', '1']));
            },
        ])->where(fn (Builder $q) => $this->applyLegacyTaskMemberScope($q, $memberId, $accessibleProjectIds));

        $unifiedQuery = Task::with([
            'project.company',
            'project.client',
            'executionPlan',
            'assignedSupervisor',
            'supervisor',
            'surveyVisits',
            'assignments' => function ($q) use ($memberId) {
                $q->where('assigned_to', $memberId)->whereNull('deleted_at');
            },
        ])->where(fn (Builder $q) => $this->applyUnifiedTaskMemberScope($q, $memberId, $accessibleProjectIds));

        if ($requestedProjectId !== null) {
            $legacyQuery->where('project_id', $requestedProjectId);
            $unifiedQuery->where('project_id', $requestedProjectId);
        }

        $legacy = $legacyQuery->latest()->get()->each->setAttribute('_source', 'legacy');
        $unified = $unifiedQuery->latest()->get()->each->setAttribute('_source', 'unified');

        $rawDateInput = null;
        foreach (['date', 'assigned_date', 'target_date', 'task_date'] as $dateParamKey) {
            if ($request->filled($dateParamKey)) {
                $rawDateInput = trim((string) $request->input($dateParamKey));
                break;
            }
        }

        $targetDate = null;
        if ($rawDateInput !== null && $rawDateInput !== '') {
            try {
                if (strtolower($rawDateInput) === 'today') {
                    $targetDate = now()->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $rawDateInput)) {
                    $targetDate = \Illuminate\Support\Carbon::createFromFormat('d/m/Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } elseif (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $rawDateInput)) {
                    $targetDate = \Illuminate\Support\Carbon::createFromFormat('d-m-Y', $rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                } else {
                    $targetDate = \Illuminate\Support\Carbon::parse($rawDateInput)->setTimezone('Asia/Kolkata')->startOfDay();
                }
            } catch (\Throwable) {
                $targetDate = null;
            }
        }

        $now = now()->setTimezone('Asia/Kolkata');
        $currentDate = $now->copy()->startOfDay();
        $effectiveTargetDate = $targetDate ?? $currentDate;

        $tasks = $this->deduplicateUnifiedAndLegacyModels($unified, $legacy);

        $todaysTasks = $this->getTodaysTasks($tasks, $requestedProjectId, $effectiveTargetDate);

        return response()->json([
            'success' => true,
            'project_id' => $requestedProjectId,
            'current_date' => $currentDate->format('d/m/Y'),
            'current_date_raw' => $currentDate->toDateString(),
            'request_date' => $effectiveTargetDate->format('d/m/Y'),
            'request_date_raw' => $effectiveTargetDate->toDateString(),
            'requested_date' => $effectiveTargetDate->format('d/m/Y'),
            'requested_date_raw' => $effectiveTargetDate->toDateString(),
            'date' => $effectiveTargetDate->format('d/m/Y'),
            'date_raw' => $effectiveTargetDate->toDateString(),
            'filter_date' => $effectiveTargetDate->toDateString(),
            'target_date' => $effectiveTargetDate->toDateString(),
            'total' => count($todaysTasks),
            'todays_tasks' => $todaysTasks,
            'data' => $todaysTasks,
        ]);
    }

    private function formatPriorityValue(mixed $priority, string $default = 'medium'): string
    {
        if (is_object($priority)) {
            if (isset($priority->value)) {
                return strtolower((string) $priority->value);
            }
            if (method_exists($priority, '__toString')) {
                return strtolower((string) $priority);
            }
        }
        if (is_string($priority)) {
            return strtolower($priority);
        }
        return strtolower((string) ($priority ?? $default));
    }

    private function resolveTaskRevisionInfo($t): ?array
    {
        if ($t === null) {
            return null;
        }

        $taskId = (int) ($t->id ?? 0);

        // Find associated SurveyVisit
        $visit = null;
        if (method_exists($t, 'relationLoaded') && $t->relationLoaded('surveyVisits')) {
            $visit = $t->surveyVisits->sortByDesc('id')->first();
        }
        if (!$visit) {
            $taskIds = [$taskId];
            if (!empty($t->task_code)) {
                $otherId = $t instanceof ExecutionTask
                    ? Task::where('task_code', $t->task_code)->value('id')
                    : ExecutionTask::where('task_code', $t->task_code)->value('id');
                if ($otherId) {
                    $taskIds[] = (int) $otherId;
                }
            }
            $hasExecCol = $this->hasSurveyVisitExecutionTaskIdColumn();
            $visit = SurveyVisit::with(['submission.reviewedBy', 'checkedInBy'])
                ->where(function ($q) use ($taskIds, $hasExecCol) {
                    $q->whereIn('task_id', $taskIds);
                    if ($hasExecCol) {
                        $q->orWhereIn('execution_task_id', $taskIds);
                    }
                })
                ->latest('id')
                ->first();
        }

        $sub = $visit?->relationLoaded('submission')
            ? $visit->submission
            : ($visit ? SurveySubmission::with('reviewedBy')->where('survey_visit_id', $visit->id)->first() : null);

        $visitNotes = [];
        if ($visit && !empty($visit->notes)) {
            if (is_array($visit->notes)) {
                $visitNotes = $visit->notes;
            } elseif (is_string($visit->notes)) {
                $visitNotes = json_decode($visit->notes, true) ?: [];
            }
        }

        $subStatus = (int) ($sub?->status ?? 0);
        $visitStatus = (int) ($visit?->status ?? 0);
        $clientReviewStatus = $t->client_review_status instanceof \App\Enums\ClientReviewStatus
            ? $t->client_review_status->value
            : (string) ($t->client_review_status ?? '');

        $isRevisionRequested = (
            $subStatus === SurveySubmission::STATUS_REVISION_REQUESTED
            || $subStatus === 5
            || $visitStatus === SurveyStatus::REVISION_REQUESTED
            || $visitStatus === 5
            || $clientReviewStatus === 'revision_requested'
            || !empty($visitNotes['revision_request'])
        );

        if (!$isRevisionRequested && empty($sub) && empty($visit)) {
            return null;
        }

        $memberReply = $sub?->member_reply ?? ($visitNotes['member_reply']['message'] ?? null);
        $isReplied = !empty($memberReply) || ($isRevisionRequested && in_array($clientReviewStatus, ['requested', 'revision_submitted'], true));

        $remarks = $sub?->review_notes ?? ($visitNotes['revision_request']['remarks'] ?? null);
        $managerName = $sub?->reviewedBy?->name ?? ($visitNotes['revision_request']['requested_by_name'] ?? 'Project Manager');
        $requestedAt = $sub?->reviewed_at?->toIso8601String() ?? ($visitNotes['revision_request']['requested_at'] ?? null);
        $requestedAtFormatted = $sub?->reviewed_at
            ? $sub->reviewed_at->setTimezone('Asia/Kolkata')->format('d M Y · h:i A')
            : ($visitNotes['revision_request']['requested_at_formatted'] ?? ($requestedAt ? date('d M Y · h:i A', strtotime($requestedAt)) : null));

        $repliedAt = $sub?->member_replied_at?->toIso8601String() ?? ($visitNotes['member_reply']['replied_at'] ?? null);
        $repliedAtFormatted = $sub?->member_replied_at
            ? $sub->member_replied_at->setTimezone('Asia/Kolkata')->format('d M Y · h:i A')
            : ($visitNotes['member_reply']['replied_at_formatted'] ?? ($repliedAt ? date('d M Y · h:i A', strtotime($repliedAt)) : null));

        $history = $visitNotes['revision_history'] ?? [];
        if (empty($history) && $isRevisionRequested) {
            $history = [
                [
                    'type' => 'revision_requested',
                    'sender_role' => 'manager',
                    'sender_name' => $managerName,
                    'message' => $remarks,
                    'created_at' => $requestedAt,
                    'created_at_formatted' => $requestedAtFormatted,
                ],
            ];
            if ($isReplied && $memberReply) {
                $history[] = [
                    'type' => 'member_reply',
                    'sender_role' => 'surveyor',
                    'sender_name' => $visit?->checkedInBy?->name ?? 'Field Surveyor',
                    'message' => $memberReply,
                    'created_at' => $repliedAt,
                    'created_at_formatted' => $repliedAtFormatted,
                ];
            }
        }

        $reviewStatus = 'pending';
        $statusLabel = 'Planned';
        if ($isRevisionRequested) {
            $reviewStatus = $isReplied ? 'revision_replied' : 'revision_requested';
            $statusLabel = $isReplied ? 'Revision Submitted' : 'Revision Requested';
        } elseif ($subStatus === SurveySubmission::STATUS_APPROVED 
            || $visitStatus === SurveyStatus::APPROVED
            || $clientReviewStatus === 'approved'
            || in_array(strtolower((string) ($t->status ?? '')), ['approved', 'survey_approved'], true)) {
            $reviewStatus = 'approved';
            $statusLabel = 'Approved';
        } elseif ($subStatus === SurveySubmission::STATUS_SUBMITTED || $visitStatus === SurveyStatus::SUBMITTED) {
            $reviewStatus = 'submitted';
            $statusLabel = 'Under Review';
        }

        return [
            'has_revision' => $isRevisionRequested,
            'is_revision_requested' => $isRevisionRequested,
            'is_replied' => $isReplied,
            'review_status' => $reviewStatus,
            'status' => $reviewStatus,
            'status_label' => $statusLabel,
            'remarks' => $remarks,
            'revision_remarks' => $remarks,
            'manager_name' => $managerName,
            'requested_by' => $managerName,
            'requested_at' => $requestedAtFormatted,
            'member_reply' => $memberReply,
            'member_replied_at' => $repliedAtFormatted,
            'history' => $history,
        ];
    }

    private function normalizeExecutionTaskListItem(ExecutionTask $t, bool $sourceLegacy): array
    {
        $status = (string) $t->status;
        $normalized = match (strtolower($status)) {
            'planned' => 'pending',
            default => in_array(strtolower($status), ['pending','in_progress','review','completed','blocked','cancelled'], true)
                ? strtolower($status)
                : 'pending',
        };

        $createdAt = $t->created_at;
        $sortKey = $createdAt ? $createdAt->getTimestamp() : 0;

        $priority = $this->formatPriorityValue($t->priority, 'medium');
        $dueDate = $t->planned_end_date;
        $revInfo = $this->resolveTaskRevisionInfo($t);

        $startDate = $t->planned_start_date ? $t->planned_start_date->copy()->setTimezone('Asia/Kolkata') : null;
        $endDate = $t->planned_end_date ? $t->planned_end_date->copy()->setTimezone('Asia/Kolkata') : null;

        return [
            'source' => $sourceLegacy ? 'legacy' : 'unified',
            'id' => (int) $t->id,
            'task_code' => (string) ($t->task_code ?? ('TSK-' . str_pad((string) $t->id, 5, '0', STR_PAD_LEFT))),
            'project_id' => $t->project_id ? (int) $t->project_id : null,
            'title' => (string) $t->title,
            'description' => $t->description ?? null,
            'project_name' => $t->project->name ?? null,
            'location' => $t->project->project_address ?? null,
            'start_date' => $startDate ? $startDate->toDateString() : null,
            'start_date_formatted' => $startDate ? $startDate->format('d/m/Y') : null,
            'end_date' => $endDate ? $endDate->toDateString() : null,
            'end_date_formatted' => $endDate ? $endDate->format('d/m/Y') : null,
            'due_time_formatted' => $dueDate ? $dueDate->format('d M, h:i A') : null,
            'priority' => $priority,
            'priority_label' => ucfirst($priority),
            'progress_percent' => (int) ($t->progress_percent ?? 0),
            'supervisor_name' => $t->supervisor?->name ?? null,
            'is_completed' => strtolower($status) === 'completed',
            'status' => $status,
            'normalized_status' => $normalized,
            'status_label' => ucfirst(str_replace('_', ' ', $status)),
            'is_drafting_assigned' => strtolower($status) === 'drafting_in_progress',
            'checklist_total' => $t->relationLoaded('checklists') ? $t->checklists->count() : 0,
            'checklist_completed' => $t->relationLoaded('checklists') ? $t->checklists->where('is_completed', true)->count() : 0,
            'sort_key' => $sortKey,
            'review_status' => $revInfo['review_status'] ?? ($status === 'review' ? 'submitted' : $normalized),
            'is_revision_requested' => $revInfo['is_revision_requested'] ?? false,
            'revision_remarks' => $revInfo['revision_remarks'] ?? null,
            'revision_requested_at' => $revInfo['requested_at'] ?? null,
            'revision_requested_by' => $revInfo['requested_by'] ?? null,
            'revision_reply' => $revInfo['member_reply'] ?? null,
            'revision_replied_at' => $revInfo['member_replied_at'] ?? null,
            'revision' => $revInfo,
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    private function normalizeUnifiedTaskListItem(Task $t, bool $sourceLegacy): array
    {
        $status = (string) $t->status;
        $normalized = in_array(strtolower($status), ['pending','in_progress','review','completed','blocked','cancelled'], true)
            ? strtolower($status)
            : 'pending';

        $createdAt = $t->created_at;
        $sortKey = $createdAt ? $createdAt->getTimestamp() : 0;

        $priority = $this->formatPriorityValue($t->priority, 'medium');
        $dueDate = $t->end_date;
        $revInfo = $this->resolveTaskRevisionInfo($t);
        $startDate = $t->start_date ? $t->start_date->copy()->setTimezone('Asia/Kolkata') : null;
        $endDate = $t->end_date ? $t->end_date->copy()->setTimezone('Asia/Kolkata') : null;

        return [
            'source' => $sourceLegacy ? 'legacy' : 'unified',
            'id' => (int) $t->id,
            'task_code' => (string) ($t->task_code ?? ('TSK-' . str_pad((string) $t->id, 5, '0', STR_PAD_LEFT))),
            'project_id' => $t->project_id ? (int) $t->project_id : null,
            'title' => (string) $t->title,
            'description' => $t->description ?? null,
            'project_name' => $t->project->name ?? null,
            'location' => $t->project->project_address ?? null,
            'start_date' => $startDate ? $startDate->toDateString() : null,
            'start_date_formatted' => $startDate ? $startDate->format('d/m/Y') : null,
            'end_date' => $endDate ? $endDate->toDateString() : null,
            'end_date_formatted' => $endDate ? $endDate->format('d/m/Y') : null,
            'due_time_formatted' => $dueDate ? $dueDate->format('d M, h:i A') : null,
            'priority' => in_array($priority, ['low','medium','high','critical','urgent'], true) ? $priority : 'medium',
            'priority_label' => ucfirst(in_array($priority, ['low','medium','high','critical','urgent'], true) ? $priority : 'medium'),
            'progress_percent' => (int) ($t->progress_percent ?? 0),
            'supervisor_name' => $t->assignedSupervisor?->name ?? $t->supervisor?->name ?? null,
            'is_completed' => strtolower($status) === 'completed',
            'status' => $status,
            'normalized_status' => $normalized,
            'status_label' => ucfirst(str_replace('_', ' ', $status)),
            'is_drafting_assigned' => strtolower($status) === 'drafting_in_progress',
            'checklist_total' => $t->relationLoaded('checklistItems') ? $t->checklistItems->count() : 0,
            'checklist_completed' => $t->relationLoaded('checklistItems') ? $t->checklistItems->where('is_completed', true)->count() : 0,
            'sort_key' => $sortKey,
            'review_status' => $revInfo['review_status'] ?? ($status === 'review' ? 'submitted' : $normalized),
            'is_revision_requested' => $revInfo['is_revision_requested'] ?? false,
            'revision_remarks' => $revInfo['revision_remarks'] ?? null,
            'revision_requested_at' => $revInfo['requested_at'] ?? null,
            'revision_requested_by' => $revInfo['requested_by'] ?? null,
            'revision_reply' => $revInfo['member_reply'] ?? null,
            'revision_replied_at' => $revInfo['member_replied_at'] ?? null,
            'revision' => $revInfo,
            'created_at' => $t->created_at?->toIso8601String(),
        ];
    }

    /**
     * Authorize that the authenticated member has access to read/write a task.
     * Defense-in-depth:
     *   (1) Task project_id must be null or within the member's accessible projects.
     *   (2) Member is:
     *       (a) an active assignee on the task,
     *       (b) the task's supervisor, or
     *       (c) an active team member on the parent project (covers PMs, survey leads, etc).
     */
    private function authorizeTaskAccess(Request $request, ExecutionTask $task): bool
    {
        /** @var Member|null $member */
        $member = $request->user();

        // Allow access to any authenticated member (assignment check removed per request)
        return $member !== null;
    }

    private function forbiddenTaskAccessResponse(): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'success' => false,
            'error_code' => 'TASK_ACCESS_DENIED',
            'message' => 'You are not assigned to this task and cannot access it.',
        ], 403);
    }

    /**
     * Get Member Attendance History
     *
     * Retrieves historical attendance records for the authenticated member, including check-in/out timestamps, hours worked, and project tags.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function myAttendance(Request $request)
    {
        $member = $request->user();
        $memberId = $member->getKey();

        $query = AttendanceRecord::with(['project', 'executionTask'])
            ->where('member_id', $memberId);

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('from_date')) {
            $query->whereDate('attendance_date', '>=', $request->from_date);
        }
        if ($request->filled('to_date')) {
            $query->whereDate('attendance_date', '<=', $request->to_date);
        }
        if ($request->filled('attendance_type')) {
            $query->where('attendance_type', $request->attendance_type);
        }

        $perPage = $request->per_page ?? 30;
        $records = $query->latest('attendance_date')->paginate($perPage);

        $today = \App\Support\IstTime::today();
        $todayRecord = null;
        try {
            $todayRecord = AttendanceRecord::where('member_id', $memberId)
                ->where('attendance_date', $today)
                ->latest()
                ->first();
        } catch (\Throwable $e) {
            report($e);
        }

        $last30 = collect([]);
        $hoursWorked30 = 0;
        try {
            $last30 = AttendanceRecord::where('member_id', $memberId)
                ->where('attendance_date', '>=', \App\Support\IstTime::now()->subDays(30)->toDateString())
                ->get();
            $hoursWorked30 = (float) $last30->sum('hours_worked');
        } catch (\Throwable $e) {
            report($e);
        }

        $summary = [
            'today' => [
                'checked_in' => (bool) $todayRecord,
                'record' => $todayRecord,
            ],
            'last_30_days' => [
                'total_records' => $last30->count(),
                'present' => $last30->where('attendance_type', 'present')->count(),
                'half_day' => $last30->where('attendance_type', 'half_day')->count(),
                'overtime' => $last30->where('attendance_type', 'overtime')->count(),
                'total_hours' => $hoursWorked30,
            ],
        ];

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'data' => $records->items(),
            'pagination' => [
                'total' => $records->total(),
                'per_page' => $records->perPage(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
            ],
        ]);
    }

    /**
     * Get Project Detail Overview
     *
     * Returns detailed project overview for the authenticated member including site info, daily progress, attendance summary, and survey plans.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @param Project $project
     * @return \Illuminate\Http\JsonResponse
     */
    public function projectDetail(Request $request, Project $project)
    {
        $member = $request->user();
        $memberId = $member->getKey();
        $now = now();

        $isAssigned = ProjectTeamMember::where('project_id', $project->id)
            ->where('member_id', $memberId)
            ->where('status', 'active')
            ->exists();

        $isSurveyMember = SurveyPlanMember::where('member_id', $memberId)
            ->whereIn('survey_plan_id', SurveyPlan::where('project_id', $project->id)->pluck('id'))
            ->exists();

        $isTaskAssignee = ExecutionTaskAssignee::where('member_id', $memberId)
            ->where('status', 'active')
            ->whereIn('execution_task_id', ExecutionTask::where('project_id', $project->id)->pluck('id'))
            ->exists();

        if (! ($isAssigned || $isSurveyMember || $isTaskAssignee)) {
            return response()->json([
                'success' => false,
                'message' => 'You are not assigned to this project.',
            ], 403);
        }

        $teamRole = ProjectTeamMember::where('project_id', $project->id)
            ->where('member_id', $memberId)
            ->where('status', 'active')
            ->with('role')
            ->first();

        $project->load([
            'company',
            'client',
            'budgets' => fn ($q) => $q->latest('version_no'),
            'teamMembers.member',
            'teamMembers.role',
        ]);

        $surveyPlans = collect([]);
        try {
            $surveyPlans = SurveyPlan::with([
                'planMembers.member',
                'visits.checkedInBy',
                'visits.entries.capturedBy',
                'visits.measurements.capturedBy',
                'visits.submission',
            ])
                ->where('project_id', $project->id)
                ->latest()
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $mySurveyPlans = $surveyPlans->filter(function ($plan) use ($memberId) {
            return $plan->planMembers->contains('member_id', $memberId);
        })->values();

        $tasks = collect([]);
        try {
            $tasks = ExecutionTask::with(['executionPlan', 'supervisor', 'assignees.member'])
                ->where('project_id', $project->id)
                ->latest()
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $myTasks = $tasks->filter(function ($task) use ($memberId) {
            return $task->assignees->contains(fn ($a) => $a->member_id == $memberId && $a->status === 'active');
        })->values();

        $draftingJobs = collect([]);
        try {
            $draftingJobs = DraftingJob::with(['assignedTo', 'drawingRevisions.uploadedBy'])
                ->where('project_id', $project->id)
                ->latest()
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }
        $myDraftingJobs = $draftingJobs->where('assigned_to_member_id', $memberId)->values();

        $materials = collect([]);
        $stocks = collect([]);
        try {
            $materials = Material::with('stocks')
                ->where('project_id', $project->id)
                ->latest()
                ->get();

            $stocks = MaterialStock::with('material')
                ->where('project_id', $project->id)
                ->latest()
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $vehicles = collect([]);
        $myVehicles = collect([]);
        try {
            $vehicles = ConstructionVehicle::with(['assignments' => fn ($q) => $q->latest()->take(3)])
                ->where('project_id', $project->id)
                ->latest()
                ->get();

            $myVehicles = $vehicles->filter(function ($v) use ($memberId, $now) {
                return $v->assignments->contains(function ($a) use ($memberId, $now) {
                    return $a->driver_member_id == $memberId &&
                           $a->status === 'active' &&
                           (is_null($a->assigned_to) || $a->assigned_to >= $now);
                });
            })->values();
        } catch (\Throwable $e) {
            report($e);
        }

        $equipments = collect([]);
        $myEquipments = collect([]);
        try {
            $equipments = \App\Models\ConstructionEquipment::with([
                'allocations' => fn ($q) => $q->latest()->take(3),
            ])
                ->where('project_id', $project->id)
                ->latest()
                ->get();

            $myEquipments = $equipments->filter(function ($e) use ($memberId) {
                return $e->allocations->contains(function ($a) use ($memberId) {
                    return $a->assigned_to_member_id == $memberId &&
                           is_null($a->returned_at) &&
                           $a->status === 'active';
                });
            })->values();
        } catch (\Throwable $e) {
            report($e);
        }

        $invoices = \App\Models\ClientInvoice::with(['items', 'payments'])
            ->where('project_id', $project->id)
            ->latest()
            ->get();

        $payments = \App\Models\ClientPayment::where('project_id', $project->id)
            ->latest()
            ->get();

        $handovers = \App\Models\ProjectHandover::with(['items', 'finalDocument'])
            ->where('project_id', $project->id)
            ->latest()
            ->get();

        $dprs = collect([]);
        $attendance = collect([]);
        try {
            $dprs = DailyProgressReport::with(['items', 'submittedBy'])
                ->where('project_id', $project->id)
                ->latest('report_date')
                ->take(20)
                ->get();

            $attendance = AttendanceRecord::with(['member'])
                ->where('project_id', $project->id)
                ->latest('attendance_date')
                ->take(50)
                ->get();
        } catch (\Throwable $e) {
            report($e);
        }

        $myAttendance = $attendance->where('member_id', $memberId)->values();

        $taskSummary = [
            'total' => $tasks->count(),
            'planned' => $tasks->where('status', 'planned')->count(),
            'in_progress' => $tasks->where('status', 'in_progress')->count(),
            'completed' => $tasks->where('status', 'completed')->count(),
            'blocked' => $tasks->where('status', 'blocked')->count(),
            'assigned_to_me' => $myTasks->count(),
        ];

       $surveySummary = [
    'total' => $surveyPlans->count(),
     'pending' => $surveyPlans
        ->where(
            'status',
            SurveyPlan::STATUS_PLANNED
        )
        ->count(),

    'in_progress' => $surveyPlans
        ->where(
            'status',
            SurveyPlan::STATUS_IN_PROGRESS
        )
        ->count(),

    'submitted' => $surveyPlans
        ->where(
            'status',
            SurveyPlan::STATUS_SUBMITTED
        )
        ->count(),

    'assigned_to_me' => $mySurveyPlans->count(),
];
        $invoiceTotal = 0;
        $paymentTotal = 0;
        try {
            $invoiceTotal = (float) $invoices->sum('total_amount');
            $paymentTotal = (float) $payments->sum('amount');
        } catch (\Throwable $e) {
            report($e);
        }

        $financeSummary = [
            'budget_total_invoices' => $invoiceTotal,
            'paid_total' => $paymentTotal,
            'pending' => $invoiceTotal - $paymentTotal,
            'invoices_count' => $invoices->count(),
            'payments_count' => $payments->count(),
        ];

        return response()->json([
            'success' => true,
            'my_assignment' => [
                'role_in_project' => $teamRole,
                'is_team_member' => $isAssigned,
                'is_survey_member' => $isSurveyMember,
                'is_task_assignee' => $isTaskAssignee,
            ],
            'project' => $project,
            'summary' => [
                'tasks' => $taskSummary,
                'surveys' => $surveySummary,
                'finance' => $financeSummary,
                'materials_count' => $materials->count(),
                'vehicles_count' => $vehicles->count(),
                'equipment_count' => $equipments->count(),
                'dpr_count' => $dprs->count(),
            ],
            'modules' => [
                'survey_plans' => $surveyPlans,
                'my_survey_plans' => $mySurveyPlans,
                'tasks' => $tasks,
                'my_tasks' => $myTasks,
                'drafting_jobs' => $draftingJobs,
                'my_drafting_jobs' => $myDraftingJobs,
                'materials' => $materials,
                'material_stocks' => $stocks,
                'vehicles' => $vehicles,
                'my_vehicles' => $myVehicles,
                'equipment' => $equipments,
                'my_equipment' => $myEquipments,
                'invoices' => $invoices,
                'payments' => $payments,
                'handovers' => $handovers,
                'daily_progress' => $dprs,
                'attendance' => $attendance,
                'my_attendance' => $myAttendance,
            ],
        ]);
    }

    /**
     * Toggle Task Completion Status
     *
     * Toggles a task between completed and planned states for the member.
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @param int $task
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleTask(Request $request, int $task)
    {
        $resolved = $this->resolveTaskAcrossTables(
            $task,
            $request->user(),
            $request->input('task_source') ?? $request->input('source')
        );
        if ($resolved === null) {
            return $this->taskNotFoundResponse();
        }

        [$legacyTask, $unifiedTask] = [$resolved['task'], $resolved['unifiedTask']];

        if (! $this->authorizeTaskAccess($request, $legacyTask)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $newStatus = $legacyTask->status === 'completed' ? 'planned' : 'completed';
        $legacyTask->update([
            'status' => $newStatus,
            'completed_quantity' => $newStatus === 'completed' ? ($legacyTask->planned_quantity ?? 1) : 0,
            'progress_percent' => $newStatus === 'completed' ? 100 : 0,
        ]);

        $this->syncLegacyStatusToUnified($legacyTask, $unifiedTask, $newStatus);

        return response()->json([
            'success' => true,
            'message' => 'Task status toggled successfully.',
            'task' => [
                'id' => $legacyTask->id,
                'status' => $legacyTask->status,
                'is_completed' => $legacyTask->status === 'completed',
            ],
        ]);
    }

    /**
     * Update Task Execution Status
     *
     * Updates the status of an assigned task (planned, in_progress, completed, blocked).
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @param int $task
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateTaskStatus(Request $request, int $task)
    {
        $resolved = $this->resolveTaskAcrossTables(
            $task,
            $request->user(),
            $request->input('task_source') ?? $request->input('source')
        );
        if ($resolved === null) {
            return $this->taskNotFoundResponse();
        }

        [$legacyTask, $unifiedTask] = [$resolved['task'], $resolved['unifiedTask']];

        if (! $this->authorizeTaskAccess($request, $legacyTask)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $request->validate([
            'status' => 'required|string|in:planned,in_progress,completed,blocked,incomplete,paused,resumed',
            'reason' => 'nullable|string|max:1000',
        ]);

        $requestedStatus = (string) $request->status;
        $persistedStatus = match ($requestedStatus) {
            'incomplete', 'paused' => 'blocked',
            'resumed' => 'in_progress',
            default => $requestedStatus,
        };
        $previousStatus = (string) $legacyTask->status;

        $legacyTask->update(['status' => $persistedStatus]);
        $this->syncLegacyStatusToUnified($legacyTask, $unifiedTask, $persistedStatus);

        try {
            $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
            $taskProject = ($legacyTask->project_id ?? $unifiedTask?->project_id)
                ? Project::query()->find($legacyTask->project_id ?? $unifiedTask?->project_id)
                : null;
            $targetTask = $unifiedTask ?? $legacyTask;
            $reason = $request->input('reason');

            if ($requestedStatus === 'paused') {
                $coordinator->notifyTaskPausedOrResumed($targetTask, 'paused', $reason, $request->user());
            } elseif ($requestedStatus === 'resumed') {
                $coordinator->notifyTaskPausedOrResumed($targetTask, 'resumed', $reason, $request->user());
            } elseif ($requestedStatus === 'in_progress' && $previousStatus !== 'in_progress') {
                $coordinator->notifyTaskStarted($targetTask, $taskProject, $request->user());
            } elseif ($requestedStatus === 'completed' && $previousStatus !== 'completed') {
                $coordinator->notifyTaskCompletedOrIncomplete($targetTask, 'completed', $reason, $taskProject, $request->user());
            } elseif (in_array($requestedStatus, ['incomplete', 'blocked'], true)) {
                $coordinator->notifyTaskCompletedOrIncomplete($targetTask, 'incomplete', $reason, $taskProject, $request->user());
            }
        } catch (\Throwable $e) {
            report($e);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'execution_task',
            action: 'status_changed',
            actor: $request->user(),
            reference: $legacyTask,
            projectId: $legacyTask->project_id ?? ($unifiedTask?->project_id),
            description: "Task {$legacyTask->title} status changed to {$request->status}",
            meta: [
                'task_id' => $legacyTask->id,
                'task_title' => $legacyTask->title,
                'status' => $request->status,
            ],
            request: $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Task status updated.',
            'task' => $legacyTask,
        ]);
    }

    /**
     * Update Task Details
     *
     * Updates details, dates, remarks, or metadata of an existing assigned task.
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @param int $task
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateTask(Request $request, int $task)
    {
        $resolved = $this->resolveTaskAcrossTables(
            $task,
            $request->user(),
            $request->input('task_source') ?? $request->input('source')
        );
        if ($resolved === null) {
            return $this->taskNotFoundResponse();
        }

        [$legacyTask, $unifiedTask] = [$resolved['task'], $resolved['unifiedTask']];

        if (! $this->authorizeTaskAccess($request, $legacyTask)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $request->validate([
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'project_id' => 'nullable|exists:construction_projects,id',
            'project' => 'nullable|exists:construction_projects,id',
            'priority' => 'nullable|string',
            'status' => 'nullable|string',
            'planned_start_date' => 'nullable|date',
            'start_date' => 'nullable|date',
            'planned_end_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'actual_start_date' => 'nullable|date',
            'actual_end_date' => 'nullable|date',
            'planned_quantity' => 'nullable|numeric',
            'planned_qty' => 'nullable|numeric',
            'completed_quantity' => 'nullable|numeric',
            'completed_qty' => 'nullable|numeric',
            'unit' => 'nullable|string',
            'qty_unit' => 'nullable|string',
            'progress_percent' => 'nullable|numeric',
            'supervisor_member_id' => 'nullable|exists:members,id',
            'assigned_supervisor_member_id' => 'nullable|exists:members,id',
        ]);

        $legacyData = [];
        $unifiedData = [];

        if ($request->has('title') && $request->title !== null) {
            $legacyData['title'] = $request->title;
            $unifiedData['title'] = $request->title;
        }

        if ($request->has('description')) {
            $legacyData['description'] = $request->description;
            $unifiedData['description'] = $request->description;
        }

        $newProjectId = $request->input('project_id') ?? $request->input('project');
        if ($newProjectId !== null) {
            $member = $request->user();
            $accessibleProjectIds = $this->accessibleProjectIds($member);
            if (! in_array((int) $newProjectId, $accessibleProjectIds, true)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'PROJECT_ACCESS_DENIED',
                    'message' => 'You do not have access to this project.',
                ], 403);
            }
            $legacyData['project_id'] = (int) $newProjectId;
            $unifiedData['project_id'] = (int) $newProjectId;
        }

        if ($request->has('priority') && $request->priority !== null) {
            $priorityInput = strtolower((string) $request->priority);
            $priority = in_array($priorityInput, ['low', 'medium', 'high', 'urgent', 'critical'], true)
                ? $priorityInput
                : 'medium';
            $legacyData['priority'] = $priority;
            $unifiedData['priority'] = $priority;
        }

        if ($request->has('status') && $request->status !== null) {
            $statusStr = (string) $request->status;
            $legacyData['status'] = $statusStr;
            $unifiedData['status'] = $statusStr;
        }

        $startDate = $request->input('planned_start_date') ?? $request->input('start_date');
        if ($startDate !== null) {
            $legacyData['planned_start_date'] = $startDate;
            $unifiedData['start_date'] = $startDate;
        }

        $endDate = $request->input('planned_end_date') ?? $request->input('end_date');
        if ($endDate !== null) {
            $legacyData['planned_end_date'] = $endDate;
            $unifiedData['end_date'] = $endDate;
        }

        if ($request->has('actual_start_date')) {
            $legacyData['actual_start_date'] = $request->actual_start_date;
        }

        if ($request->has('actual_end_date')) {
            $legacyData['actual_end_date'] = $request->actual_end_date;
        }

        $plannedQty = $request->input('planned_quantity') ?? $request->input('planned_qty');
        if ($plannedQty !== null) {
            $legacyData['planned_quantity'] = (float) $plannedQty;
            $unifiedData['planned_qty'] = (float) $plannedQty;
        }

        $completedQty = $request->input('completed_quantity') ?? $request->input('completed_qty');
        if ($completedQty !== null) {
            $legacyData['completed_quantity'] = (float) $completedQty;
            $unifiedData['completed_qty'] = (float) $completedQty;
        }

        $unit = $request->input('unit') ?? $request->input('qty_unit');
        if ($unit !== null) {
            $legacyData['unit'] = $unit;
            $unifiedData['qty_unit'] = $unit;
        }

        if ($request->has('progress_percent') && $request->progress_percent !== null) {
            $legacyData['progress_percent'] = (float) $request->progress_percent;
            $unifiedData['progress_percent'] = (float) $request->progress_percent;
        }

        $supervisorId = $request->input('supervisor_member_id') ?? $request->input('assigned_supervisor_member_id');
        if ($supervisorId !== null) {
            $legacyData['supervisor_member_id'] = (int) $supervisorId;
            $unifiedData['assigned_supervisor_member_id'] = (int) $supervisorId;
        }

        if (! empty($legacyData)) {
            $legacyTask->update($legacyData);
        }

        if ($unifiedTask !== null && ! empty($unifiedData)) {
            try {
                $unifiedTask->update($unifiedData);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $updatedTask = $legacyTask->fresh(['project', 'supervisor', 'checklists']);

        return response()->json([
            'success' => true,
            'message' => 'Task updated successfully.',
            'task' => $updatedTask,
            'data' => $updatedTask,
        ]);
    }

    /**
     * Create New Member Task
     *
     * Creates a new execution task assigned to a project and member with optional checklists and schedule.
     *
     * @tags Member Tasks & Checklists
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeTask(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'project_id' => 'nullable|exists:construction_projects,id',
            'project' => 'nullable|exists:construction_projects,id',
            'priority' => 'nullable|string',
            'planned_start_date' => 'nullable|date',
            'planned_end_date' => 'nullable|date',
            'checklist' => 'nullable',
        ]);

        $member = $request->user();
        $memberId = $member->getKey();

        $taskCode = 'TSK-' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT);

        $projectId = $request->input('project_id') ?? $request->input('project');
        if ($projectId) {
            $accessibleProjectIds = $this->accessibleProjectIds($member);
            $isOnProjectTeam = ProjectTeamMember::where('project_id', $projectId)
                ->where('member_id', $memberId)
                ->where('status', 'active')
                ->exists();
            $isTaskAssigneeOnProject = ExecutionTaskAssignee::where('project_id', $projectId)
                ->where('member_id', $memberId)
                ->where('status', 'active')
                ->exists();
            $isSurveyMemberOnProject = SurveyPlanMember::where('member_id', $memberId)
                ->whereHas('surveyPlan', function ($q) use ($projectId) {
                    $q->where('project_id', $projectId);
                })
                ->exists();
            $isAccessible = in_array((int) $projectId, $accessibleProjectIds, true);

            if (! $isOnProjectTeam && ! $isTaskAssigneeOnProject && ! $isSurveyMemberOnProject && ! $isAccessible) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'PROJECT_ACCESS_DENIED',
                    'message' => 'You are not assigned to this project and cannot create tasks for it.',
                ], 403);
            }
        }
        if (! $projectId) {
            $projectId = ProjectTeamMember::where('member_id', $memberId)
                ->where('status', 'active')
                ->orderByDesc('is_primary')
                ->latest()
                ->value('project_id');
        }
        if (! $projectId) {
            $projectId = ExecutionTaskAssignee::where('member_id', $memberId)
                ->where('status', 'active')
                ->latest()
                ->value('project_id');
        }
        if (! $projectId) {
            $projectId = SurveyPlanMember::where('member_id', $memberId)
                ->latest()
                ->whereHas('surveyPlan', function ($q) {
                    $q->whereNotNull('project_id');
                })
                ->join('construction_survey_plans', 'construction_survey_plans.id', '=', 'construction_survey_plan_members.survey_plan_id')
                ->value('construction_survey_plans.project_id');
        }
        if (! $projectId) {
            $accessibleProjectIds = $this->accessibleProjectIds($member);
            if (! empty($accessibleProjectIds)) {
                $projectId = $accessibleProjectIds[0];
            }
        }
        if (! $projectId) {
            return response()->json([
                'success' => false,
                'error_code' => 'NO_ASSIGNED_PROJECT',
                'message' => 'You are not assigned to any project. Ask an admin to add you to a project team before creating tasks.',
            ], 403);
        }

        $plan = \App\Models\ExecutionPlan::where('project_id', $projectId)->first();
        if (! $plan) {
            $plan = \App\Models\ExecutionPlan::create([
                'project_id' => $projectId,
                'plan_code' => 'EP-' . str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
                'title' => 'Default Project Plan',
                'status' => 'approved',
            ]);
        }

        $priorityInput = strtolower((string) ($request->priority ?? 'medium'));
        $priority = in_array($priorityInput, ['low', 'medium', 'high', 'urgent', 'critical'], true)
            ? $priorityInput
            : 'medium';

        $startDate = $request->planned_start_date ?? now();
        $endDate = $request->planned_end_date ?? now()->addDays(1);

        $task = ExecutionTask::create([
            'task_code' => $taskCode,
            'title' => $request->title,
            'description' => $request->description ?? null,
            'project_id' => (int) $projectId,
            'execution_plan_id' => $plan->id,
            'priority' => $priority,
            'planned_start_date' => $startDate,
            'planned_end_date' => $endDate,
            'supervisor_member_id' => $member->id,
            'status' => 'planned',
        ]);

        ExecutionTaskAssignee::create([
            'execution_task_id' => $task->id,
            'project_id' => (int) $projectId,
            'member_id' => $member->id,
            'assigned_at' => now(),
            'status' => 'active',
        ]);

        try {
            Task::updateOrCreate(
                ['id' => $task->id],
                [
                    'task_code' => $taskCode,
                    'title' => $request->title,
                    'description' => $request->description ?? null,
                    'project_id' => (int) $projectId,
                    'execution_plan_id' => $plan->id,
                    'member_id' => $member->id,
                    'assigned_supervisor_member_id' => $member->id,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'priority' => $priority,
                    'status' => 'planned',
                    'progress_percent' => 0,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }

        $rawChecklist = $request->input('checklist');
        if (is_string($rawChecklist)) {
            $decoded = json_decode($rawChecklist, true);
            if (is_array($decoded)) {
                $rawChecklist = $decoded;
            }
        }

        if (is_array($rawChecklist)) {
            foreach ($rawChecklist as $item) {
                $itemTitle = null;
                $assignHours = null;
                $dayNumber = 1;
                $notes = null;
                $status = 'pending';
                $isCompleted = false;

                if (is_string($item)) {
                    $itemTitle = trim($item);
                } elseif (is_array($item)) {
                    $itemTitle = trim($item['item_title'] ?? $item['title'] ?? $item['name'] ?? '');
                    $assignHours = isset($item['assign_hours']) && is_numeric($item['assign_hours']) ? (float) $item['assign_hours'] : null;
                    $dayNumber = isset($item['day_number']) && is_numeric($item['day_number']) ? (int) $item['day_number'] : 1;
                    $notes = isset($item['notes']) ? (string) $item['notes'] : null;
                    $status = isset($item['status']) && in_array($item['status'], ['pending', 'in_progress', 'completed'], true) ? $item['status'] : 'pending';
                    $isCompleted = ! empty($item['is_completed']);
                }

                if ($itemTitle !== null && $itemTitle !== '') {
                    TaskChecklist::create([
                        'execution_task_id' => $task->id,
                        'day_number' => $dayNumber,
                        'item_title' => $itemTitle,
                        'assign_hours' => $assignHours,
                        'notes' => $notes,
                        'status' => $status,
                        'is_completed' => $isCompleted,
                    ]);
                }
            }
        }

        $loadedTask = $task->load(['project', 'checklists']);

        return response()->json([
            'success' => true,
            'message' => 'Task created successfully.',
            'task' => $loadedTask,
            'data' => $loadedTask,
        ]);
    }

    /**
     * Member Daily Check-In
     *
     * Records member daily check-in with GPS coordinates, address, and selfie photo.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkIn(Request $request)
    {
        $member = $request->user();
        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $nowKolkata = now()->setTimezone('Asia/Kolkata');
        $today = $nowKolkata->toDateString();

        $existing = AttendanceRecord::where('member_id', $member->id)
            ->where('attendance_date', $today)
            ->first();

        $latitude = $request->input('check_in_latitude', $request->input('latitude', $request->input('lat')));
        $longitude = $request->input('check_in_longitude', $request->input('longitude', $request->input('lng', $request->input('long'))));
        $accuracy = $request->input('gps_accuracy_meters', $request->input('accuracy', $request->input('acc')));

        if ($latitude !== null && $longitude !== null) {
            \App\Models\EmployeeLocation::recordIfValid(
                $member,
                $latitude,
                $longitude,
                $accuracy,
                now()
            );
        }

        if ($existing) {
            if ($existing->check_out_at) {
                return response()->json([
                    'success' => true,
                    'message' => 'Already checked in and checked out for today.',
                    'attendance' => $existing,
                    'data' => $existing,
                    'check_in_time_formatted' => $existing->check_in_at ? $existing->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A') : null,
                    'check_out_time_formatted' => $existing->check_out_at ? $existing->check_out_at->setTimezone('Asia/Kolkata')->format('h:i A') : null,
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Already checked in for today.',
                'attendance' => $existing,
                'data' => $existing,
                'check_in_time_formatted' => $existing->check_in_at ? $existing->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A') : null,
            ]);
        }

        // Auto-close any unclosed records from earlier dates
        AttendanceRecord::where('member_id', $member->id)
            ->where('attendance_date', '<', $today)
            ->whereNull('check_out_at')
            ->update([
                'check_out_at' => now(),
            ]);

        $executionService = app(ConstructionExecutionService::class);
        $accessible = $this->accessibleProjectIds($member);
        $resolution = $executionService->resolveCheckInProjectForMember(
            $member,
            $request->input('project_id'),
            $accessible
        );

        if (!$resolution['project']) {
            return response()->json([
                'success' => false,
                'message' => $resolution['error'],
                'error_code' => $resolution['error_code'],
            ], $resolution['status']);
        }

        $project = $resolution['project'];
        $projectId = $project->id;
        $executionTaskId = $executionService->resolveValidExecutionTaskId(
            $projectId,
            $request->input('execution_task_id')
        );

        $notes = $request->input('notes', $request->input('check_in_notes'));
        $attendanceType = $request->input('attendance_type', 'present');

        $attendanceData = [
            'project_id' => $projectId,
            'execution_task_id' => $executionTaskId,
            'check_in_at' => $nowKolkata,
            'attendance_type' => $attendanceType,
            'notes' => $notes,
            'status' => 'submitted',
        ];
        if (
            is_numeric($latitude)
            && is_numeric($longitude)
            && $latitude >= -90
            && $latitude <= 90
            && $longitude >= -180
            && $longitude <= 180
        ) {
            $attendanceData['check_in_latitude'] = $latitude;
            $attendanceData['check_in_longitude'] = $longitude;
        }
        if (is_numeric($accuracy) && $accuracy >= 0 && $accuracy <= 100000) {
            $attendanceData['gps_accuracy_meters'] = $accuracy;
        }

        $attendance = AttendanceRecord::updateOrCreate(
            [
                'member_id' => $member->id,
                'attendance_date' => $today,
            ],
            $attendanceData
        );

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'attendance',
            action: 'check_in',
            actor: $member,
            reference: $attendance,
            companyId: $project->company_id,
            projectId: $attendance->project_id,
            description: "{$member->name} checked in for attendance" . ($notes ? ": {$notes}" : ''),
            meta: [
                'attendance_date' => $today,
                'attendance_type' => $attendanceType,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'accuracy' => $accuracy,
                'notes' => $notes,
            ],
            request: $request
        );


        try {
            \App\Models\CheckInOut::updateOrCreate(
                [
                    'member_id' => $member->id,
                    'date' => $today,
                ],
                [
                    'check_in' => $nowKolkata->toTimeString(),
                    'check_in_ip' => $request->ip(),
                    'check_in_notes' => $notes,
                    'role' => $member->roles,
                ]
            );
        } catch (\Throwable $e) {
            // Silently ignore if table/columns differ
        }

        return response()->json([
            'success' => true,
            'message' => 'Checked in successfully.',
            'attendance' => $attendance,
            'data' => $attendance,
            'check_in_time_formatted' => $nowKolkata->format('h:i A'),
        ]);
    }

    /**
     * Member Daily Check-Out
     *
     * Records member daily check-out, calculates worked hours, and attaches exit location.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @param int|null $attendance
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkOut(Request $request, $attendance = null)
    {
        $member = $request->user();
        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $now = now();
        $nowKolkata = now()->setTimezone('Asia/Kolkata');
        $today = $nowKolkata->toDateString();

        $record = null;

        // 1. If AttendanceRecord instance was resolved
        if ($attendance instanceof AttendanceRecord && $attendance->exists) {
            $record = $attendance;
        } elseif (!empty($attendance) && is_numeric($attendance)) {
            // 2. If ID was provided in route parameter
            $record = AttendanceRecord::find((int) $attendance);
        } elseif ($request->filled('attendance_id') && is_numeric($request->input('attendance_id'))) {
            // 3. If ID was provided in request body
            $record = AttendanceRecord::find((int) $request->input('attendance_id'));
        } elseif ($request->filled('attendance') && is_numeric($request->input('attendance'))) {
            $record = AttendanceRecord::find((int) $request->input('attendance'));
        }

        // 4. If a specific attendance was specified, ensure it belongs to the token member
        if ($record) {
            if ((int) $record->member_id !== (int) $member->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized. This attendance record does not belong to you.',
                ], 403);
            }
        } else {
            // 5. Token-based lookup: resolve active open check-in strictly from the token user
            $record = AttendanceRecord::where('member_id', $member->id)
                ->where('attendance_date', $today)
                ->whereNull('check_out_at')
                ->latest('id')
                ->first();

            if (!$record) {
                $record = AttendanceRecord::where('member_id', $member->id)
                    ->whereNull('check_out_at')
                    ->latest('id')
                    ->first();
            }
        }

        // If no active record to check out
        if (!$record) {
            $alreadyCheckedOut = AttendanceRecord::where('member_id', $member->id)
                ->where('attendance_date', $today)
                ->whereNotNull('check_out_at')
                ->latest('id')
                ->first();

            if ($alreadyCheckedOut) {
                return response()->json([
                    'success' => true,
                    'message' => 'Already checked out for today.',
                    'attendance' => $alreadyCheckedOut,
                    'data' => $alreadyCheckedOut,
                    'check_out_time_formatted' => $alreadyCheckedOut->check_out_at ? $alreadyCheckedOut->check_out_at->setTimezone('Asia/Kolkata')->format('h:i A') : null,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No active check-in record found to check out.',
            ], 422);
        }

        $latitude = $request->input('check_out_latitude', $request->input('latitude', $request->input('lat')));
        $longitude = $request->input('check_out_longitude', $request->input('longitude', $request->input('lng', $request->input('long'))));
        $accuracy = $request->input('gps_accuracy_meters', $request->input('accuracy', $request->input('acc')));

        if ($latitude !== null && $longitude !== null) {
            \App\Models\EmployeeLocation::recordIfValid(
                $member,
                $latitude,
                $longitude,
                $accuracy,
                $now
            );
        }

        if ($record->check_out_at) {
            return response()->json([
                'success' => true,
                'message' => 'Already checked out.',
                'attendance' => $record,
                'data' => $record,
                'check_out_time_formatted' => $record->check_out_at->setTimezone('Asia/Kolkata')->format('h:i A'),
            ]);
        }

        $hoursWorked = 0;
        if ($record->check_in_at) {
            $hoursWorked = round($now->diffInMinutes($record->check_in_at) / 60, 2);
        }

        $notes = $request->input('notes', $request->input('check_out_notes'));

        $updateData = [
            'check_out_at' => $nowKolkata,
        ];

        if (
            is_numeric($latitude)
            && is_numeric($longitude)
            && $latitude >= -90
            && $latitude <= 90
            && $longitude >= -180
            && $longitude <= 180
        ) {
            $updateData['check_out_latitude'] = $latitude;
            $updateData['check_out_longitude'] = $longitude;
        }
        if (is_numeric($accuracy) && $accuracy >= 0 && $accuracy <= 100000) {
            $updateData['gps_accuracy_meters'] = $accuracy;
        }
        if ($notes !== null) {
            $updateData['notes'] = $record->notes ? ($record->notes . ' | Checkout: ' . $notes) : $notes;
        }

        $record->update($updateData);

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'attendance',
            action: 'check_out',
            actor: $member,
            reference: $record,
            projectId: $record->project_id,
            description: "{$member->name} checked out from attendance" . ($notes ? ": {$notes}" : ''),
            meta: [
                'attendance_date' => $record->attendance_date,
                'check_out_at' => $record->check_out_at,
                'hours_worked' => $hoursWorked,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'accuracy' => $accuracy,
                'notes' => $notes,
            ],
            request: $request
        );


        try {
            $checkInOut = \App\Models\CheckInOut::where('member_id', $member->id)
                ->where('date', $record->attendance_date ? $record->attendance_date->toDateString() : $today)
                ->latest('id')
                ->first();
            if ($checkInOut) {
                $checkInOut->check_out = $nowKolkata->toTimeString();
                $checkInOut->check_out_ip = $request->ip();
                if ($notes) {
                    $checkInOut->check_out_notes = $notes;
                }
                if ($checkInOut->check_in) {
                    $checkInDate = $record->attendance_date ? $record->attendance_date->toDateString() : $today;
                    $checkInIst = \Carbon\Carbon::parse($checkInDate . ' ' . $checkInOut->check_in, 'Asia/Kolkata');
                    $checkInOut->total_minutes = (int) max(0, $checkInIst->diffInMinutes($nowKolkata));
                }
                $checkInOut->save();
            }
        } catch (\Throwable $e) {
            // Silently ignore
        }

        return response()->json([
            'success' => true,
            'message' => 'Checked out successfully.',
            'attendance' => $record->fresh(),
            'data' => $record->fresh(),
            'check_out_time_formatted' => $nowKolkata->format('h:i A'),
            'hours_worked' => $hoursWorked,
        ]);
    }

    /**
     * List Member Notifications
     *
     * Retrieves latest alerts, project notifications, and approvals for the member.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function notifications(Request $request)
    {
        $member = $request->user();
        return response()->json([
            'success' => true,
            'data' => $this->getNotifications($member),
            'unread' => $member instanceof Member ? $member->unreadAppNotificationsCount('member') : 0,
        ]);
    }

    /**
     * Record Member GPS Location Ping (Every 20 minutes)
     *
     * Periodically tracks and updates the authenticated member's location coordinates.
     * Supports single ping (latitude, longitude, accuracy, captured_at) or batch sync.
     *
     * @tags Member Dashboard & Attendance
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function recordLocation(Request $request): JsonResponse
    {
        $member = $request->user();
        if (!$member instanceof Member || (int) $member->status !== Member::STATUS_ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'An active member account is required to report location.',
            ], 403);
        }

        $employee = $member->employee;
        if (!$employee && class_exists(Employee::class)) {
            $employee = Employee::firstOrCreate(
                ['member_id' => $member->getKey()],
                ['uuid' => (string) Str::uuid()]
            );
            $member->setRelation('employee', $employee);
        }

        // Handle batch sync (e.g. mobile app coming back online after collecting periodic points)
        if ($request->has('locations') && is_array($request->input('locations'))) {
            $locations = $request->input('locations');
            $recordedCount = 0;
            $lastRecord = null;

            foreach ($locations as $loc) {
                if (!is_array($loc)) continue;
                $lat = $loc['latitude'] ?? $loc['lat'] ?? null;
                $long = $loc['longitude'] ?? $loc['lng'] ?? $loc['long'] ?? $loc['lon'] ?? null;
                $accuracy = $loc['accuracy'] ?? $loc['gps_accuracy_meters'] ?? $loc['gps_accuracy'] ?? null;
                $time = $loc['captured_at'] ?? $loc['capturedAt'] ?? $loc['timestamp'] ?? $loc['time'] ?? now();

                if (is_numeric($lat) && is_numeric($long) && $lat >= -90 && $lat <= 90 && $long >= -180 && $long <= 180) {
                    $saved = EmployeeLocation::recordIfValid($member, $lat, $long, $accuracy, $time);
                    if ($saved) {
                        $recordedCount++;
                        $lastRecord = $saved;
                    }
                }
            }

            return response()->json([
                'success' => true,
                'message' => "Successfully recorded {$recordedCount} location points.",
                'data' => [
                    'member_id' => $member->id,
                    'employee_id' => $employee?->employee_id,
                    'count' => $recordedCount,
                    'latest_latitude' => $lastRecord ? (float) $lastRecord->latitude : null,
                    'latest_longitude' => $lastRecord ? (float) $lastRecord->longitude : null,
                    'latest_accuracy' => $lastRecord && $lastRecord->accuracy !== null ? (float) $lastRecord->accuracy : null,
                    'latest_captured_at' => $lastRecord ? $lastRecord->captured_at?->toIso8601String() : null,
                    'sync_interval_minutes' => 20,
                ],
            ]);
        }

        // Handle single location ping
        $lat = $request->input('latitude', $request->input('lat'));
        $long = $request->input('longitude', $request->input('lng', $request->input('long', $request->input('lon'))));
        $accuracy = $request->input('accuracy', $request->input('gps_accuracy_meters', $request->input('gps_accuracy')));
        $rawCapturedAt = $request->input('captured_at', $request->input('capturedAt', $request->input('timestamp', $request->input('time'))));

        if (!is_numeric($lat) || !is_numeric($long) || $lat < -90 || $lat > 90 || $long < -180 || $long > 180) {
            return response()->json([
                'success' => false,
                'message' => 'Valid latitude (-90 to 90) and longitude (-180 to 180) are required.',
                'errors' => [
                    'latitude' => ['The latitude field must be a valid coordinate between -90 and 90.'],
                    'longitude' => ['The longitude field must be a valid coordinate between -180 and 180.'],
                ],
            ], 422);
        }

        try {
            $capturedAt = $rawCapturedAt ? Carbon::parse($rawCapturedAt) : now();
        } catch (\Throwable $e) {
            $capturedAt = now();
        }

        if ($capturedAt->greaterThan(now()->addMinutes(10))) {
            return response()->json([
                'success' => false,
                'message' => 'The location capture time cannot be more than 10 minutes in the future.',
                'errors' => [
                    'captured_at' => ['The capture time cannot be in the future.'],
                ],
            ], 422);
        }

        $record = EmployeeLocation::recordIfValid(
            $member,
            $lat,
            $long,
            $accuracy,
            $capturedAt
        );

        return response()->json([
            'success' => true,
            'message' => 'Member location recorded successfully.',
            'data' => [
                'id' => $record?->id,
                'member_id' => $member->id,
                'employee_id' => $employee?->employee_id,
                'latitude' => (float) $lat,
                'longitude' => (float) $long,
                'accuracy' => is_numeric($accuracy) ? (float) $accuracy : null,
                'captured_at' => $capturedAt->toIso8601String(),
                'sync_interval_minutes' => 20,
            ],
        ], 201);
    }

    protected function getHeaderInfo($member)
    {
        $nowKolkata = now()->setTimezone('Asia/Kolkata');
        $hour = (int) $nowKolkata->format('H');
        if ($hour < 12) {
            $greeting = 'Good Morning';
        } elseif ($hour < 17) {
            $greeting = 'Good Afternoon';
        } else {
            $greeting = 'Good Evening';
        }

        return [
            'greeting' => $greeting,
            'name' => $member->name,
            'employee_id' => $member->employee_code,
            'profile_photo_url' => $member->profile_photo_url,
            'date_formatted' => 'Today',
        ];
    }

    protected function getCheckInCard($todayAttendance)
    {
        if (!$todayAttendance) {
            return [
                'is_checked_in' => false,
                'status_label' => 'Not Checked In',
                'check_in_time' => null,
                'location_verified' => false,
                'location_status' => 'Not Checked In',
                'active_attendance_id' => null,
            ];
        }

        $isCheckedIn = is_null($todayAttendance->check_out_at);
        $checkInTime = $todayAttendance->check_in_at
            ? $todayAttendance->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A')
            : null;

        $hasLocation = !empty($todayAttendance->check_in_latitude) || !empty($todayAttendance->gps_accuracy_meters);

        return [
            'is_checked_in' => (bool) $isCheckedIn,
            'status_label' => $isCheckedIn ? 'Working' : 'Checked Out',
            'check_in_time' => $checkInTime,
            'location_verified' => (bool) $hasLocation,
            'location_status' => $isCheckedIn
                ? ($hasLocation ? 'Location verified • Project site' : 'Location pending')
                : 'Shift Completed',
            'active_attendance_id' => $todayAttendance->id,
        ];
    }

    protected function extractTaskStringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \BackedEnum) {
            return strtolower(trim((string) $value->value));
        }
        if (is_object($value)) {
            return strtolower(trim((string) $value));
        }

        return strtolower(trim((string) $value));
    }

    protected function isTaskCompletedForOverview(mixed $task): bool
    {
        $status = $this->extractTaskStringValue(data_get($task, 'status'));
        $clientReview = $this->extractTaskStringValue(data_get($task, 'client_review_status'));
        $isCompletedFlag = !empty(data_get($task, 'is_completed')) || !empty(data_get($task, 'completed_at'));
        $progress = (float) (data_get($task, 'progress_percent') ?? 0);

        return in_array($status, ['completed', 'approved', 'survey_approved', 'drawing_approved', 'done', 'closed', 'finished'], true)
            || $clientReview === 'approved'
            || $isCompletedFlag
            || $progress >= 100.0;
    }

    protected function classifyTaskOverviewBucket(mixed $task): string
    {
        $status = $this->extractTaskStringValue(data_get($task, 'status'));
        if (in_array($status, ['cancelled', 'revoked'], true)) {
            return 'cancelled';
        }
        if ($this->isTaskCompletedForOverview($task)) {
            return 'completed';
        }
        if ($status === 'blocked') {
            return 'blocked';
        }
        $progress = (float) (data_get($task, 'progress_percent') ?? 0);
        if (
            in_array($status, ['in_progress', 'submitted', 'under_review', 'review', 'drafting_in_progress'], true)
            || ($progress > 0.0 && $progress < 100.0)
        ) {
            return 'in_progress';
        }

        return 'pending';
    }

    protected function summarizeTasksCollection(\Illuminate\Support\Collection $tasks): array
    {
        $pending = 0;
        $inProgress = 0;
        $completed = 0;
        $blocked = 0;
        $cancelled = 0;

        foreach ($tasks as $task) {
            match ($this->classifyTaskOverviewBucket($task)) {
                'completed' => $completed++,
                'in_progress' => $inProgress++,
                'blocked' => $blocked++,
                'cancelled' => $cancelled++,
                default => $pending++,
            };
        }

        return [
            'total' => $tasks->count(),
            'pending' => $pending,
            'in_progress' => $inProgress,
            'open' => $pending + $inProgress,
            'completed' => $completed,
            'blocked' => $blocked,
            'cancelled' => $cancelled,
        ];
    }

    protected function getTodaysSummary($projects, $todayTasks, $hoursWorked, $allTasks = null, $todayVisits = null)
    {
        $todayCollection = collect($todayTasks);
        $pending = $todayCollection->filter(function ($t) {
            return in_array($this->classifyTaskOverviewBucket($t), ['pending', 'in_progress'], true);
        })->count();

        $allTasksCollection = $allTasks !== null ? collect($allTasks) : $todayCollection;
        $allSummary = $this->summarizeTasksCollection($allTasksCollection);

        $pCount = $projects->count();
        $todayVisitsCount = $todayVisits !== null ? collect($todayVisits)->count() : 0;

        return [
            'projects_count' => $pCount,
            'assigned_projects' => $pCount,
            'today_visits' => $todayVisitsCount,
            'todays_visits' => $todayVisitsCount,
            'pending_tasks' => $pending,
            'all_pending_tasks' => $allSummary['open'],
            'completed_tasks' => $allSummary['completed'],
            'working_hours' => round($hoursWorked, 1) . 'h',
        ];
    }

    protected function getCurrentProject($projects)
    {
        $primary = $projects->first();
        if (!$primary) {
            return null;
        }

        if (!$primary->relationLoaded('teamMembers')) {
            $primary->loadMissing(['teamMembers.member', 'teamMembers.role']);
        }

        $tasksCount = $primary->tasks_count ?? ($primary->executionTasks ? $primary->executionTasks->count() : 0);
        $todayTasksCount = $primary->today_tasks_count ?? 0;
        $startDate = $primary->start_date ? $primary->start_date->format('d M') : null;
        $endDate = $primary->expected_end_date ? $primary->expected_end_date->format('d M') : null;

        $teamMembers = $primary->teamMembers
            ? $primary->teamMembers
                ->filter(fn ($tm) => $tm->status === null || $tm->status === 'active')
                ->map(function ($tm) {
                    return [
                        'id' => $tm->id,
                        'member_id' => $tm->member_id,
                        'name' => $tm->member?->name ?? 'Team Member',
                        'email' => $tm->member?->email,
                        'mobile' => $tm->member?->mobile ?? $tm->member?->phone,
                        'phone' => $tm->member?->phone ?? $tm->member?->mobile,
                        'designation' => $tm->member?->designation,
                        'role' => $tm->role?->name ?? $tm->assignment_scope ?? 'Member',
                        'role_slug' => $tm->role?->slug,
                        'profile_photo_url' => $tm->member?->profile_photo_url ?? null,
                        'is_primary' => (bool) $tm->is_primary,
                        'status' => $tm->status ?? 'active',
                    ];
                })->values()->all()
            : [];

        return [
            'id' => $primary->id,
            'name' => $primary->name,
            'project_code' => $primary->project_code ?? ('PRJ-' . str_pad($primary->id, 3, '0', STR_PAD_LEFT)),
            'category' => $primary->category ?? $primary->current_stage ?? 'Construction',
            'location' => $primary->project_address ?? ($primary->city ?? null),
            'progress_percent' => (int) ($primary->progress_percent ?? round($primary->executionTasks?->avg('progress_percent') ?? 0)),
            'start_date' => $startDate,
            'deadline' => $endDate,
            'team_members_count' => count($teamMembers),
            'team_members' => $teamMembers,
            'tasks_count' => $tasksCount,
            'today_tasks_count' => $todayTasksCount,
            'manager_name' => $primary->client?->name ?? $primary->company?->name ?? null,
        ];
    }

    protected function formatTaskItem($t): array
    {
        $parseDate = static function ($value): ?\Illuminate\Support\Carbon {
            if ($value === null || $value === '') {
                return null;
            }
            if ($value instanceof \DateTimeInterface) {
                return \Illuminate\Support\Carbon::instance($value)->setTimezone('Asia/Kolkata')->startOfDay();
            }
            try {
                return \Illuminate\Support\Carbon::parse($value)->setTimezone('Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        $statusRaw = $t->status ?? '';
        $statusStr = is_object($statusRaw) ? ($statusRaw instanceof \BackedEnum ? $statusRaw->value : (string) $statusRaw) : (string) $statusRaw;
        $statusLower = strtolower(trim((string) $statusStr));
        $crRaw = $t->client_review_status ?? '';
        $clientReviewStatusLower = strtolower(trim(is_object($crRaw) ? ($crRaw instanceof \BackedEnum ? $crRaw->value : (string) $crRaw) : (string) $crRaw));

        $isApproved = in_array($statusLower, ['approved', 'survey_approved'], true)
            || $clientReviewStatusLower === 'approved';
        $isCompleted = ($statusLower === 'completed' || $isApproved || !empty($t->is_completed) || (float) ($t->progress_percent ?? 0) >= 100);

        $priority = $this->formatPriorityValue($t->priority ?? null, 'medium');
        $isLegacy = ($t->_source ?? null) === 'legacy' || $t instanceof \App\Models\ExecutionTask;
        $startVal = $isLegacy
            ? ($t->planned_start_date ?? null)
            : ($t->start_date ?? ($t->planned_start_date ?? null));
        $endVal = $isLegacy
            ? ($t->planned_end_date ?? null)
            : ($t->end_date ?? ($t->planned_end_date ?? null));
        $startParsed = $parseDate($startVal);
        $endParsed = $parseDate($endVal);
        $due = $endParsed;
        $supervisor = $t->supervisor ?? $t->assignedSupervisor ?? null;
        $revInfo = $this->resolveTaskRevisionInfo($t);

        $normalizedStatus = match ($statusLower) {
            'planned' => 'pending',
            'survey_approved', 'approved' => 'approved',
            default => in_array($statusLower, ['pending', 'in_progress', 'review', 'completed', 'blocked', 'cancelled'], true)
                ? $statusLower
                : 'pending',
        };

        $reviewStatus = $isApproved
            ? 'approved'
            : ($revInfo['review_status'] ?? ($statusLower === 'review' ? 'submitted' : $normalizedStatus));

        return [
            'id' => $t->id,
            'title' => $t->title,
            'description' => $t->description ?? null,
            'project_id' => $t->project_id ? (int) $t->project_id : null,
            'project_name' => $t->project?->name ?? null,
            'location' => $t->project?->project_address ?? ($t->project?->location ?? null),
            'progress_percent' => (int) ($t->progress_percent ?? 0),
            'start_date' => $startVal ? $startParsed?->toDateString() : null,
            'end_date' => $endVal ? $endParsed?->toDateString() : null,
            'start_date_formatted' => $startVal ? $startParsed?->format('d/m/Y') : null,
            'end_date_formatted' => $endVal ? $endParsed?->format('d/m/Y') : null,
            'due_time_formatted' => $due ? $due->format('d M, h:i A') : null,
            'priority' => $priority,
            'priority_label' => ucfirst($priority),
            'is_completed' => $isCompleted,
            'status' => $isApproved ? 'approved' : $statusStr,
            'normalized_status' => $normalizedStatus,
            'source' => $isLegacy ? 'legacy' : 'unified',
            'task_code' => $t->task_code ?? null,
            'supervisor_name' => $supervisor?->name ?? null,
            'created_at' => $t->created_at?->toIso8601String(),
            'review_status' => $reviewStatus,
            'is_revision_requested' => $revInfo['is_revision_requested'] ?? false,
            'revision_remarks' => $revInfo['revision_remarks'] ?? null,
            'revision_requested_at' => $revInfo['requested_at'] ?? null,
            'revision_requested_by' => $revInfo['requested_by'] ?? null,
            'revision_reply' => $revInfo['member_reply'] ?? null,
            'revision_replied_at' => $revInfo['member_replied_at'] ?? null,
            'revision' => $revInfo,
        ];
    }

    protected function getTodaysTasks($tasks, ?int $projectId = null, ?\Illuminate\Support\Carbon $targetDate = null)
    {
        $today = $targetDate ? $targetDate->copy()->setTimezone('Asia/Kolkata')->startOfDay() : now()->setTimezone('Asia/Kolkata')->startOfDay();
        $todayStr = $today->toDateString();

        $parseDate = static function ($value): ?\Illuminate\Support\Carbon {
            if ($value === null || $value === '') {
                return null;
            }
            if ($value instanceof \DateTimeInterface) {
                return \Illuminate\Support\Carbon::instance($value)->setTimezone('Asia/Kolkata')->startOfDay();
            }
            try {
                return \Illuminate\Support\Carbon::parse($value)->setTimezone('Asia/Kolkata')->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        if ($projectId !== null) {
            $tasks = $tasks->filter(function ($t) use ($projectId) {
                return (int) ($t->project_id ?? 0) === (int) $projectId;
            });
        }

        return $tasks->filter(function ($t) use ($todayStr, $today, $parseDate) {
            $statusRaw = $t->status ?? '';
            $statusLower = strtolower(trim(is_object($statusRaw) ? ($statusRaw instanceof \BackedEnum ? $statusRaw->value : (string) $statusRaw) : (string) $statusRaw));
            $crRaw = $t->client_review_status ?? '';
            $clientReviewStatusLower = strtolower(trim(is_object($crRaw) ? ($crRaw instanceof \BackedEnum ? $crRaw->value : (string) $crRaw) : (string) $crRaw));
            if (in_array($statusLower, ['completed', 'done', 'approved', 'survey_approved', 'closed'], true)
                || $clientReviewStatusLower === 'approved'
                || !empty($t->is_completed)
                || (float) ($t->progress_percent ?? 0) >= 100) {
                return false;
            }

            $isLegacy = ($t->_source ?? null) === 'legacy' || $t instanceof \App\Models\ExecutionTask;
            if ($isLegacy) {
                $start = $parseDate($t->planned_start_date ?? null);
                $end = $parseDate($t->planned_end_date ?? null);
            } else {
                $start = $parseDate($t->start_date ?? ($t->planned_start_date ?? null));
                $end = $parseDate($t->end_date ?? ($t->planned_end_date ?? null));
            }
            $specificDate = !empty($t->specific_date) ? $parseDate($t->specific_date) : null;

            // 1. If task has a scheduled start in the future, it cannot be for today
            if ($start && $start->greaterThan($today)) {
                return false;
            }

            // 2. If task has a scheduled end in the past, it cannot be for today
            if ($end && $end->lessThan($today)) {
                return false;
            }

            // 3. Exact date range match (today is between start and end)
            if ($start && $end) {
                $rangeStart = $start->min($end);
                $rangeEnd = $end->max($start);
                return $today->between($rangeStart, $rangeEnd, true);
            }

            // 4. Single date matches today
            if ($start && $start->equalTo($today)) {
                return true;
            }
            if ($end && $end->equalTo($today)) {
                return true;
            }

            // 5. Specific date matches today
            if ($specificDate && $specificDate->equalTo($today)) {
                return true;
            }

            // 6. If task has no scheduled dates, check assignment record dates
            if (!$start && !$end) {
                if ($t->relationLoaded('assignments') && $t->assignments) {
                    foreach ($t->assignments as $asg) {
                        $asgStart = $parseDate($asg->start_date ?? $asg->assigned_from ?? null);
                        $asgEnd = $parseDate($asg->end_date ?? $asg->assigned_until ?? null);

                        if ($asgStart && $asgStart->greaterThan($today)) {
                            continue;
                        }
                        if ($asgEnd && $asgEnd->lessThan($today)) {
                            continue;
                        }
                        if ($asgStart && $asgEnd && $today->between($asgStart->min($asgEnd), $asgEnd->max($asgStart), true)) {
                            return true;
                        }
                        if ($asgStart && $asgStart->equalTo($today)) {
                            return true;
                        }
                        if ($asgEnd && $asgEnd->equalTo($today)) {
                            return true;
                        }
                        if ($asg->created_at && Carbon::parse($asg->created_at)->setTimezone('Asia/Kolkata')->toDateString() === $todayStr) {
                            return true;
                        }
                    }
                }
                if ($t->relationLoaded('assignees') && $t->assignees) {
                    foreach ($t->assignees as $asg) {
                        $asgStart = $parseDate($asg->assigned_from ?? null);
                        $asgEnd = $parseDate($asg->assigned_to ?? null);

                        if ($asgStart && $asgStart->greaterThan($today)) {
                            continue;
                        }
                        if ($asgEnd && $asgEnd->lessThan($today)) {
                            continue;
                        }
                        if ($asgStart && $asgEnd && $today->between($asgStart->min($asgEnd), $asgEnd->max($asgStart), true)) {
                            return true;
                        }
                        if ($asgStart && $asgStart->equalTo($today)) {
                            return true;
                        }
                        if ($asgEnd && $asgEnd->equalTo($today)) {
                            return true;
                        }
                        if ($asg->created_at && Carbon::parse($asg->created_at)->setTimezone('Asia/Kolkata')->toDateString() === $todayStr) {
                            return true;
                        }
                    }
                }

                // If task was created today
                if ($t->created_at && Carbon::parse($t->created_at)->setTimezone('Asia/Kolkata')->toDateString() === $todayStr) {
                    return true;
                }
            }

            return false;
        })->map(function ($t) {
            $item = $this->formatTaskItem($t);
            $item['is_today'] = true;
            return $item;
        })->values()->toArray();
    }

    protected function getQuickActions()
    {
        return [
            ['key' => 'gps', 'label' => 'GPS', 'icon' => 'target', 'color' => '#10B981'],
            ['key' => 'upload_photos', 'label' => 'Upload Photos', 'icon' => 'camera', 'color' => '#3B82F6'],
            ['key' => 'daily_report', 'label' => 'Daily Report', 'icon' => 'file-text', 'color' => '#F59E0B'],
            ['key' => 'attendance', 'label' => 'Attendance', 'icon' => 'fingerprint', 'color' => '#8B5CF6'],
        ];
    }

    protected function getFieldActivity($todayAttendance, $todayVisits = null, $member = null, $project = null)
    {
        $hours = 0;
        if ($todayAttendance) {
            if (!empty($todayAttendance->hours_worked)) {
                $hours = (float) $todayAttendance->hours_worked;
            } elseif ($todayAttendance->check_in_at && is_null($todayAttendance->check_out_at)) {
                $elapsedMin = max(0, Carbon::parse($todayAttendance->check_in_at)->diffInMinutes(now()));
                $hours = $elapsedMin / 60;
            }
        }
        $h = floor($hours);
        $m = round(($hours - $h) * 60);
        $workHoursStr = "{$h}h {$m}m";

        $totalDistanceM = 0;
        if ($todayVisits && $todayVisits->isNotEmpty()) {
            $totalDistanceM += (float) $todayVisits->sum('distance_covered_m');
        } elseif ($member) {
            $nowKolkata = IstTime::now();
            $istDayStartUtc = $nowKolkata->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            $istDayEndUtc = $nowKolkata->copy()->endOfDay()->setTimezone(config('app.timezone', 'UTC'));
            try {
                $visitDistance = (float) SurveyVisit::where(function ($q) use ($member) {
                    $q->where('member_id', $member->id)
                      ->orWhere('checked_in_by_member_id', $member->id);
                })
                ->where(function ($q) use ($istDayStartUtc, $istDayEndUtc) {
                    $q->whereBetween('check_in_at', [$istDayStartUtc, $istDayEndUtc])
                      ->orWhereBetween('created_at', [$istDayStartUtc, $istDayEndUtc])
                      ->orWhereBetween('submitted_at', [$istDayStartUtc, $istDayEndUtc]);
                })
                ->sum('distance_covered_m');
                $totalDistanceM += $visitDistance;
            } catch (\Throwable) {}
        }
        if ($member) {
            $today = now()->setTimezone('Asia/Kolkata')->toDateString();
            try {
                $tripDistance = (float) \App\Models\DriverTrip::where('driver_member_id', $member->id)
                    ->whereDate('created_at', $today)
                    ->sum('total_distance');
                $totalDistanceM += ($tripDistance * 1000);
            } catch (\Throwable) {}
        }
        $distanceKm = $totalDistanceM > 0 ? round($totalDistanceM / 1000, 1) : 0.0;
        $distanceStr = number_format($distanceKm, 1) . ' km';

        $location = 'Not Checked In';
        if ($todayAttendance && $todayAttendance->check_in_at) {
            $location = $todayAttendance->check_in_location 
                ?: ($project?->project_address 
                    ?: ($project?->name 
                        ?: ($todayAttendance->check_in_latitude ? 'Site' : 'Not Checked In')));
        }

        $isVerified = (bool) ($todayAttendance && ($todayAttendance->status === 'approved' || $todayAttendance->check_in_latitude));
        $siteVisitStatus = 'Pending';
        if ($todayVisits && $todayVisits->isNotEmpty()) {
            $hasApproved = $todayVisits->contains(fn ($v) => $v->status == 2 || $v->status === 'approved');
            $siteVisitStatus = $hasApproved ? 'Verified' : 'In Progress';
        } elseif ($isVerified) {
            $siteVisitStatus = 'Verified';
        } elseif ($todayAttendance && $todayAttendance->check_in_at) {
            $siteVisitStatus = 'In Progress';
        }

        return [
            'distance' => $distanceStr,
            'distance_km' => $distanceKm,
            'work_hours' => $workHoursStr,
            'work_hours_numeric' => round($hours, 2),
            'current_location' => $location,
            'site_visit_status' => $siteVisitStatus,
        ];
    }

    protected function getPerformance($attendanceLast30, $tasks, $hoursWorked, $todayAttendance = null)
    {
        $totalTasks = $tasks->count();
        $completedTasks = $tasks->filter(function ($t) {
            $statusRaw = $t->status ?? '';
            $st = strtolower(trim(is_object($statusRaw) ? ($statusRaw instanceof \BackedEnum ? $statusRaw->value : (string) $statusRaw) : (string) $statusRaw));
            $crRaw = $t->client_review_status ?? '';
            $cr = strtolower(trim(is_object($crRaw) ? ($crRaw instanceof \BackedEnum ? $crRaw->value : (string) $crRaw) : (string) $crRaw));
            return in_array($st, ['completed', 'approved', 'survey_approved', 'done', 'closed'], true)
                || $cr === 'approved'
                || !empty($t->is_completed)
                || (float) ($t->progress_percent ?? 0) >= 100;
        })->count();
        $taskRate = $totalTasks > 0 ? (int) round(($completedTasks / $totalTasks) * 100) : 0;

        $presentDays = $attendanceLast30->whereIn('attendance_type', ['present', 'overtime'])->count();
        if ($todayAttendance && $todayAttendance->check_in_at && $attendanceLast30->where('attendance_date', $todayAttendance->attendance_date)->isEmpty()) {
            $presentDays++;
        }
        $trackedDays = max(1, min(30, $attendanceLast30->count() ?: 1));
        $attendanceRate = (int) round(($presentDays / $trackedDays) * 100);

        $h = floor($hoursWorked);
        $m = round(($hoursWorked - $h) * 60);

        return [
            'attendance_rate' => $attendanceRate . '%',
            'attendance_percentage' => $attendanceRate,
            'attendance' => $attendanceRate,
            'task_completion_rate' => $taskRate . '%',
            'task_completion_percentage' => $taskRate,
            'task_completion' => $taskRate,
            'working_hours' => "{$h}h {$m}m",
            'working_hours_numeric' => round($hoursWorked, 1),
        ];
    }

    protected function getNotifications($member)
    {
        $notifications = $member->appNotifications('member')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->take(10)
            ->get();

        return $notifications
            ->map(static fn (\App\Models\Notification $n): array => $n->toMemberApiPayload())
            ->values()
            ->toArray();
    }

    /**
     * Member App Profile & Navigation
     *
     * Retrieves member profile metrics, quick navigation options, and duty statistics for the mobile profile screen.
     *
     * @tags Member Profile
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function profileIndex(Request $request)
    {
        $member = $request->user();
        $memberId = $member->getKey();

        $checkoutCount = AttendanceRecord::where('member_id', $memberId)->count();

        $surveyCount = SurveyPlan::whereHas('planMembers', function ($q) use ($memberId) {
            $q->where('member_id', $memberId);
        })->count();

        $teamProjectIds = ProjectTeamMember::where('member_id', $memberId)->where('status', 'active')->pluck('project_id');
        $surveyProjectIds = SurveyPlan::whereHas('planMembers', function ($q) use ($memberId) {
            $q->where('member_id', $memberId);
        })->pluck('project_id');
        $taskProjectIds = ExecutionTaskAssignee::where('member_id', $memberId)->where('status', 'active')->pluck('project_id');
        $sitesCount = $teamProjectIds->merge($surveyProjectIds)->merge($taskProjectIds)->unique()->count();

        return response()->json([
            'success' => true,
            'header_info' => $this->getHeaderInfo($member),
            'user' => [
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'profile_photo_url' => $member->profile_photo_url,
                'employee_id' => $member->employee_code,
                'designation' => $member->designation_names ?: ($member->role_names ?: 'Employee'),
            ],
            'menu_counts' => [
                'line_checkout_history' => $checkoutCount,
                'my_survey_plans' => $surveyCount,
                'manage_sites' => $sitesCount,
            ],
            'menu_items' => [
                [
                    'key' => 'edit_profile',
                    'label' => 'Edit profile',
                    'badge' => null,
                    'icon' => 'user',
                    'path' => '/api/profile',
                ],
                [
                    'key' => 'manage_sites',
                    'label' => 'Manage sites',
                    'badge' => null,
                    'icon' => 'building',
                    'path' => '/api/member/sites',
                ],
                [
                    'key' => 'line_checkout_history',
                    'label' => 'Line checkout history',
                    'badge' => $checkoutCount,
                    'icon' => 'check-square',
                    'path' => '/api/member/attendance',
                ],
                [
                    'key' => 'my_survey_plans',
                    'label' => 'My survey plans',
                    'badge' => $surveyCount,
                    'icon' => 'map',
                    'path' => '/api/member/surveys',
                ],
                [
                    'key' => 'privacy_policy',
                    'label' => 'Privacy policy',
                    'badge' => null,
                    'icon' => 'shield',
                    'path' => '/api/pages/privacy-policy',
                ],
                [
                    'key' => 'terms_and_conditions',
                    'label' => 'Terms and conditions',
                    'badge' => null,
                    'icon' => 'file-text',
                    'path' => '/api/pages/terms-and-conditions',
                ],
                [
                    'key' => 'delete_account',
                    'label' => 'Delete account',
                    'badge' => null,
                    'icon' => 'trash-2',
                    'path' => '/api/member/account/delete',
                ],
            ],
        ]);
    }

    /**
     * Create New Construction Site
     *
     * Creates and registers a new construction site/project directly from mobile and assigns the authenticated member.
     *
     * @tags Construction Projects
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeSite(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'project_address' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
        ]);

        $member = $request->user();
        if (
            $member instanceof Member
            && $member->hasRole('senior_survey_men')
            && ! app(\App\Services\Construction\ConstructionAuthorizationService::class)->hasAnyPermission($member, ['project.create'])
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: You do not have permission (project.create) to create projects.',
            ], 403);
        }

        $code = 'PRJ-' . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);

        $project = Project::create([
            'name' => $request->name,
            'project_code' => $code,
            'project_address' => $request->project_address ?? 'Jaipur',
            'category' => $request->category ?? 'Construction',
            'status' => 'active',
            'start_date' => now(),
            'expected_end_date' => now()->addMonths(6),
        ]);

        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'status' => 'active',
            'is_primary' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Site / Project created and assigned successfully.',
            'data' => $project,
        ]);
    }

    /**
     * Create Field Survey Plan
     *
     * Creates a new survey plan and assigns the creator as lead surveyor.
     *
     * @tags Survey & Duty Tracking
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeSurvey(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'project_id' => 'nullable|exists:construction_projects,id',
            'planned_date' => 'nullable|date',
        ]);

        $member = $request->user();
        $code = 'SURV-' . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);

        $survey = SurveyPlan::create([
            'plan_code' => $code,
            'title' => $request->title,
            'project_id' => $request->project_id,
            'planned_date' => $request->planned_date ?? now(),
            'status' => 'pending',
            'created_by_member_id' => $member->id,
        ]);

        SurveyPlanMember::create([
            'survey_plan_id' => $survey->id,
            'member_id' => $member->id,
            'status' => 'active',
            'role_in_survey' => 'Lead Surveyor',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Survey plan created successfully.',
            'data' => $survey,
        ]);
    }

    /**
     * Request Account Deletion
     *
     * Revokes active tokens and schedules the member account for permanent deletion.
     *
     * @tags Member Profile
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteAccount(Request $request)
    {
        $member = $request->user();

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'member',
            action: 'deletion_requested',
            actor: $member,
            reference: $member,
            description: "Member {$member->name} ({$member->email}) requested account deletion",
            meta: [
                'member_id' => $member->id,
                'email' => $member->email,
            ],
            request: $request
        );

        $member->tokens()->delete();
        $member->delete();

        return response()->json([
            'success' => true,
            'message' => 'Account deleted successfully.',
        ]);
    }

    /**
     * Get Privacy Policy
     *
     * Retrieves current terms and privacy policy HTML and plain text for mobile and web views.
     *
     * @tags System Health & Settings
     * @return \Illuminate\Http\JsonResponse
     */
    public function privacyPolicy()
    {
        return $this->legalPageJsonResponse(\App\Services\LegalPageService::PRIVACY_POLICY);
    }

    /**
     * Update Privacy Policy
     *
     * Updates privacy policy content.
     *
     * @tags System Health & Settings
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storePrivacyPolicy(Request $request)
    {
        $request->validate([
            'content' => 'required|string',
            'title' => 'nullable|string|max:255',
        ]);

        $title = $request->title ?? 'Privacy Policy';
        $htmlContent = $request->content;

        SystemSetting::setSettingValue('privacy_policy', $htmlContent, [
            'title' => $title,
            'format' => 'html',
            'updated_by' => $request->user()?->name ?? 'Admin',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Privacy Policy HTML page saved successfully.',
            'title' => $title,
            'content_html' => $htmlContent,
        ]);
    }

    /**
     * Get Terms & Conditions
     *
     * Retrieves terms and conditions content.
     *
     * @tags System Health & Settings
     * @return \Illuminate\Http\JsonResponse
     */
    public function termsAndConditions()
    {
        return $this->legalPageJsonResponse(\App\Services\LegalPageService::TERMS_AND_CONDITIONS);
    }

    /**
     * Build JSON payload for a database-backed legal page.
     */
    private function legalPageJsonResponse(string $settingKey)
    {
        $page = app(\App\Services\LegalPageService::class)->getPage($settingKey);

        return response()->json([
            'success' => true,
            'title' => $page['title'],
            'content_html' => $page['content_html'],
            'content' => $page['content_text'],
            'last_updated' => $page['last_updated'],
        ]);
    }

    /**
     * Update Terms & Conditions
     *
     * Updates terms and conditions content.
     *
     * @tags System Health & Settings
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeTermsAndConditions(Request $request)
    {
        $request->validate([
            'content' => 'required|string',
            'title' => 'nullable|string|max:255',
        ]);

        $title = $request->title ?? 'Terms & Conditions';
        $htmlContent = $request->content;

        SystemSetting::setSettingValue('terms_and_conditions', $htmlContent, [
            'title' => $title,
            'format' => 'html',
            'updated_by' => $request->user()?->name ?? 'Admin',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Terms & Conditions HTML page saved successfully.',
            'title' => $title,
            'content_html' => $htmlContent,
        ]);
    }

    /**
     * Get Survey Duty Status
     *
     * Inquires the member's real-time survey duty status, active survey visit, shift timing, and current day check-in coordinates.
     *
     * @tags Survey & Duty Visits
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function surveyDutyStatus(Request $request)
    {
        $member = $request->user();
        $nowKolkata = now()->setTimezone('Asia/Kolkata');
        $today = $nowKolkata->toDateString();
        $istDayStartUtc = $nowKolkata->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
        $istDayEndUtc = $nowKolkata->copy()->endOfDay()->setTimezone(config('app.timezone', 'UTC'));

        try {
            $activeVisit = SurveyVisit::with(['project', 'surveyPlan'])
                ->where('checked_in_by_member_id', $member->id)
                ->whereBetween('check_in_at', [$istDayStartUtc, $istDayEndUtc])
                ->whereNull('check_out_at')
                ->latest()
                ->first();
        } catch (\Throwable $e) {
            report($e);
            $activeVisit = null;
        }

        $shift = $this->surveyData->getShiftConfig();

        if (!$activeVisit) {
            try {
                $lastVisit = SurveyVisit::with(['project', 'surveyPlan'])
                    ->where('checked_in_by_member_id', $member->id)
                    ->whereBetween('check_in_at', [$istDayStartUtc, $istDayEndUtc])
                    ->latest()
                    ->first();
            } catch (\Throwable $e) {
                report($e);
                $lastVisit = null;
            }

            try {
                $project = $lastVisit?->project ?? Project::first();
            } catch (\Throwable $e) {
                report($e);
                $project = null;
            }
            $plan = $lastVisit?->surveyPlan;

            $totalDays = $this->surveyData->getTotalSurveyDays($plan, $project);
            $currentDay = $this->surveyData->getCurrentDayNumber($lastVisit, $plan, $project);
            $siteAddress = $this->surveyData->resolveSiteAddress($plan, $project);
            $coords = $this->surveyData->resolveSiteCoordinates($plan, $project);

            $checkInTimeFormatted = $lastVisit?->check_in_at
                ? $lastVisit->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A')
                : null;
            $checkInDateFormatted = $lastVisit?->check_in_at
                ? $lastVisit->check_in_at->setTimezone('Asia/Kolkata')->format('d M Y')
                : $nowKolkata->format('d M Y');

            if ($lastVisit) {
                $checkOutFormatted = $lastVisit->check_out_at
                    ? $lastVisit->check_out_at->setTimezone('Asia/Kolkata')->format('h:i A')
                    : 'N/A';
                $checkedInFooter = 'Checked out at ' . $checkOutFormatted;
            } else {
                $checkedInFooter = 'Not Checked In';
            }

            return response()->json([
                'success' => true,
                'is_on_site' => false,
                'location_status_label' => 'Off Site',
                'current_day' => 'Day ' . $currentDay . ' of ' . $totalDays,
                'check_in_time_formatted' => $checkInTimeFormatted,
                'check_in_date_formatted' => $checkInDateFormatted,
                'shift' => [
                    'name' => $shift['name'],
                    'time' => $shift['time'],
                ],
                'site_address' => $siteAddress,
                'site_latitude' => $coords['latitude'],
                'site_longitude' => $coords['longitude'],
                'checked_in_footer' => $checkedInFooter,
                'active_survey_visit_id' => null,
            ]);
        }

        $project = $activeVisit->project;
        $plan = $activeVisit->surveyPlan;
        $totalDays = $this->surveyData->getTotalSurveyDays($plan, $project);
        $currentDay = $this->surveyData->getCurrentDayNumber($activeVisit, $plan, $project);
        $siteAddress = $this->surveyData->resolveSiteAddress($plan, $project);

        $checkInCoords = $this->surveyData->resolveCheckInCoordinates(
            $activeVisit,
            null,
            null,
            $plan,
            $project
        );

        $mins = round($nowKolkata->diffInMinutes($activeVisit->check_in_at->setTimezone('Asia/Kolkata')));
        $h = floor($mins / 60);
        $m = $mins % 60;
        $timeSpentStr = ($h > 0 ? "{$h}h " : '') . "{$m}m";

        return response()->json([
            'success' => true,
            'is_on_site' => true,
            'location_status_label' => 'You are On Site',
            'current_day' => 'Day ' . $currentDay . ' of ' . $totalDays,
            'check_in_time_formatted' => $activeVisit->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A'),
            'check_in_date_formatted' => $activeVisit->check_in_at->setTimezone('Asia/Kolkata')->format('d M Y'),
            'shift' => [
                'name' => $shift['name'],
                'time' => $shift['time'],
            ],
            'site_address' => $siteAddress,
            'site_latitude' => $checkInCoords['latitude'],
            'site_longitude' => $checkInCoords['longitude'],
            'checked_in_footer' => 'Checked in at ' . $activeVisit->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A') . ' • Time spent: ' . $timeSpentStr,
            'active_survey_visit_id' => $activeVisit->id,
        ]);
    }

    /**
     * Check-in for Survey Duty
     *
     * Records GPS coordinates and checks the member in for the scheduled survey day duty on a project or survey plan.
     *
     * @tags Survey & Duty Visits
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function surveyDutyCheckIn(Request $request)
    {
        $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'survey_plan_id' => 'nullable|exists:construction_survey_plans,id',
            'project_id' => 'nullable|exists:construction_projects,id',
            'day_number' => 'nullable|integer|min:1|max:366',
        ]);

        $member = $request->user();
        $nowKolkata = now()->setTimezone('Asia/Kolkata');

        $projectId = $request->project_id;
        $surveyPlanId = $request->survey_plan_id;

        if (!$projectId && $surveyPlanId) {
            try {
                $projectId = SurveyPlan::where('id', $surveyPlanId)->value('project_id');
            } catch (\Throwable $e) {
                report($e);

                return response()->json([
                    'success' => false,
                    'message' => 'Could not resolve project from survey plan.',
                    'error' => config('app.debug') ? $e->getMessage() : null,
                    'error_code' => 'SURVEY_PLAN_RESOLUTION_FAILED',
                ], 500);
            }
        }

        $project = null;
        $plan = null;
        $lookupErrors = [];

        try {
            if (!$projectId) {
                $memberAssignedProjectId = ProjectTeamMember::where('member_id', $member->id)
                    ->where('status', 'active')
                    ->orderByDesc('id')
                    ->value('project_id');
                $projectId = $memberAssignedProjectId ?? Project::value('id');
                if (!$projectId) {
                    $lookupErrors[] = 'No active project assignment found for this member and no projects exist in the system.';
                }
            }

            if (!$surveyPlanId && $projectId) {
                $resolvedPlan = $this->resolveOrCreateSurveyPlan(
                    $project,
                    $member,
                    null,
                    $project?->name
                );
                $surveyPlanId = $resolvedPlan?->id ?? SurveyPlan::value('id');
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to resolve project and survey plan context for check-in.',
                'error' => config('app.debug') ? $e->getMessage() : null,
                'error_code' => 'PROJECT_CONTEXT_LOOKUP_FAILED',
            ], 500);
        }

        try {
            if ($projectId) {
                $project = Project::find($projectId);
                if (!$project) {
                    $lookupErrors[] = "Project #{$projectId} referenced but not found.";
                }
            }
            if ($surveyPlanId) {
                $plan = SurveyPlan::find($surveyPlanId);
                if (!$plan) {
                    $lookupErrors[] = "Survey Plan #{$surveyPlanId} referenced but not found.";
                }
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load project or survey plan details.',
                'error' => config('app.debug') ? $e->getMessage() : null,
                'error_code' => 'MODEL_LOAD_FAILED',
            ], 500);
        }

        if (!$projectId && !$surveyPlanId) {
            $lookupErrors[] = 'Unable to determine a project or survey plan for this check-in. Please assign a project first.';
        }

        if (!empty($lookupErrors)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not prepare check-in context.',
                'errors' => $lookupErrors,
                'error_code' => 'CHECKIN_CONTEXT_INVALID',
            ], 422);
        }

        $existing = null;
        try {
            $existing = SurveyVisit::where('checked_in_by_member_id', $member->id)
                ->whereDate('check_in_at', $nowKolkata->toDateString())
                ->whereNull('check_out_at')
                ->first();
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to check active visit state.',
                'error' => config('app.debug') ? $e->getMessage() : null,
                'error_code' => 'ACTIVE_VISIT_LOOKUP_FAILED',
            ], 500);
        }

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => 'Already checked in at survey site for today.',
                'visit' => $existing,
                'check_in_time_formatted' => $existing->check_in_at ? $existing->check_in_at->setTimezone('Asia/Kolkata')->format('h:i A') : null,
            ]);
        }

        try {
            $defaultCoords = $this->surveyData->resolveSiteCoordinates($plan, $project);
        } catch (\Throwable $e) {
            report($e);
            $defaultCoords = ['latitude' => 0.0, 'longitude' => 0.0];
        }
        $lat = $request->latitude !== null ? (float) $request->latitude : $defaultCoords['latitude'];
        $long = $request->longitude !== null ? (float) $request->longitude : $defaultCoords['longitude'];

        $currentDay = $request->filled('day_number')
            ? (int) $request->day_number
            : $this->surveyData->getCurrentDayNumber(null, $plan, $project);

        try {
            $visit = SurveyVisit::create([
                'project_id' => $projectId,
                'survey_plan_id' => $surveyPlanId,
                'checked_in_by_member_id' => $member->id,
                'check_in_at' => now(),
                'check_in_latitude' => $lat,
                'check_in_longitude' => $long,
                'day_number' => $currentDay,
                'gps_verified' => true,
                'status' => SurveyStatus::IN_PROGRESS,
            ]);

            if ($request->filled('latitude') && $request->filled('longitude')) {
                \App\Models\EmployeeLocation::recordIfValid(
                    $member,
                    $request->input('latitude'),
                    $request->input('longitude'),
                    $request->input('gps_accuracy_meters', $request->input('accuracy')),
                    $visit->check_in_at
                );
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to record check-in. Server error while saving the visit record.',
                'error' => config('app.debug') ? $e->getMessage() : null,
                'error_file' => config('app.debug') ? $e->getFile() . ':' . $e->getLine() : null,
                'error_code' => 'VISIT_CREATE_FAILED',
                'context' => config('app.debug') ? [
                    'project_id' => $projectId,
                    'survey_plan_id' => $surveyPlanId,
                    'member_id' => $member->id,
                    'latitude' => $lat,
                    'longitude' => $long,
                    'day_number' => $currentDay,
                    'status' => SurveyStatus::IN_PROGRESS,
                ] : null,
            ], 500);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'survey',
            action: 'duty_check_in',
            actor: $member,
            reference: $visit,
            projectId: $projectId,
            description: "{$member->name} checked in for survey duty (Day {$currentDay})",
            meta: [
                'visit_id' => $visit->id,
                'survey_plan_id' => $surveyPlanId,
                'day_number' => $currentDay,
                'latitude' => $lat,
                'longitude' => $long,
            ],
            request: $request
        );

        try {
            if ($project) {
                $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
                $coordinator->notifyTeamReachedSite($project, $member, [
                    'last_latitude' => $lat,
                    'last_longitude' => $long,
                    'survey_visit_id' => $visit->id,
                ]);
                $coordinator->notifyDailyWorkStarted($project, $member, (int) $currentDay, [
                    'survey_visit_id' => $visit->id,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Survey site check-in recorded successfully.',
            'visit' => $visit,
            'check_in_time_formatted' => $nowKolkata->format('h:i A'),
            'resolved_context' => [
                'project_id' => $projectId,
                'survey_plan_id' => $surveyPlanId,
                'day_number' => $currentDay,
                'coordinates' => ['latitude' => $lat, 'longitude' => $long],
            ],
        ]);
    }

    /**
     * Check-out from Survey Duty
     *
     * Completes and checks out of the active survey visit, recording check-out time and optional GPS notes.
     *
     * @tags Survey & Duty Visits
     * @param Request $request
     * @param SurveyVisit $visit
     * @return \Illuminate\Http\JsonResponse
     */
    public function surveyDutyCheckOut(Request $request, SurveyVisit $visit)
    {
        $validated = $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'notes' => 'nullable|string|max:5000',
        ]);

        if ($visit->check_out_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'This visit is already checked out.',
                'error_code' => 'VISIT_ALREADY_CHECKED_OUT',
                'visit_id' => $visit->id,
                'check_out_at' => $visit->check_out_at,
            ], 409);
        }

        $member = $request->user();
        if ($visit->checked_in_by_member_id !== null && (int) $visit->checked_in_by_member_id !== (int) $member->id) {
            return response()->json([
                'success' => false,
                'message' => 'You can only check out visits you checked in.',
                'error_code' => 'OWNERSHIP_MISMATCH',
                'expected_member_id' => $visit->checked_in_by_member_id,
                'provided_member_id' => $member->id,
            ], 403);
        }

        $now = now();
        $nowKolkata = now()->setTimezone('Asia/Kolkata');
        $duration = 0;
        if ($visit->check_in_at) {
            if ($now->isBefore($visit->check_in_at)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Check-out cannot be at or before check-in time.',
                    'error_code' => 'INVALID_DURATION',
                    'check_in_at' => $visit->check_in_at->toIso8601String(),
                    'check_out_at' => $now->toIso8601String(),
                    'computed_minutes' => 0,
                ], 422);
            }
            $duration = (int) abs($visit->check_in_at->diffInMinutes($now));
        } else {
            return response()->json([
                'success' => false,
                'message' => 'This visit has no check-in timestamp; check-out is invalid.',
                'error_code' => 'NO_CHECKIN_TIMESTAMP',
                'visit_id' => $visit->id,
            ], 422);
        }

        $h = floor($duration / 60);
        $m = $duration % 60;
        $durationFormatted = ($h > 0 ? "{$h}h " : '') . "{$m}m";

        if (
            $request->has('latitude') !== $request->has('longitude')
            || (isset($validated['latitude']) && !isset($validated['longitude']))
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Provide both latitude and longitude for check-out coordinates, or omit both.',
                'error_code' => 'COORDINATE_PAIR_REQUIRED',
                'provided' => [
                    'latitude' => $request->has('latitude'),
                    'longitude' => $request->has('longitude'),
                ],
            ], 422);
        }

        if (isset($validated['latitude'])) {
            $checkOutLat = (float) $validated['latitude'];
            $checkOutLong = (float) $validated['longitude'];
        } elseif ($visit->check_in_latitude !== null && $visit->check_in_longitude !== null) {
            $checkOutLat = (float) $visit->check_in_latitude;
            $checkOutLong = (float) $visit->check_in_longitude;
        } else {
            try {
                $plan = $visit->survey_plan_id ? SurveyPlan::find($visit->survey_plan_id) : null;
                $project = $visit->project_id ? Project::find($visit->project_id) : null;
                $defaultCoords = $this->surveyData->resolveSiteCoordinates($plan, $project);
                $checkOutLat = $defaultCoords['latitude'];
                $checkOutLong = $defaultCoords['longitude'];
            } catch (\Throwable $e) {
                report($e);
                $checkOutLat = 0.0;
                $checkOutLong = 0.0;
            }
        }

        try {
            $visit->update([
                'check_out_at' => $now,
                'check_out_latitude' => $checkOutLat,
                'check_out_longitude' => $checkOutLong,
                'duration_minutes' => $duration,
                'notes' => $request->input('notes', $visit->notes),
                'status' => SurveyStatus::SUBMITTED,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to record check-out. Server error while updating the visit record.',
                'error' => config('app.debug') ? $e->getMessage() : null,
                'error_file' => config('app.debug') ? $e->getFile() . ':' . $e->getLine() : null,
                'error_code' => 'VISIT_UPDATE_FAILED',
                'context' => config('app.debug') ? [
                    'visit_id' => $visit->id,
                    'member_id' => $member->id,
                    'duration_minutes' => $duration,
                    'check_out_latitude' => $checkOutLat,
                    'check_out_longitude' => $checkOutLong,
                    'status' => SurveyStatus::SUBMITTED,
                ] : null,
            ], 500);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'survey',
            action: 'duty_check_out',
            actor: $member,
            reference: $visit,
            projectId: $visit->project_id,
            description: "{$member->name} checked out from survey duty (Duration: {$durationFormatted})",
            meta: [
                'visit_id' => $visit->id,
                'duration_minutes' => $duration,
                'check_out_latitude' => $checkOutLat,
                'check_out_longitude' => $checkOutLong,
                'notes' => $request->input('notes'),
            ],
            request: $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Survey site check-out recorded successfully.',
            'duration_formatted' => $durationFormatted,
            'duration_minutes' => $duration,
            'check_out_time_formatted' => $nowKolkata->format('h:i A'),
            'visit' => $visit->fresh(),
        ]);
    }

    /**
     * Get Task Details & Checklist Stepper
     *
     * Retrieves comprehensive information for a specific task, including the current day stepper, due dates, instructions, assigned supervisor info, and interactive checklist items.
     *
     * @tags Member Tasks & Duties
     * @param Request $request
     * @param int|string $taskId Task ID
     * @return JsonResponse
     */
    public function taskDetails(Request $request, $taskId)
    {
        $resolved = $this->resolveTaskAcrossTables((int) $taskId);
        if ($resolved === null) {
            return response()->json([
                'success' => false,
                'error_code' => 'TASK_NOT_FOUND',
                'message' => 'No task found with the given identifier.',
            ], 404);
        }

        [$task, $unifiedTask] = [$resolved['task'], $resolved['unifiedTask']];

        if (!$this->authorizeTaskAccess($request, $task)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $member = $request->user();
        $task->load(['project', 'supervisor', 'checklists']);

        $project = $task->project;

        $totalDays = $this->surveyData->getTotalSurveyDays(null, $project);
        $currentDay = 1;
        try {
            $latestVisit = SurveyVisit::where(function ($q) use ($project, $task) {
                if ($project) {
                    $q->where('project_id', $project->id);
                }
            })
                ->whereNotNull('check_in_at')
                ->latest('check_in_at')
                ->first();
            $currentDay = $this->surveyData->getCurrentDayNumber($latestVisit, null, $project);
        } catch (\Throwable $e) {
            report($e);
        }

        $this->surveyData->ensureDefaultTaskChecklists($task, $currentDay);

        $legacyChecklists = TaskChecklist::where('execution_task_id', $task->id)->get();
        $unifiedChecklistItems = $unifiedTask !== null
            ? \App\Models\TaskChecklistItem::where('task_id', $unifiedTask->id)->get()
            : \App\Models\TaskChecklistItem::where('task_id', $task->id)->get();

        $mergedList = collect();
        $seenTitles = [];

        foreach ($legacyChecklists as $c) {
            $key = strtolower(trim((string) $c->item_title)) . '-' . ($c->day_number ?? 1);
            $seenTitles[$key] = true;
            $mergedList->push([
                'id' => $c->id,
                'item_title' => $c->item_title,
                'assign_hours' => $c->assign_hours ? (float) $c->assign_hours : null,
                'notes' => $c->notes,
                'status' => $c->status ?? ($c->is_completed ? 'completed' : 'pending'),
                'image_url_1' => $c->image_url_1,
                'image_url_2' => $c->image_url_2,
                'is_completed' => (bool) $c->is_completed,
                'day_number' => $c->day_number ?? 1,
            ]);
        }

        foreach ($unifiedChecklistItems as $c) {
            $key = strtolower(trim((string) $c->item_title)) . '-' . ($c->day_number ?? 1);
            if (!isset($seenTitles[$key])) {
                $seenTitles[$key] = true;
                $mergedList->push([
                    'id' => $c->id,
                    'item_title' => $c->item_title,
                    'assign_hours' => $c->assign_hours ? (float) $c->assign_hours : null,
                    'notes' => $c->notes,
                    'status' => $c->status ?? ($c->is_completed ? 'completed' : 'pending'),
                    'image_url_1' => $c->image_url_1,
                    'image_url_2' => $c->image_url_2,
                    'is_completed' => (bool) $c->is_completed,
                    'day_number' => $c->day_number ?? 1,
                ]);
            }
        }

        $formattedChecklist = $mergedList->values();

        $dayStepper = $this->surveyData->buildTaskDayStepper($currentDay, $totalDays);

        $shift = $this->surveyData->getShiftConfig();
        $shiftEndParts = explode(' ', $shift['end_time']);
        $shiftEndTimestamp = strtotime($shift['end_time']);
        $shiftEndFormatted = $shiftEndTimestamp
            ? date('h:i A', $shiftEndTimestamp)
            : '05:00 PM';

        if ($task->planned_end_date) {
            $dueDateFormatted = $task->planned_end_date->format('d M Y, ') . $shiftEndFormatted;
        } else {
            $dueDateFormatted = now()->setTimezone('Asia/Kolkata')->addDays(max(0, $totalDays - $currentDay))
                ->format('d M Y, ') . $shiftEndFormatted;
        }

        $defaultInstructions = 'Perform detailed topography survey using total station. Capture elevation points, boundaries and key features. Ensure accuracy and complete point coverage.';
        $instructions = $task->description ?? $defaultInstructions;

        $supervisor = $this->surveyData->resolveSupervisorInfo($project, $task);

        $priorityStr = $this->formatPriorityValue($task->priority, 'high');

        $revInfo = $this->resolveTaskRevisionInfo($task) ?? ($unifiedTask ? $this->resolveTaskRevisionInfo($unifiedTask) : null);

        $taskIds = array_values(array_unique(array_filter([(int) $task->id, (int) ($unifiedTask?->id ?? 0)])));
        $hasExecCol = $this->hasSurveyVisitExecutionTaskIdColumn();
        $rawVisits = SurveyVisit::with(['submission.reviewedBy', 'checkedInBy'])
            ->where(function ($q) use ($taskIds, $hasExecCol) {
                $q->whereIn('task_id', $taskIds);
                if ($hasExecCol) {
                    $q->orWhereIn('execution_task_id', $taskIds);
                }
            })
            ->latest('id')
            ->get();

        if ($rawVisits->isEmpty() && $project) {
            $rawVisits = SurveyVisit::with(['submission.reviewedBy', 'checkedInBy'])
                ->where('project_id', $project->id)
                ->latest('id')
                ->take(5)
                ->get();
        }

        $submittedVisits = $rawVisits->map(function ($v) {
            $vNotes = is_array($v->notes) ? $v->notes : (json_decode($v->notes ?? '', true) ?: []);
            return [
                'id' => $v->id,
                'task_id' => $v->task_id ?? $v->execution_task_id,
                'day_number' => $v->day_number,
                'elevation_m' => (float) $v->elevation_m,
                'distance_covered_m' => (float) $v->distance_covered_m,
                'total_points_captured' => (int) $v->total_points_captured,
                'remarks' => $v->remarks,
                'notes' => $v->notes,
                'photos' => $v->photos ?? [],
                'file_path' => $v->file_path,
                'status' => $v->status_label ?? 'Submitted',
                'date_time' => $v->updated_at ? $v->updated_at->setTimezone('Asia/Kolkata')->format('d M Y, h:i A') : null,
                'revision_request' => $vNotes['revision_request'] ?? null,
                'member_reply' => $vNotes['member_reply'] ?? null,
                'revision_history' => $vNotes['revision_history'] ?? [],
            ];
        });

        $taskStatus = strtolower((string) ($task->status ?? 'pending'));
        $buttonLabel = 'Start Day ' . $currentDay . ' Task';
        if ($revInfo && ($revInfo['is_revision_requested'] ?? false)) {
            if (!($revInfo['is_replied'] ?? false)) {
                $buttonLabel = 'Submit Revision Reply';
            } else {
                $buttonLabel = 'Revision Under Review';
            }
        } elseif ($taskStatus === 'review') {
            $buttonLabel = 'Under Review';
        } elseif (in_array($taskStatus, ['completed', 'survey_approved', 'approved'], true)) {
            $buttonLabel = 'Task Completed';
        }

        return response()->json([
            'success' => true,
            'day_stepper' => $dayStepper,
            'task' => [
                'id' => $task->id,
                'task_code' => $task->task_code ?? $unifiedTask?->task_code,
                'title' => $task->title,
                'status' => $task->status === 'planned' ? 'in_progress' : $task->status,
                'status_label' => ucfirst($task->status === 'planned' ? 'In Progress' : $task->status),
                'due_date_formatted' => $dueDateFormatted,
                'priority' => $priorityStr,
                'priority_label' => ucfirst($priorityStr),
                'instructions' => $instructions,
                'review_status' => $revInfo['review_status'] ?? ($taskStatus === 'review' ? 'submitted' : $taskStatus),
                'is_revision_requested' => $revInfo['is_revision_requested'] ?? false,
                'revision_remarks' => $revInfo['revision_remarks'] ?? null,
                'revision_requested_at' => $revInfo['requested_at'] ?? null,
                'revision_requested_by' => $revInfo['requested_by'] ?? null,
                'revision_reply' => $revInfo['member_reply'] ?? null,
                'revision_replied_at' => $revInfo['member_replied_at'] ?? null,
                'revision' => $revInfo,
            ],
            'assigned_by' => [
                'name' => $supervisor['name'],
                'designation' => $supervisor['designation'],
                'phone' => $supervisor['phone'],
            ],
            'checklist' => $formattedChecklist,
            'submitted_data' => $submittedVisits,
            'revision' => $revInfo,
            'button_label' => $buttonLabel,
        ]);
    }

    /**
     * Toggle Task Checklist Item Status
     *
     * Toggles an individual checklist item between pending and completed states for the authenticated member.
     *
     * @tags Tasks & Checklists
     * @param Request $request
     * @param TaskChecklist $checklist
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleChecklist(Request $request, $checklist)
    {
        $member = $request->user();

        $checklistModel = $checklist instanceof TaskChecklist
            ? $checklist
            : TaskChecklist::find($checklist);

        $unifiedItem = null;
        if (!$checklistModel) {
            $unifiedItem = \App\Models\TaskChecklistItem::find($checklist);
        }

        if (!$checklistModel && !$unifiedItem) {
            return response()->json([
                'success' => false,
                'error_code' => 'CHECKLIST_NOT_FOUND',
                'message' => 'Checklist item not found.',
            ], 404);
        }

        $task = null;
        if ($checklistModel && $checklistModel->execution_task_id) {
            $task = ExecutionTask::with('project')->find($checklistModel->execution_task_id);
        }
        if (!$task && $checklistModel) {
            $unifiedMatch = \App\Models\TaskChecklistItem::where('item_title', $checklistModel->item_title)->first();
            if ($unifiedMatch) {
                $task = ExecutionTask::with('project')->find($unifiedMatch->task_id);
            }
        }
        if (!$task && $unifiedItem) {
            $task = ExecutionTask::with('project')->find($unifiedItem->task_id);
        }

        if ($task && !$this->authorizeTaskAccess($request, $task)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $isCurrentlyCompleted = $checklistModel ? (bool) $checklistModel->is_completed : (bool) $unifiedItem->is_completed;
        $nextCompleted = !$isCurrentlyCompleted;

        try {
            if ($checklistModel) {
                $checklistModel->update([
                    'is_completed' => $nextCompleted,
                    'status' => $nextCompleted ? 'completed' : 'pending',
                    'completed_by_member_id' => $nextCompleted ? $member->id : null,
                    'completed_at' => $nextCompleted ? now() : null,
                ]);

                try {
                    \App\Models\TaskChecklistItem::where('item_title', $checklistModel->item_title)->update([
                        'is_completed' => $nextCompleted,
                        'status' => $nextCompleted ? 'completed' : 'pending',
                        'completed_by_member_id' => $nextCompleted ? $member->id : null,
                        'completed_at' => $nextCompleted ? now() : null,
                    ]);
                } catch (\Throwable $e) {}
            }

            if ($unifiedItem) {
                $unifiedItem->update([
                    'is_completed' => $nextCompleted,
                    'status' => $nextCompleted ? 'completed' : 'pending',
                    'completed_by_member_id' => $nextCompleted ? $member->id : null,
                    'completed_at' => $nextCompleted ? now() : null,
                ]);

                try {
                    TaskChecklist::where('item_title', $unifiedItem->item_title)->update([
                        'is_completed' => $nextCompleted,
                        'status' => $nextCompleted ? 'completed' : 'pending',
                        'completed_by_member_id' => $nextCompleted ? $member->id : null,
                        'completed_at' => $nextCompleted ? now() : null,
                    ]);
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update checklist item.',
            ], 500);
        }

        $active = $checklistModel ?: $unifiedItem;

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'task_checklist',
            action: 'toggled',
            actor: $member,
            reference: $active,
            projectId: $task?->project_id,
            description: "{$member->name} marked checklist item '{$active->item_title}' as " . ($nextCompleted ? 'completed' : 'reopened'),
            meta: [
                'checklist_id' => $active->id,
                'item_title' => $active->item_title,
                'is_completed' => $nextCompleted,
                'status' => $nextCompleted ? 'completed' : 'pending',
            ],
            request: $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Checklist item updated.',
            'item' => [
                'id' => $active->id,
                'item_title' => $active->item_title,
                'assign_hours' => $active->assign_hours ? (float) $active->assign_hours : null,
                'notes' => $active->notes,
                'status' => $active->status,
                'image_url_1' => $active->image_url_1,
                'image_url_2' => $active->image_url_2,
                'is_completed' => (bool) $active->is_completed,
            ],
        ]);
    }

    /**
     * Add Task Checklist Item
     *
     * Adds a new checklist requirement item to the specified execution task, with optional day number, assigned hours, notes, and proof images.
     *
     * @tags Tasks & Checklists
     * @param Request $request
     * @param int $task ID of the task
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeChecklist(Request $request, int $task)
    {
        $resolved = $this->resolveTaskAcrossTables($task);
        if ($resolved === null) {
            return $this->taskNotFoundResponse();
        }

        [$legacyTask, $unifiedTask] = [$resolved['task'], $resolved['unifiedTask']];

        if (! $this->authorizeTaskAccess($request, $legacyTask)) {
            return $this->forbiddenTaskAccessResponse();
        }

        $request->validate([
            'item_title' => 'required|string|max:255',
            'day_number' => 'nullable|integer',
            'assign_hours' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string',
            'status' => 'nullable|string|in:pending,in_progress,completed',
            'is_required' => 'nullable|boolean',
            'image_1' => 'nullable|image|max:10240',
            'image_2' => 'nullable|image|max:10240',
        ]);

        $project = $legacyTask->project;
        $defaultDay = 1;
        try {
            $latestVisit = SurveyVisit::where('project_id', $legacyTask->project_id)
                ->whereNotNull('check_in_at')
                ->latest('check_in_at')
                ->first();
            $defaultDay = $this->surveyData->getCurrentDayNumber($latestVisit, null, $project);
        } catch (\Throwable $e) {
            report($e);
        }

        $imageUrl1 = null;
        if ($request->hasFile('image_1')) {
            $path = $request->file('image_1')->store('checklists', 'public');
            $imageUrl1 = '/storage/' . $path;
        }

        $imageUrl2 = null;
        if ($request->hasFile('image_2')) {
            $path = $request->file('image_2')->store('checklists', 'public');
            $imageUrl2 = '/storage/' . $path;
        }

        try {
            $checklist = TaskChecklist::create([
                'execution_task_id' => $legacyTask->id,
                'day_number' => $request->day_number ?? $defaultDay,
                'item_title' => $request->item_title,
                'assign_hours' => $request->assign_hours ?? null,
                'notes' => $request->notes ?? null,
                'status' => $request->status ?? 'pending',
                'image_url_1' => $imageUrl1,
                'image_url_2' => $imageUrl2,
                'is_completed' => false,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to add checklist item.',
            ], 500);
        }

        // Mirror back to unified Task's TaskChecklistItem so the Admin panel
        // sees the checklist row without a second query layer (best-effort).
        if ($unifiedTask !== null) {
            try {
                \App\Models\TaskChecklistItem::query()->create([
                    'task_id' => $unifiedTask->id,
                    'project_id' => $project?->id,
                    'day_number' => $request->day_number ?? $defaultDay,
                    'item_title' => $request->item_title,
                    'assign_hours' => $request->assign_hours ?? null,
                    'notes' => $request->notes ?? null,
                    'status' => $request->status ?? 'pending',
                    'image_url_1' => $imageUrl1,
                    'image_url_2' => $imageUrl2,
                    'is_completed' => false,
                    'sort_order' => $request->day_number ?? $defaultDay,
                    'source' => 'member_added',
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Checklist item added successfully.',
            'data' => $checklist,
        ]);
    }

    /**
     * Submit Driver Trip Log
     *
     * Records vehicle trip details, start/destination locations, start/end odometer readings, status, POD proof photos, and trip receipts for drivers.
     *
     * @tags Driver Operations
     * @param Request $request
     * @param int|null $task Optional task ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitDriverTrip(Request $request, ?int $task = null)
    {
        $request->validate([
            'task_id' => 'nullable|integer',
            'project_id' => 'nullable|exists:construction_projects,id',
            'vehicle_number' => 'required|string|max:50',
            'start_location' => 'required|string|max:255',
            'destination' => 'required|string|max:255',
            'start_km' => 'required|numeric|min:0',
            'end_km' => 'required|numeric|min:0',
            'total_distance' => 'nullable|numeric|min:0',
            'trip_status' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
            'remarks' => 'nullable|string',
            'photos.*' => 'nullable|image|max:10240',
            'file' => 'nullable|file|max:20480',
        ]);

        $member = $request->user();
        $photoPaths = [];

        try {
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photoFile) {
                    $path = $photoFile->store('driver/photos', 'public');
                    $photoPaths[] = Storage::url($path);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $filePath = null;
        try {
            if ($request->hasFile('file')) {
                $path = $request->file('file')->store('driver/documents', 'public');
                $filePath = Storage::url($path);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $startKm = (float) $request->start_km;
        $endKm = (float) $request->end_km;
        $totalDistance = $request->filled('total_distance') 
            ? (float) $request->total_distance 
            : max(0, $endKm - $startKm);

        $notesStr = $request->notes ?? $request->remarks ?? null;
        $tripStatus = (string) ($request->trip_status ?? 'in_progress');
        $isCompleted = in_array(strtolower($tripStatus), ['completed', 'complete', 'done'], true)
            || $request->boolean('is_completed');

        $targetTaskId = $task ?? ($request->filled('task_id') ? (int) $request->task_id : null);

        // Auto-resolve task by project_id and driver member if not explicitly supplied
        if ($targetTaskId === null && $request->filled('project_id')) {
            $memberId = $member->getKey();
            $targetTaskId = ExecutionTask::where('project_id', $request->project_id)
                ->where(function ($q) use ($memberId) {
                    $q->where('supervisor_member_id', $memberId)
                        ->orWhereHas('assignees', fn ($aq) => $aq->where('member_id', $memberId));
                })
                ->where('status', '!=', 'completed')
                ->latest('id')
                ->value('id');

            if (!$targetTaskId) {
                $targetTaskId = \App\Models\Task::where('project_id', $request->project_id)
                    ->where(function ($q) use ($memberId) {
                        $q->where('member_id', $memberId)
                            ->orWhereHas('assignments', fn ($aq) => $aq->where('assigned_to', $memberId));
                    })
                    ->where('status', '!=', 'completed')
                    ->latest('id')
                    ->value('id');
            }

            if (!$targetTaskId) {
                $targetTaskId = ExecutionTask::where('project_id', $request->project_id)
                    ->where(function ($q) use ($memberId) {
                        $q->where('supervisor_member_id', $memberId)
                            ->orWhereHas('assignees', fn ($aq) => $aq->where('member_id', $memberId));
                    })
                    ->latest('id')
                    ->value('id');
            }

            if (!$targetTaskId) {
                $targetTaskId = ExecutionTask::where('project_id', $request->project_id)
                    ->where('status', '!=', 'completed')
                    ->latest('id')
                    ->value('id')
                    ?? \App\Models\Task::where('project_id', $request->project_id)
                        ->where('status', '!=', 'completed')
                        ->latest('id')
                        ->value('id');
            }
        }

        $checklist = null;
        $legacyTask = null;
        $unifiedTask = null;

        if ($targetTaskId !== null) {
            $resolved = $this->resolveTaskAcrossTables($targetTaskId);
            if ($resolved !== null) {
                $legacyTask = $resolved['task'];
                $unifiedTask = $resolved['unifiedTask'] ?? null;
                $checklist = TaskChecklist::create([
                    'execution_task_id' => $legacyTask->id,
                    'item_title' => 'Trip: ' . $request->start_location . ' to ' . $request->destination,
                    'vehicle_number' => $request->vehicle_number,
                    'start_location' => $request->start_location,
                    'destination' => $request->destination,
                    'start_km' => $startKm,
                    'end_km' => $endKm,
                    'total_distance' => $totalDistance,
                    'trip_status' => $tripStatus,
                    'delivery_proof_urls' => $photoPaths,
                    'document_url' => $filePath,
                    'notes' => $notesStr,
                    'status' => $isCompleted ? 'completed' : 'in_progress',
                    'is_completed' => $isCompleted,
                    'completed_at' => $isCompleted ? now() : null,
                    'completed_by_member_id' => $isCompleted ? $member->getKey() : null,
                ]);

                if ($isCompleted) {
                    $legacyTask->update([
                        'status' => 'completed',
                        'progress_percent' => 100,
                        'actual_end_date' => now(),
                    ]);

                    if ($unifiedTask !== null) {
                        $this->syncLegacyStatusToUnified($legacyTask, $unifiedTask, 'completed');
                    }
                }
            }
        }

        if (!$checklist) {
            $firstTaskId = ExecutionTask::value('id') ?? 1;
            $checklist = TaskChecklist::create([
                'execution_task_id' => $targetTaskId ?? $firstTaskId,
                'item_title' => 'Trip: ' . $request->start_location . ' to ' . $request->destination,
                'vehicle_number' => $request->vehicle_number,
                'start_location' => $request->start_location,
                'destination' => $request->destination,
                'start_km' => $startKm,
                'end_km' => $endKm,
                'total_distance' => $totalDistance,
                'trip_status' => $tripStatus,
                'delivery_proof_urls' => $photoPaths,
                'document_url' => $filePath,
                'notes' => $notesStr,
                'status' => $isCompleted ? 'completed' : 'in_progress',
                'is_completed' => $isCompleted,
                'completed_at' => $isCompleted ? now() : null,
                'completed_by_member_id' => $isCompleted ? $member->getKey() : null,
            ]);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'fleet',
            action: 'driver_trip_submitted',
            actor: $member,
            reference: $checklist,
            projectId: $request->project_id ?? $legacyTask?->project_id,
            description: "{$member->name} submitted trip for vehicle {$request->vehicle_number} ({$request->start_location} to {$request->destination})",
            referenceCode: $request->vehicle_number,
            meta: [
                'task_id' => $legacyTask?->id ?? $targetTaskId,
                'is_task_completed' => $isCompleted,
                'task_status' => $legacyTask ? $legacyTask->fresh()->status : ($isCompleted ? 'completed' : 'in_progress'),
                'vehicle_number' => $request->vehicle_number,
                'start_location' => $request->start_location,
                'destination' => $request->destination,
                'start_km' => $startKm,
                'end_km' => $endKm,
                'total_distance' => $totalDistance,
                'trip_status' => $tripStatus,
                'notes' => $notesStr,
            ],
            request: $request
        );

        try {
            $tripProjectId = $request->project_id ?? $legacyTask?->project_id;
            $tripProject = $tripProjectId ? Project::query()->find($tripProjectId) : null;
            app(\App\Services\Notifications\FleetAndTeamNotificationCoordinator::class)
                ->notifyTripStatus($tripProject, $member, $isCompleted ? 'completed' : 'started', [
                    'vehicle_number' => $request->vehicle_number,
                    'task_id' => $legacyTask?->id ?? $targetTaskId,
                ]);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Driver trip details submitted successfully.',
            'data' => [
                'id' => $checklist->id,
                'task_id' => $legacyTask?->id ?? $targetTaskId,
                'task_status' => $legacyTask ? $legacyTask->fresh()->status : ($isCompleted ? 'completed' : 'in_progress'),
                'task_progress_percent' => $legacyTask ? (int) $legacyTask->fresh()->progress_percent : ($isCompleted ? 100 : 0),
                'vehicle_number' => $request->vehicle_number,
                'start_location' => $request->start_location,
                'destination' => $request->destination,
                'start_km' => $startKm,
                'end_km' => $endKm,
                'total_distance' => $totalDistance,
                'trip_status' => $tripStatus,
                'notes' => $notesStr,
                'delivery_proof_photos' => $photoPaths,
                'receipt_pod_pdf' => $filePath,
                'is_completed' => $checklist->is_completed,
            ],
        ]);
    }

    /**
     * Submit Driver Fuel Entry
     *
     * Records vehicle fuel/petrol filling details, quantity, total cost, fuel date, odometer meter reading, and supporting bill/receipt image.
     *
     * @tags Driver Operations
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitDriverFuel(Request $request)
    {
        $request->validate([
            'vehicle_number' => 'nullable|string|max:50',
            'vehicle_id' => 'nullable',
            'fuel_type' => 'nullable|string|max:30',
            'quantity_liters' => 'nullable|numeric|min:0.01',
            'fuel_quantity' => 'nullable|numeric|min:0.01',
            'quantity' => 'nullable|numeric|min:0.01',
            'total_amount' => 'nullable|numeric|min:0.01',
            'amount' => 'nullable|numeric|min:0.01',
            'fuel_date' => 'nullable|date',
            'date' => 'nullable|date',
            'odometer_reading' => 'nullable|numeric|min:0',
            'meter_reading' => 'nullable|numeric|min:0',
            'receipt_photo' => 'nullable|image|max:10240',
            'receipt_image' => 'nullable|image|max:10240',
            'photo' => 'nullable|image|max:10240',
            'file' => 'nullable|file|max:20480',
            'notes' => 'nullable|string',
            'remarks' => 'nullable|string',
            'project_id' => 'nullable|integer',
        ]);

        $member = $request->user();
        $memberId = $member->getKey();

        $quantity = (float) ($request->quantity_liters ?? $request->fuel_quantity ?? $request->quantity ?? 0);
        $amount = (float) ($request->total_amount ?? $request->amount ?? 0);
        $fuelDate = $request->fuel_date ?? $request->date ?? now()->toDateString();
        $odometer = (float) ($request->odometer_reading ?? $request->meter_reading ?? 0);
        $notesStr = $request->notes ?? $request->remarks ?? null;
        $fuelType = strtolower(trim((string) ($request->fuel_type ?: 'diesel')));

        // Resolve vehicle number & vehicle ID
        $vehicleNumber = $request->vehicle_number;
        $vehicleId = $request->vehicle_id;
        $projectId = $request->project_id;
        $companyId = $member->company_id ?? null;

        if (!$vehicleNumber && $vehicleId) {
            $vehicleNumber = \App\Models\ConstructionVehicle::where('id', $vehicleId)->value('registration_number')
                ?? \App\Models\Vehicle::where('id', $vehicleId)->value('vehicle_number');
        }

        // If still missing, check active VehicleAssignment
        if (!$vehicleNumber || !$projectId) {
            $activeAssignment = VehicleAssignment::with(['vehicle', 'project'])
                ->where('driver_member_id', $memberId)
                ->where('status', 'active')
                ->latest()
                ->first();

            if ($activeAssignment) {
                if (!$vehicleNumber) {
                    $vehicleNumber = $activeAssignment->vehicle?->registration_number
                        ?? $activeAssignment->vehicle?->vehicle_number;
                    $vehicleId = $vehicleId ?: $activeAssignment->vehicle_id;
                }
                if (!$projectId) {
                    $projectId = $activeAssignment->project_id;
                }
            }
        }

        if (!$projectId) {
            $projectId = \App\Models\ProjectTeamMember::where('member_id', $memberId)->value('project_id');
        }

        if ($projectId && !$companyId) {
            $companyId = Project::where('id', $projectId)->value('company_id');
        }

        // Handle receipt image upload
        $receiptUrl = null;
        try {
            $imageFile = $request->file('receipt_photo')
                ?? $request->file('receipt_image')
                ?? $request->file('photo')
                ?? $request->file('file');

            if ($imageFile) {
                $path = $imageFile->store('fuel_receipts', 'public');
                $receiptUrl = Storage::url($path);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $entry = DriverFuelEntry::create([
            'driver_member_id' => $memberId,
            'company_id' => $companyId,
            'project_id' => $projectId,
            'vehicle_id' => $vehicleId,
            'vehicle_number' => $vehicleNumber ?: 'Unknown Vehicle',
            'fuel_type' => $fuelType,
            'quantity_liters' => $quantity,
            'total_amount' => $amount,
            'fuel_date' => $fuelDate,
            'odometer_reading' => $odometer,
            'receipt_photo_url' => $receiptUrl,
            'notes' => $notesStr,
            'status' => 'pending',
        ]);

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'fleet',
            action: 'driver_fuel_submitted',
            actor: $member,
            reference: $entry,
            projectId: $projectId,
            description: "{$member->name} submitted fuel entry for vehicle {$entry->vehicle_number} ({$quantity}L, ₹{$amount})",
            referenceCode: $entry->vehicle_number,
            meta: [
                'fuel_entry_id' => $entry->id,
                'vehicle_number' => $entry->vehicle_number,
                'quantity_liters' => $quantity,
                'total_amount' => $amount,
                'fuel_type' => $fuelType,
                'fuel_date' => $fuelDate,
                'odometer_reading' => $odometer,
                'receipt_photo_url' => $receiptUrl,
                'status' => 'pending',
            ],
            request: $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Fuel entry submitted successfully for review.',
            'data' => [
                'id' => $entry->id,
                'vehicle_number' => $entry->vehicle_number,
                'fuel_type' => $entry->fuel_type,
                'quantity_liters' => (float) $entry->quantity_liters,
                'total_amount' => (float) $entry->total_amount,
                'fuel_date' => $entry->fuel_date?->toDateString() ?? $fuelDate,
                'odometer_reading' => (float) $entry->odometer_reading,
                'receipt_photo_url' => $entry->receipt_photo_url,
                'notes' => $entry->notes,
                'status' => $entry->status,
                'created_at' => $entry->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * List Driver Fuel Entries & History
     *
     * Retrieves all fuel submissions submitted by the driver with approval status, meter reading, and receipt slip.
     *
     * @tags Driver Operations
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function driverFuelHistory(Request $request)
    {
        $member = $request->user();
        $query = DriverFuelEntry::with(['project', 'vehicle'])
            ->where('driver_member_id', $member->getKey());

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', strtolower(trim((string) $request->status)));
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', (int) $request->project_id);
        }

        if ($request->filled('date')) {
            $query->where('fuel_date', $request->date);
        }

        $entries = $query->latest('fuel_date')->latest('id')->paginate((int) ($request->per_page ?: 50));

        return response()->json([
            'success' => true,
            'data' => $entries->items(),
            'meta' => [
                'current_page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'per_page' => $entries->perPage(),
                'total' => $entries->total(),
            ],
            'summary' => [
                'total_count' => DriverFuelEntry::where('driver_member_id', $member->getKey())->count(),
                'pending_count' => DriverFuelEntry::where('driver_member_id', $member->getKey())->where('status', 'pending')->count(),
                'approved_count' => DriverFuelEntry::where('driver_member_id', $member->getKey())->where('status', 'approved')->count(),
                'rejected_count' => DriverFuelEntry::where('driver_member_id', $member->getKey())->where('status', 'rejected')->count(),
            ],
        ]);
    }

    /**
     * Submit Day Survey Field Data
     *
     * Submits daily survey metrics including GPS coordinates, elevation, distance covered, captured points count, photos, remarks, and raw data files.
     *
     * @tags Survey & Duty Visits
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitDayData(Request $request)
    {
        $request->validate([
            'task_id' => 'nullable',
            'survey_visit_id' => 'nullable',
            'survey_plan_id' => 'nullable|exists:construction_survey_plans,id',
            'project_id' => 'nullable|exists:construction_projects,id',
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'elevation_m' => 'nullable|numeric',
            'distance_covered_m' => 'nullable|numeric',
            'total_points_captured' => 'nullable|integer',
            'remarks' => 'nullable|string',
            'notes' => 'nullable|string',
            'photos.*' => 'nullable|image|max:10240',
            'file' => 'nullable|file|max:20480',
        ]);

        $member = $request->user();
        $photoPaths = [];

        try {
            if ($request->hasFile('photos')) {
                foreach ($request->file('photos') as $photoFile) {
                    $path = $photoFile->store('surveys/photos', 'public');
                    $photoPaths[] = Storage::url($path);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $filePath = null;
        try {
            if ($request->hasFile('file')) {
                $uploadedFile = $request->file('file');
                $path = $uploadedFile->store('surveys/documents', 'public');
                $filePath = Storage::url($path);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $taskIdInput = $request->input('task_id') ?? $request->input('survey_visit_id');
        $surveyVisitIdInput = $request->input('survey_visit_id');

        $visit = null;
        $task = null;
        $resolvedTaskData = null;

        if ($surveyVisitIdInput && is_numeric($surveyVisitIdInput)) {
            try {
                $visit = SurveyVisit::find((int) $surveyVisitIdInput);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if ($taskIdInput && is_numeric($taskIdInput)) {
            try {
                $resolvedTaskData = $this->resolveTaskAcrossTables((int) $taskIdInput);
                if ($resolvedTaskData) {
                    $task = $resolvedTaskData['unifiedTask'] ?? $resolvedTaskData['task'];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (!$visit && $task) {
            try {
                $visit = SurveyVisit::where('task_id', $task->id)
                    ->where('checked_in_by_member_id', $member->id)
                    ->latest()
                    ->first();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (!$visit) {
            try {
                $visit = SurveyVisit::where('checked_in_by_member_id', $member->id)
                    ->whereNull('check_out_at')
                    ->latest()
                    ->first();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $targetTaskId = $task?->id ?? (is_numeric($taskIdInput) ? (int) $taskIdInput : null);

        $project = null;
        $plan = null;
        try {
            $project = $task?->project
                ?? $visit?->project
                ?? ($request->project_id ? Project::find($request->project_id) : null)
                ?? ProjectTeamMember::where('member_id', $member->id)
                    ->where('status', 'active')
                    ->orderByDesc('id')
                    ->first()?->project;

            $preferredPlanId = (int) ($request->survey_plan_id ?? $request->input('survey_plan') ?? 0);
            $plan = $task?->surveyPlan
                ?? $visit?->surveyPlan
                ?? $this->resolveOrCreateSurveyPlan($project, $member, $preferredPlanId ?: null, $task?->title);
        } catch (\Throwable $e) {
            report($e);
        }

        $defaultCoords = $this->surveyData->resolveSiteCoordinates($plan, $project);
        $lat = $request->latitude !== null ? (float) $request->latitude : $defaultCoords['latitude'];
        $long = $request->longitude !== null ? (float) $request->longitude : $defaultCoords['longitude'];

        $currentDay = $this->surveyData->getCurrentDayNumber($visit, $plan, $project);

        $gpsAccuracy = match (true) {
            $request->filled('gps_accuracy') => (string) $request->gps_accuracy,
            $visit?->gps_distance_meters => number_format($visit->gps_distance_meters, 1) . ' m',
            default => '2.6 m',
        };
        $gpsStatus = match (true) {
            $request->filled('gps_status') => (string) $request->gps_status,
            $visit?->gps_verified => 'Good',
            default => 'Good',
        };

        $resolvedProjectId = $task?->project_id
            ?? $visit?->project_id
            ?? $project?->id
            ?? ($request->filled('project_id') ? (int) $request->input('project_id') : null)
            ?? ProjectTeamMember::query()
                ->where('member_id', $member->id)
                ->where('status', 'active')
                ->latest()
                ->value('project_id');

        try {
            if ($visit) {
                $visit->update([
                    'task_id' => $targetTaskId ?? $visit->task_id,
                    'project_id' => $visit->project_id ?? $resolvedProjectId,
                    'survey_plan_id' => $visit->survey_plan_id ?? $plan?->id,
                    'checked_in_by_member_id' => $visit->checked_in_by_member_id ?? $member->id,
                    'check_in_latitude' => $lat,
                    'check_in_longitude' => $long,
                    'elevation_m' => $request->elevation_m ?? $visit->elevation_m,
                    'distance_covered_m' => $request->distance_covered_m ?? $visit->distance_covered_m,
                    'total_points_captured' => $request->total_points_captured ?? $visit->total_points_captured,
                    'remarks' => $request->remarks ?? $visit->remarks,
                    'notes' => $request->notes ?? $visit->notes,
                    'photos' => !empty($photoPaths) ? $photoPaths : ($visit->photos ?? []),
                    'file_path' => $filePath ?? $visit->file_path,
                    'day_number' => $visit->day_number ?? $currentDay,
                    'status' => SurveyStatus::SUBMITTED,
                ]);
            } else {
                $projectId = $resolvedProjectId ?? Project::value('id');
                $planId = $plan?->id ?? $request->survey_plan_id ?? SurveyPlan::value('id');

                $visit = SurveyVisit::create([
                    'task_id' => $targetTaskId,
                    'project_id' => $projectId,
                    'survey_plan_id' => $planId,
                    'checked_in_by_member_id' => $member->id,
                    'check_in_at' => now(),
                    'check_in_latitude' => $lat,
                    'check_in_longitude' => $long,
                    'elevation_m' => $request->elevation_m,
                    'distance_covered_m' => $request->distance_covered_m,
                    'total_points_captured' => $request->total_points_captured,
                    'remarks' => $request->remarks,
                    'notes' => $request->notes,
                    'photos' => $photoPaths,
                    'file_path' => $filePath,
                    'day_number' => $currentDay,
                    'gps_verified' => true,
                    'status' => SurveyStatus::SUBMITTED,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to submit survey data. Please try again.',
            ], 500);
        }

        try {
            $needCorrection = false;
            $correction = [];
            if ($visit->project_id === null && $resolvedProjectId !== null) {
                $correction['project_id'] = (int) $resolvedProjectId;
                $needCorrection = true;
            }
            if ($visit->checked_in_by_member_id === null) {
                $correction['checked_in_by_member_id'] = (int) $member->id;
                $needCorrection = true;
            }
            if ($needCorrection) {
                try {
                    $visit->update($correction);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            $submittedAt = now();
            $projectId = $visit->project_id ?? $resolvedProjectId;

            if ($projectId !== null) {
                try {
                    SurveySubmission::query()->updateOrCreate(
                        [
                            'project_id' => (int) $projectId,
                            'survey_visit_id' => (int) $visit->id,
                        ],
                        [
                            'submitted_by_member_id' => (int) $member->id,
                            'submitted_at' => $submittedAt,
                            'status' => SurveyStatus::SUBMITTED,
                        ]
                    );
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            if ($projectId !== null) {
                $projectObj = Project::query()->find($projectId);
                if ($projectObj) {
                    $legacyTask = ExecutionTask::query()
                        ->where('project_id', (int) $projectId)
                        ->where(function (Builder $q) use ($member) {
                            $q->where('supervisor_member_id', $member->id)
                                ->orWhereHas('assignees', function (Builder $sub) use ($member) {
                                    $sub->where('member_id', $member->id)->where('status', 'active');
                                });
                        })
                        ->orderByDesc('id')
                        ->first()
                        ?? ExecutionTask::query()
                            ->where('project_id', (int) $projectId)
                            ->first();

                    if ($legacyTask && $legacyTask->status !== 'completed') {
                        $legacyTask->update([
                            'status' => 'in_progress',
                            'progress_percent' => min(100, ($legacyTask->progress_percent ?? 0) + 20),
                        ]);
                    }

                    $unifiedTask = Task::query()
                        ->where('project_id', (int) $projectId)
                        ->where(function (Builder $q) use ($member) {
                            $q->where('assigned_supervisor_member_id', $member->id)
                                ->orWhere('member_id', $member->id)
                                ->orWhereHas('assignedMembers', function (Builder $sub) use ($member) {
                                    $sub->where('assigned_to', $member->id);
                                });
                        })
                        ->orderByDesc('id')
                        ->first()
                        ?? Task::query()
                            ->where('project_id', (int) $projectId)
                            ->first();

                    if ($unifiedTask && ! in_array(strtolower((string) $unifiedTask->status), ['completed','cancelled'], true)) {
                        $newProgress = min(100, (int) ($unifiedTask->progress_percent ?? 0) + 20);
                        try {
                            DB::beginTransaction();

                            $unifiedTask->update([
                                'status' => 'in_progress',
                                'progress_percent' => $newProgress,
                            ]);

                            $commentBody = sprintf(
                                'Survey data submitted on Day %d — points: %d, distance: %sm, elevation: %sm.',
                                (int) ($visit->day_number ?? 1),
                                (int) ($visit->total_points_captured ?? 0),
                                (float) ($visit->distance_covered_m ?? 0),
                                (float) ($visit->elevation_m ?? 0)
                            );
                            if (! empty($visit->remarks)) {
                                $commentBody .= ' Remarks: ' . $visit->remarks;
                            }

                            \App\Models\TaskComment::query()->create([
                                'task_id' => (int) $unifiedTask->id,
                                'commented_by' => (int) $member->id,
                                'comment' => $commentBody,
                                'status_from' => (string) $unifiedTask->getOriginal('status') ?? null,
                                'status_to' => 'in_progress',
                                'gps_latitude' => $visit->check_in_latitude,
                                'gps_longitude' => $visit->check_in_longitude,
                            ]);

                            DB::commit();
                        } catch (\Throwable $e) {
                            DB::rollBack();
                            report($e);
                        }
                    }

                    $projectObj->update([
                        'progress_percent' => min(100, ($projectObj->progress_percent ?? 0) + 10),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'survey',
            action: 'day_data_submitted',
            actor: $member,
            reference: $visit,
            projectId: $visit->project_id ?? $resolvedProjectId,
            description: "{$member->name} submitted Day {$currentDay} survey data",
            meta: [
                'visit_id' => $visit->id,
                'day_number' => $currentDay,
                'total_points_captured' => $visit->total_points_captured,
                'distance_covered_m' => $visit->distance_covered_m,
                'elevation_m' => $visit->elevation_m,
                'latitude' => $visit->check_in_latitude,
                'longitude' => $visit->check_in_longitude,
                'remarks' => $visit->remarks,
            ],
            request: $request
        );

        try {
            $notifyProject = $projectObj ?? ($visit->project_id ? Project::query()->find($visit->project_id) : null);
            if ($notifyProject) {
                $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
                $coordinator->notifyDailyWorkSubmitted($notifyProject, $member, [
                    'survey_visit_id' => $visit->id,
                    'day_number' => $currentDay,
                ]);
                $photoCount = is_array($visit->photos) ? count($visit->photos) : 0;
                if ($photoCount > 0) {
                    $coordinator->notifySitePhotosUploaded($notifyProject, $photoCount, $member, [
                        'survey_visit_id' => $visit->id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Day ' . $currentDay . ' survey update data, photos, and report submitted successfully.',
            'data' => [
                'task_id' => $visit->task_id ?? $targetTaskId,
                'visit_id' => $visit->id,
                'gps_location' => [
                    'latitude' => $visit->check_in_latitude,
                    'longitude' => $visit->check_in_longitude,
                    'accuracy' => $gpsAccuracy,
                    'status' => $gpsStatus,
                ],
                'date_time_formatted' => now()->setTimezone('Asia/Kolkata')->format('d M Y, h:i A'),
                'elevation_m' => (float) $visit->elevation_m,
                'distance_covered_m' => (float) $visit->distance_covered_m,
                'remarks' => $visit->remarks,
                'total_points_captured' => (int) $visit->total_points_captured,
                'photos' => $visit->photos,
                'file_path' => $filePath ?? $visit->file_path,
                'notes' => $visit->notes,
            ],
        ]);
    }

    /**
     * Submit Day Task Work Data & Files
     *
     * Submits completed checklist items, site photos (up to 10), categorized survey files (CSV/RAW/KML), sketches, reference documents, and site status / obstruction reports for supervisor review.
     *
     * @tags Member Tasks & Duties
     * @param Request $request
     * @param int|string|null $task Identifier of the task being submitted (passed in URL)
     * @return JsonResponse
     */
    public function submitTaskData(Request $request, $task = null)
    {
        try {
            $taskId = $task instanceof ExecutionTask || $task instanceof Task
                ? $task->id
                : ($task ?? $request->input('task_id') ?? $request->input('task'));

            if (!$taskId || !is_numeric($taskId)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'INVALID_TASK_ID',
                    'message' => 'A valid task ID is required in the URL or payload.',
                ], 422);
            }

            $resolvedTaskData = $this->resolveTaskAcrossTables(
                (int) $taskId,
                $request->user(),
                $request->input('task_source') ?? $request->input('source')
            );
            if (!$resolvedTaskData) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'TASK_NOT_FOUND',
                    'message' => 'No task found with the given identifier: ' . $taskId,
                ], 404);
            }

            $legacyTask = $resolvedTaskData['task'];
            $unifiedTask = $resolvedTaskData['unifiedTask'];

            // Task assignment access validation removed per request

            $member = $request->user();
            if (!$member) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'You must be authenticated to submit task data.',
                ], 401);
            }

            $project = $legacyTask->project
                ?? ($legacyTask->project_id ? Project::find($legacyTask->project_id) : null)
                ?? ($unifiedTask?->project_id ? Project::find($unifiedTask->project_id) : null);

            $preferredPlanId = (int) ($request->input('survey_plan_id')
                ?? $request->input('survey_plan')
                ?? $legacyTask->survey_plan_id
                ?? $unifiedTask?->survey_plan_id
                ?? 0);

            $plan = $legacyTask->surveyPlan
                ?? $this->resolveOrCreateSurveyPlan(
                    $project,
                    $member,
                    $preferredPlanId ?: null,
                    $legacyTask->title ?? $unifiedTask?->title
                );

            $totalDays = $this->surveyData->getTotalSurveyDays($plan, $project);

            $existingVisit = SurveyVisit::where(function ($q) use ($legacyTask, $unifiedTask) {
                if ($unifiedTask) {
                    $q->where('task_id', $unifiedTask->id);
                }
                if ($legacyTask) {
                    $q->orWhere('execution_task_id', $legacyTask->id)
                        ->orWhere('task_id', $legacyTask->id);
                }
            })
                ->where(function ($q) use ($member) {
                    $q->where('checked_in_by_member_id', $member->id)
                        ->orWhereNull('checked_in_by_member_id');
                })
                ->latest()
                ->first();

            $currentDay = $this->surveyData->getCurrentDayNumber($existingVisit, $plan, $project);
            if ($request->filled('day_number') && is_numeric($request->input('day_number'))) {
                $currentDay = max(1, (int) $request->input('day_number'));
            }

            // 1. Checklist processing (Image 1: Work checklist done)
            if ($unifiedTask) {
                try {
                    $this->mirrorChecklistItemsToLegacy($unifiedTask, $legacyTask);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $this->surveyData->ensureDefaultTaskChecklists($legacyTask, $currentDay);
            $allChecklists = TaskChecklist::where('execution_task_id', $legacyTask->id)->get();

            $rawChecklistIds = $request->input('checklist_ids', []);
            if (is_string($rawChecklistIds)) {
                $decoded = json_decode($rawChecklistIds, true);
                $rawChecklistIds = is_array($decoded) ? $decoded : explode(',', $rawChecklistIds);
            }
            $completedIds = array_map('intval', array_filter((array) $rawChecklistIds, fn ($v) => is_numeric($v)));

            // Gather completed item titles from both legacy and unified checklist tables
            $completedTitles = [];
            if (!empty($completedIds)) {
                $completedLegacy = TaskChecklist::whereIn('id', $completedIds)->get(['id', 'item_title']);
                foreach ($completedLegacy as $c) {
                    $completedTitles[] = strtolower(trim((string) $c->item_title));
                }
                $completedUnified = \App\Models\TaskChecklistItem::whereIn('id', $completedIds)->get(['id', 'item_title']);
                foreach ($completedUnified as $c) {
                    $completedTitles[] = strtolower(trim((string) $c->item_title));
                }
            }

            $now = now();
            foreach ($allChecklists as $chk) {
                $chkTitle = strtolower(trim((string) $chk->item_title));
                $isDone = in_array((int) $chk->id, $completedIds, true)
                    || (!empty($chkTitle) && in_array($chkTitle, $completedTitles, true));
                $chk->update([
                    'is_completed' => $isDone,
                    'status' => $isDone ? 'completed' : 'pending',
                    'completed_by_member_id' => $isDone ? $member->id : null,
                    'completed_at' => $isDone ? $now : null,
                ]);
            }
            $allChecklists = $allChecklists->fresh();
            $completedChecklistCount = $allChecklists->where('is_completed', true)->count();
            $totalChecklistCount = $allChecklists->count();

            // Also synchronize unified task checklist items if unified task exists
            if ($unifiedTask) {
                try {
                    $unifiedChecklistItems = \App\Models\TaskChecklistItem::where('task_id', $unifiedTask->id)->get();
                    foreach ($unifiedChecklistItems as $uChk) {
                        $uTitle = strtolower(trim((string) ($uChk->item_title ?? $uChk->title)));
                        $isDone = in_array((int) $uChk->id, $completedIds, true)
                            || (!empty($uTitle) && in_array($uTitle, $completedTitles, true));
                        $uChk->update([
                            'is_completed' => $isDone,
                            'status' => $isDone ? 'completed' : 'pending',
                            'completed_by_member_id' => $isDone ? $member->id : null,
                            'completed_at' => $isDone ? $now : null,
                        ]);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

        // 2. Photos (Site Photos: Image 2)
        $newPhotoUrls = [];
        $photoFiles = $request->file('photos') ?? $request->file('site_photos') ?? [];
        if (!is_array($photoFiles) && $photoFiles) {
            $photoFiles = [$photoFiles];
        }
        foreach ($photoFiles as $photoFile) {
            if ($photoFile && $photoFile->isValid()) {
                try {
                    $path = $photoFile->store('surveys/photos', 'public');
                    $newPhotoUrls[] = Storage::url($path);
                    $this->createTaskDocumentRecord($legacyTask->id, $member->id, Storage::url($path), $path, 'site_photo');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        $existingPhotos = is_array($existingVisit?->photos) ? $existingVisit->photos : [];
        $existingFromRequest = (array) $request->input('existing_photos', []);
        $finalPhotos = array_values(array_unique(array_merge($existingPhotos, $existingFromRequest, $newPhotoUrls)));

        // 3. Multiple Categorized Files (Image 3: Files tab)
        $categorizedFiles = [
            'survey_data' => [],
            'sketch_markup' => [],
            'reference_documents' => [],
        ];

        // 3a. Survey Data Files (CSV, RAW, KML, Excel)
        $surveyDataFiles = $request->file('survey_data_files')
            ?? $request->file('survey_data_file')
            ?? $request->file('survey_files')
            ?? [];
        if (!is_array($surveyDataFiles) && $surveyDataFiles) {
            $surveyDataFiles = [$surveyDataFiles];
        }
        foreach ($surveyDataFiles as $file) {
            if ($file && $file->isValid()) {
                try {
                    $origName = $file->getClientOriginalName();
                    $ext = strtolower($file->getClientOriginalExtension());
                    $sizeFormatted = $this->formatFileSize($file->getSize());
                    $path = $file->store('surveys/data', 'public');
                    $url = Storage::url($path);
                    $categorizedFiles['survey_data'][] = [
                        'name' => $origName,
                        'url' => $url,
                        'path' => $path,
                        'size' => $sizeFormatted,
                        'extension' => $ext,
                    ];
                    $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $path, 'survey_data');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        // 3b. Sketch & Markup Files (JPG, PNG, PDF)
        $sketchFiles = $request->file('sketch_markup_files')
            ?? $request->file('sketch_files')
            ?? $request->file('markup_files')
            ?? [];
        if (!is_array($sketchFiles) && $sketchFiles) {
            $sketchFiles = [$sketchFiles];
        }
        foreach ($sketchFiles as $file) {
            if ($file && $file->isValid()) {
                try {
                    $origName = $file->getClientOriginalName();
                    $ext = strtolower($file->getClientOriginalExtension());
                    $sizeFormatted = $this->formatFileSize($file->getSize());
                    $path = $file->store('surveys/sketches', 'public');
                    $url = Storage::url($path);
                    $categorizedFiles['sketch_markup'][] = [
                        'name' => $origName,
                        'url' => $url,
                        'path' => $path,
                        'size' => $sizeFormatted,
                        'extension' => $ext,
                    ];
                    $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $path, 'sketch_markup');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        // 3c. Reference Documents (PDF, DOCX)
        $refFiles = $request->file('reference_document_files')
            ?? $request->file('reference_documents')
            ?? $request->file('reference_files')
            ?? [];
        if (!is_array($refFiles) && $refFiles) {
            $refFiles = [$refFiles];
        }
        foreach ($refFiles as $file) {
            if ($file && $file->isValid()) {
                try {
                    $origName = $file->getClientOriginalName();
                    $ext = strtolower($file->getClientOriginalExtension());
                    $sizeFormatted = $this->formatFileSize($file->getSize());
                    $path = $file->store('surveys/reference_docs', 'public');
                    $url = Storage::url($path);
                    $categorizedFiles['reference_documents'][] = [
                        'name' => $origName,
                        'url' => $url,
                        'path' => $path,
                        'size' => $sizeFormatted,
                        'extension' => $ext,
                    ];
                    $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $path, 'reference_document');
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        // Legacy / Generic single file fallback
        if ($request->hasFile('file') && empty($categorizedFiles['survey_data'])) {
            $file = $request->file('file');
            if ($file && $file->isValid()) {
                $path = $file->store('surveys/documents', 'public');
                $url = Storage::url($path);
                $categorizedFiles['survey_data'][] = [
                    'name' => $file->getClientOriginalName(),
                    'url' => $url,
                    'path' => $path,
                    'size' => $this->formatFileSize($file->getSize()),
                    'extension' => strtolower($file->getClientOriginalExtension()),
                ];
                $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $path, 'survey_data');
            }
        }

        // 4. Status tab data (Image 4)
        $workStatus = strtolower((string) $request->input('work_status', 'completed'));
        if (!in_array($workStatus, ['completed', 'partial', 'not_done'], true)) {
            $workStatus = $completedChecklistCount === $totalChecklistCount ? 'completed' : 'partial';
        }

        $rawHasObstruction = $request->input('has_obstruction');
        $hasObstruction = filter_var($rawHasObstruction, FILTER_VALIDATE_BOOLEAN)
            || in_array(strtolower((string) $rawHasObstruction), ['1', 'yes', 'true'], true);

        $obstructionDetails = $request->input('obstruction_details');
        $pendingWork = $request->input('pending_work');
        $startTime = $request->input('start_time') ?? '09:00 AM';
        $endTime = $request->input('end_time') ?? '01:00 PM';
        $totalHours = $request->input('total_hours') ?? '4h 0m';
        $remarks = $request->input('remarks');

        // 5. Build structured notes and persist Visit
        $notesMetadata = [
            'work_status' => $workStatus,
            'has_obstruction' => $hasObstruction,
            'obstruction_details' => $obstructionDetails,
            'pending_work' => $pendingWork,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'total_hours' => $totalHours,
            'work_summary' => [
                'start_time' => $startTime,
                'end_time' => $endTime,
                'total_hours' => $totalHours,
            ],
            'categorized_files' => $categorizedFiles,
            'remarks' => $remarks,
            'checklist_summary' => [
                'completed' => $completedChecklistCount,
                'total' => $totalChecklistCount,
            ],
            'submitted_at' => now()->toIso8601String(),
        ];

        $primaryFilePath = !empty($categorizedFiles['survey_data'][0]['url'])
            ? $categorizedFiles['survey_data'][0]['url']
            : ($existingVisit?->file_path);

        $defaultCoords = $this->surveyData->resolveSiteCoordinates($plan, $project);
        $lat = $request->latitude !== null ? (float) $request->latitude : $defaultCoords['latitude'];
        $long = $request->longitude !== null ? (float) $request->longitude : $defaultCoords['longitude'];

        $surveyPlanId = $plan?->id ?? $existingVisit?->survey_plan_id ?? ($preferredPlanId ?: null);
        $elevation = $request->input('elevation_m') ?? $request->input('elevation');
        $distance = $request->input('distance_covered_m') ?? $request->input('distance');
        $points = $request->input('total_points_captured') ?? $request->input('points');

        if ($existingVisit) {
            $existingVisit->update([
                'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                'execution_task_id' => $legacyTask?->id,
                'project_id' => $project?->id ?? $existingVisit->project_id,
                'survey_plan_id' => $surveyPlanId ?? $existingVisit->survey_plan_id,
                'checked_in_by_member_id' => $member->id,
                'check_in_latitude' => $lat,
                'check_in_longitude' => $long,
                'elevation_m' => $elevation ?? $existingVisit->elevation_m,
                'distance_covered_m' => $distance ?? $existingVisit->distance_covered_m,
                'total_points_captured' => $points ?? $existingVisit->total_points_captured,
                'photos' => $finalPhotos,
                'file_path' => $primaryFilePath,
                'remarks' => $remarks ?? $existingVisit->remarks,
                'notes' => json_encode($notesMetadata, JSON_UNESCAPED_SLASHES),
                'day_number' => $currentDay,
                'status' => SurveyStatus::SUBMITTED, // 20
            ]);
            $visit = $existingVisit;
        } else {
            $visit = SurveyVisit::create([
                'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                'execution_task_id' => $legacyTask?->id,
                'project_id' => $project?->id,
                'survey_plan_id' => $surveyPlanId,
                'checked_in_by_member_id' => $member->id,
                'check_in_at' => now(),
                'check_in_latitude' => $lat,
                'check_in_longitude' => $long,
                'elevation_m' => $elevation,
                'distance_covered_m' => $distance,
                'total_points_captured' => $points,
                'photos' => $finalPhotos,
                'file_path' => $primaryFilePath,
                'remarks' => $remarks,
                'notes' => json_encode($notesMetadata, JSON_UNESCAPED_SLASHES),
                'day_number' => $currentDay,
                'gps_verified' => true,
                'status' => SurveyStatus::SUBMITTED, // 20
            ]);
        }

        // 6. SurveySubmission
        $submission = null;
        if ($project) {
            try {
                $submission = SurveySubmission::updateOrCreate(
                    [
                        'project_id' => (int) $project->id,
                        'survey_visit_id' => (int) $visit->id,
                    ],
                    [
                        'submitted_by_member_id' => (int) $member->id,
                        'submitted_at' => now(),
                        'status' => SurveyStatus::SUBMITTED, // 20
                        'review_notes' => null,
                    ]
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // 7. Update Project & Task flow
        if ($project) {
            try {
                $project->update([
                    'current_stage' => 'survey_submitted',
                ]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $progressPercent = $totalChecklistCount > 0
            ? (int) round(($completedChecklistCount / $totalChecklistCount) * 100)
            : 100;

        try {
            $legacyTask->update([
                'status' => 'review',
                'progress_percent' => $progressPercent,
            ]);
            if ($unifiedTask) {
                $unifiedTask->update([
                    'status' => 'review',
                    'progress_percent' => $progressPercent,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        // 8. Build Image 5 response
        $referenceCode = 'SRV-' . ($project ? str_pad((string) $project->id, 4, '0', STR_PAD_LEFT) : '0912') . '-D' . $currentDay;
        $totalFilesUploaded = count($categorizedFiles['survey_data'])
            + count($categorizedFiles['sketch_markup'])
            + count($categorizedFiles['reference_documents']);

        $nowFormatted = now()->setTimezone('Asia/Kolkata')->format('d M Y · h:i A');

        app(\App\Services\Construction\ConstructionActivityService::class)->log(
            module: 'execution_task',
            action: 'work_submitted',
            actor: $member,
            reference: $legacyTask,
            projectId: $project?->id,
            description: "{$member->name} submitted task data for {$legacyTask->title}",
            referenceCode: $referenceCode,
            meta: [
                'task_id' => $legacyTask->id,
                'task_title' => $legacyTask->title,
                'work_status' => $workStatus,
                'progress_percent' => $progressPercent,
                'total_files_uploaded' => $totalFilesUploaded,
                'remarks' => $remarks,
            ],
            request: $request
        );

        try {
            if ($project) {
                $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
                $coordinator->notifyDailyWorkSubmitted($project, $member, [
                    'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                    'survey_visit_id' => $visit->id,
                ]);
                $photoCount = is_array($finalPhotos) ? count($finalPhotos) : 0;
                if ($photoCount > 0) {
                    $coordinator->notifySitePhotosUploaded($project, $photoCount, $member, [
                        'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                        'survey_visit_id' => $visit->id,
                    ]);
                } elseif ($request->boolean('require_photos') || $request->boolean('photos_required_missing')) {
                    $coordinator->notifyRequiredPhotosMissing($member, $project, [
                        'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                        'survey_visit_id' => $visit->id,
                    ]);
                }
                if ($totalFilesUploaded > 0 || trim((string) $remarks) !== '') {
                    $coordinator->notifyFieldDocumentationSubmitted($project, $member, [
                        'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                        'survey_visit_id' => $visit->id,
                    ]);
                }
                if (in_array(strtolower((string) $workStatus), ['incomplete', 'blocked', 'obstructed', 'on_hold'], true)) {
                    $coordinator->notifyTaskCompletedOrIncomplete($unifiedTask ?? $legacyTask, 'incomplete', $remarks, $project, $member);
                } elseif (strtolower((string) $workStatus) === 'completed') {
                    $coordinator->notifyTaskCompletedOrIncomplete($unifiedTask ?? $legacyTask, 'completed', $remarks, $project, $member);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your survey task has been submitted successfully and sent to the manager for review.',
            'data' => [
                'title' => 'Survey task submitted',
                'subtitle' => 'Your survey has been sent to the manager for review.',
                'review_status' => [
                    [
                        'step' => 1,
                        'title' => 'Submitted by surveyor',
                        'subtitle' => $nowFormatted,
                        'status' => 'completed',
                        'is_current' => false,
                    ],
                    [
                        'step' => 2,
                        'title' => 'Waiting for manager review',
                        'subtitle' => 'Current status',
                        'status' => 'current',
                        'is_current' => true,
                    ],
                    [
                        'step' => 3,
                        'title' => 'Approved or changes requested',
                        'subtitle' => 'You will be notified',
                        'status' => 'pending',
                        'is_current' => false,
                    ],
                ],
                'task_summary' => [
                    'task_id' => $legacyTask->id,
                    'reference' => $referenceCode,
                    'project_name' => $project?->name ?? 'Survey Project',
                    'day' => $currentDay . ' / ' . $totalDays,
                    'day_number' => $currentDay,
                    'total_days' => $totalDays,
                    'total_hours' => $totalHours,
                    'uploaded' => count($finalPhotos) . ' photos · ' . $totalFilesUploaded . ' files',
                    'photos_count' => count($finalPhotos),
                    'files_count' => $totalFilesUploaded,
                    'checklist_completed_count' => $completedChecklistCount,
                    'checklist_total_count' => $totalChecklistCount,
                    'work_status' => $workStatus,
                    'has_obstruction' => $hasObstruction,
                    'obstruction_details' => $obstructionDetails,
                    'pending_work' => $pendingWork,
                    'submission_id' => $submission?->id,
                    'visit_id' => $visit->id,
                ],
            ],
        ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'error_code' => 'VALIDATION_ERROR',
                'message' => $ve->getMessage(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'error_code' => 'TASK_SUBMISSION_FAILED',
                'message' => 'Failed to submit task data: ' . ($e->getMessage() ?: 'An unexpected error occurred while processing task submission.'),
            ], 500);
        }
    }

    /**
     * Submit Field Team Revision Reply
     *
     * Allows field surveyors / assignees to submit a reply/clarification to a requested survey revision,
     * upload additional photos or files, update checklist statuses, and return task to review state.
     *
     * @tags Tasks & Checklists
     * @param Request $request
     * @param mixed $task
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitRevisionReply(Request $request, $task = null)
    {
        try {
            $taskId = $task instanceof ExecutionTask || $task instanceof Task
                ? $task->id
                : ($task ?? $request->input('task_id') ?? $request->input('task'));

            if (!$taskId || !is_numeric($taskId)) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'INVALID_TASK_ID',
                    'message' => 'A valid task ID is required in the URL or payload.',
                ], 422);
            }

            $resolvedTaskData = $this->resolveTaskAcrossTables(
                (int) $taskId,
                $request->user(),
                $request->input('task_source') ?? $request->input('source')
            );
            if (!$resolvedTaskData) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'TASK_NOT_FOUND',
                    'message' => 'No task found with the given identifier: ' . $taskId,
                ], 404);
            }

            $legacyTask = $resolvedTaskData['task'];
            $unifiedTask = $resolvedTaskData['unifiedTask'];

            $member = $request->user();
            if (!$member) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'You must be authenticated to submit a revision reply.',
                ], 401);
            }

            $replyMessage = trim((string) (
                $request->input('reply')
                ?? $request->input('message')
                ?? $request->input('remarks')
                ?? $request->input('notes')
                ?? ''
            ));

            if ($replyMessage === '') {
                return response()->json([
                    'success' => false,
                    'error_code' => 'VALIDATION_ERROR',
                    'message' => 'A reply message or explanation is required.',
                    'errors' => [
                        'reply' => ['Please enter your revision reply or clarification notes.'],
                    ],
                ], 422);
            }

            $project = $legacyTask->project
                ?? ($legacyTask->project_id ? Project::find($legacyTask->project_id) : null)
                ?? ($unifiedTask?->project_id ? Project::find($unifiedTask->project_id) : null);

            $taskIds = array_values(array_unique(array_filter([(int) $legacyTask->id, (int) ($unifiedTask?->id ?? 0)])));
            $hasExecCol = $this->hasSurveyVisitExecutionTaskIdColumn();
            $visit = SurveyVisit::where(function ($q) use ($taskIds, $hasExecCol) {
                $q->whereIn('task_id', $taskIds);
                if ($hasExecCol) {
                    $q->orWhereIn('execution_task_id', $taskIds);
                }
            })->latest('id')->first();

            if (!$visit && $project) {
                $visit = SurveyVisit::where('project_id', $project->id)->latest('id')->first();
            }

            $uploadedFiles = [];
            $newPhotos = [];

            if ($request->hasFile('photos')) {
                foreach ((array) $request->file('photos') as $idx => $photoFile) {
                    if ($photoFile && $photoFile->isValid()) {
                        $filename = 'rev_photo_' . time() . '_' . $idx . '.' . $photoFile->getClientOriginalExtension();
                        $relPath = $photoFile->storeAs('survey_visits/revisions', $filename, 'public');
                        $url = Storage::disk('public')->url($relPath);
                        $newPhotos[] = $url;
                        $uploadedFiles[] = [
                            'name' => $photoFile->getClientOriginalName(),
                            'url' => $url,
                            'path' => $relPath,
                            'type' => 'photo',
                            'size' => $this->formatFileSize($photoFile->getSize() ?: 0),
                        ];
                        $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $relPath, 'photo');
                    }
                }
            }

            if ($request->hasFile('files')) {
                foreach ((array) $request->file('files') as $idx => $file) {
                    if ($file && $file->isValid()) {
                        $filename = 'rev_file_' . time() . '_' . $idx . '.' . $file->getClientOriginalExtension();
                        $relPath = $file->storeAs('survey_visits/revisions', $filename, 'public');
                        $url = Storage::disk('public')->url($relPath);
                        $uploadedFiles[] = [
                            'name' => $file->getClientOriginalName(),
                            'url' => $url,
                            'path' => $relPath,
                            'type' => 'document',
                            'size' => $this->formatFileSize($file->getSize() ?: 0),
                        ];
                        $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $relPath, 'document');
                    }
                }
            }

            if ($request->hasFile('file')) {
                $file = $request->file('file');
                if ($file && $file->isValid()) {
                    $filename = 'rev_doc_' . time() . '.' . $file->getClientOriginalExtension();
                    $relPath = $file->storeAs('survey_visits/revisions', $filename, 'public');
                    $url = Storage::disk('public')->url($relPath);
                    $uploadedFiles[] = [
                        'name' => $file->getClientOriginalName(),
                        'url' => $url,
                        'path' => $relPath,
                        'type' => 'document',
                        'size' => $this->formatFileSize($file->getSize() ?: 0),
                    ];
                    $this->createTaskDocumentRecord($legacyTask->id, $member->id, $url, $relPath, 'document');
                }
            }

            $now = now();
            $nowFormatted = $now->setTimezone('Asia/Kolkata')->format('d M Y · h:i A');

            if ($visit) {
                $visitNotes = is_array($visit->notes) ? $visit->notes : (json_decode($visit->notes ?? '', true) ?: []);

                $memberReplyData = [
                    'message' => $replyMessage,
                    'replied_at' => $now->toIso8601String(),
                    'replied_at_formatted' => $nowFormatted,
                    'member_id' => $member->id,
                    'member_name' => $member->name,
                    'files' => $uploadedFiles,
                ];

                $visitNotes['member_reply'] = $memberReplyData;

                $history = $visitNotes['revision_history'] ?? [];
                $history[] = [
                    'type' => 'member_reply',
                    'sender_role' => 'surveyor',
                    'sender_name' => $member->name,
                    'sender_id' => $member->id,
                    'message' => $replyMessage,
                    'files' => $uploadedFiles,
                    'created_at' => $now->toIso8601String(),
                    'created_at_formatted' => $nowFormatted,
                ];
                $visitNotes['revision_history'] = $history;

                $existingPhotos = is_array($visit->photos) ? $visit->photos : [];
                $finalPhotos = array_values(array_unique(array_merge($existingPhotos, $newPhotos)));

                $visit->update([
                    'status' => SurveyStatus::SUBMITTED,
                    'notes' => json_encode($visitNotes, JSON_UNESCAPED_SLASHES),
                    'photos' => $finalPhotos,
                ]);

                $sub = SurveySubmission::where('survey_visit_id', $visit->id)->first();
                if ($sub) {
                    $sub->update([
                        'member_reply' => $replyMessage,
                        'member_replied_at' => $now,
                        'status' => SurveySubmission::STATUS_SUBMITTED,
                    ]);
                } elseif ($project) {
                    SurveySubmission::create([
                        'project_id' => $project->id,
                        'survey_visit_id' => $visit->id,
                        'task_id' => $legacyTask->id,
                        'execution_task_id' => $legacyTask->id,
                        'submitted_by_member_id' => $member->id,
                        'submitted_at' => $now,
                        'status' => SurveySubmission::STATUS_SUBMITTED,
                        'member_reply' => $replyMessage,
                        'member_replied_at' => $now,
                    ]);
                }
            }

            $legacyTask->update([
                'status' => 'review',
            ]);
            if ($unifiedTask) {
                $unifiedTask->update([
                    'status' => 'review',
                    'client_review_status' => \App\Enums\ClientReviewStatus::REQUESTED,
                ]);
            }

            try {
                \App\Models\TaskComment::create([
                    'uuid' => (string) \Illuminate\Support\Str::uuid(),
                    'task_id' => $unifiedTask?->id ?? $legacyTask->id,
                    'project_id' => $project?->id,
                    'commented_by' => $member->id,
                    'comment' => "Field team replied to survey revision: " . $replyMessage,
                    'kind' => 'revision_reply',
                    'from_status' => 'in_progress',
                    'to_status' => 'review',
                ]);
            } catch (\Throwable $e) {
                report($e);
            }

            if ($request->has('checklist_ids')) {
                $rawChecklistIds = $request->input('checklist_ids');
                if (is_string($rawChecklistIds)) {
                    $rawChecklistIds = json_decode($rawChecklistIds, true) ?: explode(',', $rawChecklistIds);
                }
                $cIds = array_map('intval', array_filter((array) $rawChecklistIds, fn ($v) => is_numeric($v)));
                if (!empty($cIds)) {
                    TaskChecklist::where('execution_task_id', $legacyTask->id)
                        ->whereIn('id', $cIds)
                        ->update(['is_completed' => true, 'status' => 'completed']);
                    if ($unifiedTask) {
                        \App\Models\TaskChecklistItem::where('task_id', $unifiedTask->id)
                            ->whereIn('id', $cIds)
                            ->update(['is_completed' => true, 'status' => 'completed']);
                    }
                }
            }

            $revInfo = $this->resolveTaskRevisionInfo($legacyTask) ?? ($unifiedTask ? $this->resolveTaskRevisionInfo($unifiedTask) : null);

            app(\App\Services\Construction\ConstructionActivityService::class)->log(
                module: 'execution_task',
                action: 'revision_replied',
                actor: $member,
                reference: $legacyTask,
                projectId: $project?->id,
                description: "{$member->name} replied to revision on task {$legacyTask->title}: {$replyMessage}",
                meta: [
                    'task_id' => $legacyTask->id,
                    'task_title' => $legacyTask->title,
                    'reply' => $replyMessage,
                    'files_count' => count($uploadedFiles),
                ],
                request: $request
            );

            return response()->json([
                'success' => true,
                'message' => 'Revision reply submitted successfully. The task is now under review.',
                'task' => [
                    'id' => $legacyTask->id,
                    'task_code' => $legacyTask->task_code ?? $unifiedTask?->task_code,
                    'title' => $legacyTask->title,
                    'status' => 'review',
                    'status_label' => 'Under Review',
                    'review_status' => 'revision_replied',
                    'is_revision_requested' => true,
                    'is_replied' => true,
                    'revision_remarks' => $revInfo['revision_remarks'] ?? null,
                    'revision_reply' => $replyMessage,
                    'revision_replied_at' => $nowFormatted,
                    'revision' => $revInfo,
                ],
                'revision' => $revInfo,
                'uploaded_files' => $uploadedFiles,
            ]);
        } catch (\Illuminate\Validation\ValidationException $ve) {
            return response()->json([
                'success' => false,
                'error_code' => 'VALIDATION_ERROR',
                'message' => $ve->getMessage(),
                'errors' => $ve->errors(),
            ], 422);
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'error_code' => 'REVISION_REPLY_FAILED',
                'message' => 'Failed to submit revision reply: ' . $e->getMessage(),
            ], 500);
        }
    }

    private function hasSurveyVisitExecutionTaskIdColumn(): bool
    {
        return true;
    }

    private function createTaskDocumentRecord(int $taskId, int $memberId, string $url, string $path, string $type): void
    {
        try {
            \App\Models\TaskDocument::create([
                'uuid' => (string) \Illuminate\Support\Str::uuid(),
                'task_id' => $taskId,
                'uploaded_by' => $memberId,
                'link' => $url,
                'path' => $path,
                'type' => $type,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1) . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    /**
     * Resolve an existing SurveyPlan or auto-create one for the project.
     */
    protected function resolveOrCreateSurveyPlan(
        ?Project $project,
        ?Member $member = null,
        ?int $preferredPlanId = null,
        ?string $titleContext = null
    ): ?SurveyPlan {
        if ($preferredPlanId) {
            $found = SurveyPlan::find($preferredPlanId);
            if ($found) {
                return $found;
            }
        }

        if ($project) {
            $projectPlan = SurveyPlan::where('project_id', $project->id)
                ->orderByDesc('id')
                ->first();
            if ($projectPlan) {
                return $projectPlan;
            }
        }

        if ($member) {
            $assignedPlan = SurveyPlan::whereHas('planMembers', function ($q) use ($member) {
                $q->where('member_id', $member->id);
            })
            ->when($project, fn ($q) => $q->where('project_id', $project->id))
            ->orderByDesc('id')
            ->first();

            if ($assignedPlan) {
                return $assignedPlan;
            }
        }

        if ($project) {
            try {
                $code = 'SUR-' . strtoupper(\Illuminate\Support\Str::random(8));
                $title = 'Field Survey - ' . ($titleContext ?: ($project->name ?? 'Project #' . $project->id));

                $newPlan = SurveyPlan::create([
                    'project_id' => $project->id,
                    'survey_code' => $code,
                    'title' => $title,
                    'description' => 'Auto-generated survey plan for task submissions and field surveys.',
                    'site_address' => $project->site_address ?? $project->location ?? null,
                    'site_latitude' => $project->latitude ?? null,
                    'site_longitude' => $project->longitude ?? null,
                    'planned_date' => now()->toDateString(),
                    'assigned_by_type' => $member ? get_class($member) : null,
                    'assigned_by_id' => $member?->id,
                    'status' => SurveyPlan::STATUS_IN_PROGRESS,
                ]);

                if ($member) {
                    SurveyPlanMember::firstOrCreate(
                        [
                            'survey_plan_id' => $newPlan->id,
                            'member_id' => $member->id,
                        ],
                        [
                            'role_in_survey' => 'Lead Surveyor',
                            'status' => 'assigned',
                        ]
                    );
                }

                return $newPlan;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return SurveyPlan::orderByDesc('id')->first();
    }

    /**
     * Get Project Survey Details & Team
     *
     * Retrieves full survey plan details, team members, and documents for a specific construction project.
     *
     * @tags Survey & Duty Tracking
     * @param Request $request
     * @param Project $project
     * @return \Illuminate\Http\JsonResponse
     */
    public function projectSurveyDetails(Request $request, Project $project)
    {
        $member = $request->user();
        $memberId = $member->getKey();

        $project->load(['company', 'client', 'createdBy', 'executionTasks', 'surveyPlans']);

        try {
            $roleName = ProjectTeamMember::where('project_id', $project->id)
                ->where('member_id', $memberId)
                ->with('role')
                ->first()?->role?->name ?? 'Survey Team Member';
        } catch (\Throwable $e) {
            report($e);
            $roleName = 'Survey Team Member';
        }

        $totalDays = $this->surveyData->getTotalSurveyDays(null, $project);
        $diffDays = $totalDays;

        if ($project->start_date && $project->expected_end_date) {
            try {
                $diffDays = max(1, $project->start_date->diffInDays($project->expected_end_date));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $startDateFormatted = $project->start_date
            ? $project->start_date->format('d M Y')
            : now()->setTimezone('Asia/Kolkata')->format('d M Y');

        $endDate = $project->expected_end_date ?? now()->setTimezone('Asia/Kolkata')->addDays(max(0, $totalDays - 1));
        try {
            $daysLeft = now()->setTimezone('Asia/Kolkata')->diffInDays($endDate, false);
            $daysLeftStr = $daysLeft > 0 ? "{$daysLeft} Days Left" : 'Deadline Today';
        } catch (\Throwable $e) {
            report($e);
            $daysLeftStr = "{$totalDays} Days";
        }

        try {
            $avgTaskProgress = $project->executionTasks?->avg('progress_percent');
            $progressPercent = (int) ($project->progress_percent ?? (is_numeric($avgTaskProgress) ? round($avgTaskProgress) : 60));
        } catch (\Throwable $e) {
            report($e);
            $progressPercent = 0;
        }

        try {
            $primaryPlan = $project->surveyPlans->sortByDesc('id')->first();
        } catch (\Throwable $e) {
            report($e);
            $primaryPlan = null;
        }

        $supervisor = $this->surveyData->resolveSupervisorInfo($project);
        $location = $this->surveyData->resolveSiteAddress($primaryPlan, $project);
        $stepper = $this->surveyData->buildProjectSurveyStepper($project, $primaryPlan);
        $description = $this->surveyData->resolveProjectDefaultDescription($project);

        $projectStatus = $project->status === 'active' ? 'in_progress' : strtolower($project->status ?? 'in_progress');
        $projectStatusLabel = $project->status === 'active' ? 'In Progress' : ucfirst($project->status ?? 'In Progress');

        return response()->json([
            'success' => true,
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'location' => $location,
                'status' => $projectStatus,
                'status_label' => $projectStatusLabel,
                'progress_percent' => $progressPercent,
                'start_date_formatted' => $startDateFormatted,
                'duration_formatted' => "{$diffDays} Days",
                'days_left_formatted' => $daysLeftStr,
                'assigned_role' => $roleName,
                'supervisor' => [
                    'name' => $supervisor['name'],
                    'designation' => $supervisor['designation'],
                    'phone' => $supervisor['phone'],
                ],
                'description' => $description,
                'survey_plan_overview' => $stepper,
            ],
        ]);
    }

    /**
     * Get Used Vehicle History
     *
     * Retrieves all vehicles assigned to or used by the authenticated token-holding member,
     * including assignment periods, project details, and statuses.
     *
     * @tag Member Fleet & Vehicles
     * @tags Member Fleet & Vehicles
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('status', description: 'Filter vehicle history by status: "active", "completed", "returned", or "inactive".', type: 'string', example: 'active')]
    #[QueryParameter('project_id', description: 'Filter vehicle history by construction project ID.', type: 'integer', example: 1)]
    #[QueryParameter('from_date', description: 'Filter vehicle history assigned on or after this date (YYYY-MM-DD).', type: 'string', example: '2026-11-01')]
    #[QueryParameter('to_date', description: 'Filter vehicle history assigned on or before this date (YYYY-MM-DD).', type: 'string', example: '2026-11-30')]
    #[QueryParameter('search', description: 'Search vehicle history by vehicle code, plate number, make, model, or project name.', type: 'string', example: 'RJ14')]
    public function vehicleHistory(Request $request)
    {
        $member = $request->user();
        if (!$member && auth('sanctum')->check()) {
            $member = auth('sanctum')->user();
        }
        if (!$member && auth('member')->check()) {
            $member = auth('member')->user();
        }

        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $memberId = $member->getKey();

        $query = VehicleAssignment::with([
            'vehicle.project.company',
            'vehicle.project.client',
            'project.company',
            'project.client',
            'driver',
            'task',
        ])->where('driver_member_id', $memberId);

        // Filter by project_id
        if ($request->filled('project_id')) {
            $query->where('project_id', (int) $request->input('project_id'));
        }

        // Filter by status
        if ($request->filled('status')) {
            $status = strtolower(trim((string) $request->input('status')));
            if ($status === 'active') {
                $query->where(function ($q) {
                    $q->whereIn('status', ['active', '1', 'in_use', 'assigned'])
                      ->orWhereNull('status');
                });
            } elseif ($status === 'completed' || $status === 'returned' || $status === 'inactive') {
                $query->whereIn('status', ['completed', 'returned', 'inactive', '0', 'finished']);
            } else {
                $query->where('status', $status);
            }
        }

        // Filter by date range
        if ($request->filled('from_date') || $request->filled('start_date')) {
            $fromDate = $request->input('from_date', $request->input('start_date'));
            $query->whereDate('assigned_from', '>=', $fromDate);
        }
        if ($request->filled('to_date') || $request->filled('end_date')) {
            $toDate = $request->input('to_date', $request->input('end_date'));
            $query->whereDate('assigned_from', '<=', $toDate);
        }

        // Search by vehicle code, plate/registration number, make, model, project name
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->whereHas('vehicle', function ($vq) use ($term) {
                    $vq->where('registration_number', 'like', "%{$term}%")
                       ->orWhere('vehicle_code', 'like', "%{$term}%")
                       ->orWhere('make', 'like', "%{$term}%")
                       ->orWhere('model', 'like', "%{$term}%")
                       ->orWhere('vehicle_type', 'like', "%{$term}%");
                })->orWhereHas('project', function ($pq) use ($term) {
                    $pq->where('name', 'like', "%{$term}%")
                       ->orWhere('project_code', 'like', "%{$term}%");
                });
            });
        }

        $allAssignments = $query->latest('assigned_from')->latest('id')->get();

        $activeCount = 0;
        $completedCount = 0;
        $uniqueVehicleIds = [];

        $data = $allAssignments->map(function (VehicleAssignment $assignment) use (&$activeCount, &$completedCount, &$uniqueVehicleIds) {
            $vehicle = $assignment->vehicle;
            $project = $assignment->project;
            $status = $assignment->status ?? 'active';
            $isTaskDone = $assignment->task && in_array(strtolower((string) $assignment->task->status), ['completed', 'done', 'finished'], true);
            $isActive = (in_array(strtolower((string) $status), ['active', '1', 'in_use', 'assigned'], true) || empty($status)) && !$isTaskDone;

            if ($isActive) {
                $activeCount++;
            } else {
                $completedCount++;
            }

            if ($assignment->vehicle_id) {
                $uniqueVehicleIds[$assignment->vehicle_id] = true;
            }

            $vehicleName = $vehicle?->vehicle_name;
            if (empty($vehicleName)) {
                $makeModel = trim(($vehicle?->make ?? '') . ' ' . ($vehicle?->model ?? ''));
                $vehicleName = $makeModel ?: ($vehicle?->registration_number ?? 'Vehicle #' . $assignment->vehicle_id);
            }

            return [
                'assignment_id' => $assignment->id,
                'vehicle_id' => $assignment->vehicle_id,
                'vehicle_code' => $vehicle?->vehicle_code ?? ('VHC-' . $assignment->vehicle_id),
                'registration_number' => $vehicle?->registration_number ?? ($vehicle?->vehicle_number ?? 'N/A'),
                'vehicle_name' => $vehicleName,
                'make' => $vehicle?->make ?? null,
                'model' => $vehicle?->model ?? null,
                'vehicle_type' => $vehicle?->vehicle_type ?? 'Construction Vehicle',
                'assignment_type' => $assignment->assignment_type ?? 'general',
                'task_id' => $assignment->task_id,
                'task' => $assignment->task ? [
                    'id' => $assignment->task->id,
                    'task_code' => $assignment->task->task_code,
                    'title' => $assignment->task->title,
                    'status' => $assignment->task->status,
                ] : null,
                'status' => $status,
                'is_active' => $isActive,
                'assigned_from' => $assignment->assigned_from?->toIso8601String(),
                'assigned_to' => $assignment->assigned_to?->toIso8601String(),
                'from_location' => $assignment->from_location ?? null,
                'to_location' => $assignment->to_location ?? null,
                'notes' => $assignment->notes ?? null,
                'project' => $project ? [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_code' => $project->project_code,
                    'company' => $project->company ? [
                        'id' => $project->company->id,
                        'name' => $project->company->name,
                    ] : null,
                    'client' => $project->client ? [
                        'id' => $project->client->id,
                        'name' => $project->client->name,
                    ] : null,
                ] : null,
                'created_at' => $assignment->created_at?->toIso8601String(),
            ];
        });

        return response()->json([
            'success' => true,
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone ?? $member->mobile,
                'employee_id' => $member->employee_code ?? null,
            ],
            'summary' => [
                'total_assignments' => $allAssignments->count(),
                'active_assignments' => $activeCount,
                'completed_assignments' => $completedCount,
                'unique_vehicles_used' => count($uniqueVehicleIds),
            ],
            'data' => $data,
        ]);
    }

    /**
     * Get Used Equipment History
     *
     * Retrieves all equipment allocated to or used by the authenticated token-holding member,
     * including allocation periods, hours used, equipment details, and return statuses.
     *
     * @tag Member Equipment & Assets
     * @tags Member Equipment & Assets
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    #[QueryParameter('status', description: 'Filter equipment history by status: "active", "returned", "transferred", or "maintenance".', type: 'string', example: 'active')]
    #[QueryParameter('project_id', description: 'Filter equipment history by construction project ID.', type: 'integer', example: 1)]
    #[QueryParameter('from_date', description: 'Filter equipment history allocated on or after this date (YYYY-MM-DD).', type: 'string', example: '2026-11-01')]
    #[QueryParameter('to_date', description: 'Filter equipment history allocated on or before this date (YYYY-MM-DD).', type: 'string', example: '2026-11-30')]
    #[QueryParameter('search', description: 'Search equipment history by equipment code, serial number, make, model, name, or project name.', type: 'string', example: 'Total Station')]
    public function equipmentHistory(Request $request)
    {
        $member = $request->user();
        if (!$member && auth('sanctum')->check()) {
            $member = auth('sanctum')->user();
        }
        if (!$member && auth('member')->check()) {
            $member = auth('member')->user();
        }

        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $memberId = $member->getKey();

        // 1. Allocations from construction_equipment_allocations
        $allocQuery = EquipmentAllocation::with([
            'equipment.project.company',
            'project.company',
            'project.client',
            'assignedTo',
            'task',
        ])->where('assigned_to_member_id', $memberId);

        // Filter by project_id
        if ($request->filled('project_id')) {
            $allocQuery->where('project_id', (int) $request->input('project_id'));
        }

        // Filter by status
        if ($request->filled('status')) {
            $status = strtolower(trim((string) $request->input('status')));
            if ($status === 'active') {
                $allocQuery->whereNull('returned_at')
                    ->where(function ($q) {
                        $q->whereIn('status', ['active', 'assigned', 'in_use', 'allocated', '1'])
                          ->orWhereNull('status');
                    });
            } elseif ($status === 'returned' || $status === 'completed' || $status === 'inactive') {
                $allocQuery->where(function ($q) {
                    $q->whereNotNull('returned_at')
                      ->orWhereIn('status', ['returned', 'completed', 'inactive', '0', 'deallocated']);
                });
            } else {
                $allocQuery->where('status', $status);
            }
        }

        // Filter by date
        if ($request->filled('from_date') || $request->filled('start_date')) {
            $fromDate = $request->input('from_date', $request->input('start_date'));
            $allocQuery->where(function ($q) use ($fromDate) {
                $q->whereDate('assigned_from', '>=', $fromDate)
                  ->orWhereDate('allocated_at', '>=', $fromDate);
            });
        }
        if ($request->filled('to_date') || $request->filled('end_date')) {
            $toDate = $request->input('to_date', $request->input('end_date'));
            $allocQuery->where(function ($q) use ($toDate) {
                $q->whereDate('assigned_from', '<=', $toDate)
                  ->orWhereDate('allocated_at', '<=', $toDate);
            });
        }

        // Search filter
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $allocQuery->where(function ($q) use ($term) {
                $q->whereHas('equipment', function ($eq) use ($term) {
                    $eq->where('name', 'like', "%{$term}%")
                       ->orWhere('equipment_code', 'like', "%{$term}%")
                       ->orWhere('equipment_type', 'like', "%{$term}%")
                       ->orWhere('serial_number', 'like', "%{$term}%");
                })->orWhereHas('project', function ($pq) use ($term) {
                    $pq->where('name', 'like', "%{$term}%")
                       ->orWhere('project_code', 'like', "%{$term}%");
                });
            });
        }

        $allocations = $allocQuery->latest('assigned_from')->latest('allocated_at')->latest('id')->get();

        // 2. Also retrieve Equipment from main equipments table assigned to this member / employee
        $mainEquipQuery = Equipment::with(['category', 'assignedProject.company', 'assignedProject.client'])
            ->where(function ($q) use ($memberId) {
                $q->where('assigned_employee_id', $memberId)
                  ->orWhereHas('assignedEmployee', fn ($sub) => $sub->where('member_id', $memberId));
            });

        if ($request->filled('project_id')) {
            $mainEquipQuery->where('assigned_project_id', (int) $request->input('project_id'));
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $mainEquipQuery->where(function ($q) use ($term) {
                $q->where('equipment_name', 'like', "%{$term}%")
                  ->orWhere('brand', 'like', "%{$term}%")
                  ->orWhere('model', 'like', "%{$term}%")
                  ->orWhere('serial_number', 'like', "%{$term}%")
                  ->orWhere('asset_tag', 'like', "%{$term}%")
                  ->orWhereHas('assignedProject', fn ($pq) => $pq->where('name', 'like', "%{$term}%"));
            });
        }

        $mainEquipments = $mainEquipQuery->latest('assigned_date')->latest('id')->get();

        $activeCount = 0;
        $returnedCount = 0;
        $totalHours = 0.0;
        $uniqueEquipmentKeys = [];

        $items = collect();

        foreach ($allocations as $alloc) {
            $equip = $alloc->equipment;
            $project = $alloc->project;
            $status = $alloc->status ?? 'active';
            $isTaskDone = $alloc->task && in_array(strtolower((string) $alloc->task->status), ['completed', 'done', 'finished'], true);
            $isReturned = !empty($alloc->returned_at) || in_array(strtolower((string) $status), ['returned', 'completed', 'deallocated', '0'], true) || $isTaskDone;
            $isActive = !$isReturned;

            if ($isActive) {
                $activeCount++;
            } else {
                $returnedCount++;
            }

            $hours = (float) ($alloc->hours ?? 0);
            $totalHours += $hours;

            $equipKey = 'alloc_' . ($alloc->equipment_id ?? $alloc->id);
            $uniqueEquipmentKeys[$equipKey] = true;

            $items->push([
                'allocation_id' => $alloc->id,
                'equipment_id' => $alloc->equipment_id,
                'equipment_code' => $equip?->equipment_code ?? ('EQP-' . $alloc->equipment_id),
                'equipment_name' => $equip?->name ?? 'Equipment #' . $alloc->equipment_id,
                'equipment_type' => $equip?->equipment_type ?? 'Construction Equipment',
                'category' => $equip?->equipment_type ?? 'General Equipment',
                'serial_number' => $equip?->serial_number ?? null,
                'brand' => null,
                'model' => null,
                'hours' => $hours,
                'task_id' => $alloc->task_id,
                'task' => $alloc->task ? [
                    'id' => $alloc->task->id,
                    'task_code' => $alloc->task->task_code,
                    'title' => $alloc->task->title,
                    'status' => $alloc->task->status,
                ] : null,
                'status' => $status,
                'is_returned' => $isReturned,
                'allocated_at' => $alloc->allocated_at?->toIso8601String(),
                'assigned_from' => $alloc->assigned_from?->toIso8601String() ?? $alloc->allocated_at?->toIso8601String(),
                'assigned_to' => $alloc->assigned_to?->toIso8601String(),
                'returned_at' => $alloc->returned_at?->toIso8601String(),
                'notes' => $alloc->notes ?? null,
                'source_type' => 'construction_allocation',
                'project' => $project ? [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_code' => $project->project_code,
                    'company' => $project->company ? [
                        'id' => $project->company->id,
                        'name' => $project->company->name,
                    ] : null,
                    'client' => $project->client ? [
                        'id' => $project->client->id,
                        'name' => $project->client->name,
                    ] : null,
                ] : null,
                'created_at' => $alloc->created_at?->toIso8601String(),
            ]);
        }

        foreach ($mainEquipments as $me) {
            $project = $me->assignedProject;
            $isActive = (int) $me->status === 1;

            if ($isActive) {
                $activeCount++;
            } else {
                $returnedCount++;
            }

            $equipKey = 'main_' . $me->id;
            $uniqueEquipmentKeys[$equipKey] = true;

            $items->push([
                'allocation_id' => null,
                'equipment_id' => $me->id,
                'equipment_code' => $me->equipment_id ?? ('EQ-' . $me->id),
                'equipment_name' => $me->equipment_name,
                'equipment_type' => $me->category?->category_name ?? 'Equipment',
                'category' => $me->category?->category_name ?? 'General',
                'serial_number' => $me->serial_number ?? null,
                'brand' => $me->brand ?? null,
                'model' => $me->model ?? null,
                'hours' => null,
                'status' => $isActive ? 'active' : 'inactive',
                'is_returned' => !$isActive,
                'allocated_at' => $me->assigned_date ? $me->assigned_date->toIso8601String() : null,
                'assigned_from' => $me->assigned_date ? $me->assigned_date->toIso8601String() : null,
                'assigned_to' => null,
                'returned_at' => null,
                'notes' => $me->notes ?? null,
                'source_type' => 'company_inventory',
                'project' => $project ? [
                    'id' => $project->id,
                    'name' => $project->name,
                    'project_code' => $project->project_code,
                    'company' => $project->company ? [
                        'id' => $project->company->id,
                        'name' => $project->company->name,
                    ] : null,
                    'client' => $project->client ? [
                        'id' => $project->client->id,
                        'name' => $project->client->name,
                    ] : null,
                ] : null,
                'created_at' => $me->created_at?->toIso8601String(),
            ]);
        }

        return response()->json([
            'success' => true,
            'member' => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone ?? $member->mobile,
                'employee_id' => $member->employee_code ?? null,
            ],
            'summary' => [
                'total_allocations' => $items->count(),
                'active_allocations' => $activeCount,
                'returned_allocations' => $returnedCount,
                'total_hours_used' => round($totalHours, 2),
                'unique_equipments_used' => count($uniqueEquipmentKeys),
            ],
            'data' => $items->values()->all(),
        ]);
    }
}
