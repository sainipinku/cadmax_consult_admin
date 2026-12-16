<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\ClientInvoice;
use App\Models\ClientPayment;
use App\Models\DailyProgressReport;
use App\Models\DraftingJob;
use App\Models\ConstructionEquipment;
use App\Models\EquipmentAllocation;
use App\Models\EquipmentUsageLog;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\Project;
use App\Models\ProjectHandover;
use App\Models\ProjectTeamMember;
use App\Models\SurveyEntry;
use App\Models\SurveyMeasurement;
use App\Models\SurveyPlan;
use App\Models\SurveyPlanMember;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\SurveyWorkChecklist;
use App\Models\ConstructionVehicle;
use App\Models\VehicleAssignment;
use App\Models\VehicleLocationPing;
use App\Models\DrawingRevision;
use App\Models\DrawingApproval;
use App\Models\Member;
use App\Services\Construction\CadApprovalAssignmentService;
use App\Services\Construction\ConstructionActivityService;
use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Construction\ConstructionDocumentService;
use App\Services\Construction\ConstructionEquipmentService;
use App\Services\Construction\ConstructionExecutionService;
use App\Services\Construction\ConstructionFleetService;
use App\Services\Construction\ConstructionMemberContextService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @tags Mobile Field Operations
 */
class ConstructionController extends Controller
{
    /**
     * Mobile role/project context.
     *
     * Resolves the authenticated member's accessible projects, project-scoped
     * roles (or global roles when no project), active project/role, and the
     * role-specific permissions.
     *
     * Invalid/unauthorized project or role → HTTP 403.
     */
    public function context(
        Request $request,
        ConstructionMemberContextService $contextService
    ) {
        $member = $request->user();

        abort_unless($member instanceof Member, 403);

        $requestedRole = $request->input('role') ?: $request->header('X-Construction-Role');

        try {
            $context = $contextService->getMobileContext(
                $member,
                $requestedRole,
                $request->integer('project') ?: null
            );
        } catch (AuthorizationException) {
            return response()->json([
                'success' => false,
                'message' => 'Requested project or role is not accessible.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'member' => $context['member'],
                'roles' => $context['roles'],
                'available_roles' => $context['available_roles'],
                'projects' => $context['projects']->load([
                    'client',
                    'latestBudget',
                ]),
                'permissions' => $context['permissions'],
                'active_role' => $context['active_role'],
                'active_project' => $context['active_project'],
            ],
        ]);
    }

    /**
     * List Member Assigned Projects
     *
     * Retrieves all projects assigned to the member in the mobile field operations workflow.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function assignedProjects(Request $request)
    {
        $member = $request->user();

        abort_unless($member instanceof Member, 403);

        /** @var ConstructionAuthorizationService $authorization */
        $authorization = app(ConstructionAuthorizationService::class);

        $projects = $authorization->getProjects($member);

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

        $targetDateStr = null;
        if ($rawDateInput !== null && $rawDateInput !== '' && !$isExplicitToday) {
            try {
                if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $rawDateInput)) {
                    $targetDateStr = \Illuminate\Support\Carbon::createFromFormat('d/m/Y', $rawDateInput)->toDateString();
                } elseif (preg_match('/^\d{1,2}-\d{1,2}-\d{4}$/', $rawDateInput)) {
                    $targetDateStr = \Illuminate\Support\Carbon::createFromFormat('d-m-Y', $rawDateInput)->toDateString();
                } else {
                    $targetDateStr = \Illuminate\Support\Carbon::parse($rawDateInput)->toDateString();
                }
            } catch (\Throwable) {
                $targetDateStr = null;
            }
        } elseif ($isExplicitToday) {
            $targetDateStr = now()->setTimezone('Asia/Kolkata')->toDateString();
        }

        if ($targetDateStr !== null) {
            $projects = $projects->filter(function ($p) use ($targetDateStr) {
                $startStr = $p->start_date ? $p->start_date->format('Y-m-d') : null;
                $endStr = $p->expected_end_date ? $p->expected_end_date->format('Y-m-d') : null;
                if ($startStr && $startStr > $targetDateStr) {
                    return false;
                }
                if ($endStr && $endStr < $targetDateStr) {
                    return false;
                }
                if ($startStr && $endStr) {
                    return ($targetDateStr >= $startStr && $targetDateStr <= $endStr);
                }
                if ($startStr && $startStr <= $targetDateStr) {
                    return true;
                }
                if ($endStr && $endStr >= $targetDateStr) {
                    return true;
                }
                return false;
            })->values();
        }

        return response()->json([
            'success' => true,
            'date' => $targetDateStr,
            'filter_date' => $targetDateStr,
            'target_date' => $targetDateStr,
            'data' => $projects->load([
                'client',
                'latestBudget',
            ]),
        ]);
    }

    /**
     * Get Survey Plan Details
     *
     * Retrieves survey plan details, team members, and checklists for the active surveyor.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param SurveyPlan $surveyPlan
     * @return \Illuminate\Http\JsonResponse
     */
    public function showSurveyPlan(
        Request $request,
        SurveyPlan $surveyPlan
    ) {
    $member = $request->user();

    abort_unless($member instanceof Member, 403);

    $assignment = $this->ensureSurveyAssignment(
        $surveyPlan,
        $member
    );

    $assignment->load([
        'workChecklists' => fn ($query) =>
            $query->select([
                'id',
                'survey_plan_member_id',
                'work_title',
                'source',
                'status',
                'completed_by_member_id',
                'completed_at',
                'sort_order',
                'created_at',
                'updated_at',
            ]),
    ]);

    $assignment->setRelation(
    'workChecklists',
    $assignment->workChecklists
        ->map(
            fn (SurveyWorkChecklist $surveyWork) =>
                $this->checklistWorkPayload($surveyWork)
        )
        ->values()
);

    $surveyPlan->load([
        'project.client',
        'planMembers.member',
        'visits',
    ]);

    $surveyPlan->setRelation(
        'currentAssignment',
        $assignment
    );

    return response()->json([
        'success' => true,
        'data' => $surveyPlan,
    ]);
}

    /**
     * Add Survey Work Checklist
     *
     * Creates a new checklist work item for a survey plan.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param SurveyPlan $surveyPlan
     * @param ConstructionActivityService $activityService
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeSurveyChecklistWork(
        Request $request,
        SurveyPlan $surveyPlan,
        ConstructionActivityService $activityService
    ) {
    $member = $request->user();

    abort_unless($member instanceof Member, 403);

    $validated = $request->validate(
        [
            'work_title' => [
                'bail',
                'required',
                'string',
                'max:500',
                'regex:/\S/u',
            ],
            'client_reference' => [
                'nullable',
                'uuid',
            ],
        ],
        [
            'work_title.regex' =>
                'The checklist work field is required.',
        ]
    );

    [$surveyWork, $wasCreated] = DB::transaction(
        function () use (
            $activityService,
            $member,
            $request,
            $surveyPlan,
            $validated
        ): array {
            $lockedPlan = SurveyPlan::query()
                ->whereKey($surveyPlan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $assignment = $this->ensureSurveyAssignment(
                $lockedPlan,
                $member,
                lockForUpdate: true
            );

            if (! empty($validated['client_reference'])) {
                $existingWork = SurveyWorkChecklist::query()
                    ->forAssignment(
                        (int) $assignment->getKey()
                    )
                    ->where(
                        'client_reference',
                        $validated['client_reference']
                    )
                    ->first();

                if ($existingWork instanceof SurveyWorkChecklist) {
                    return [$existingWork, false];
                }
            }

            $currentMaximum = SurveyWorkChecklist::query()
                ->forAssignment(
                    (int) $assignment->getKey()
                )
                ->max('sort_order');

            $nextSortOrder = $currentMaximum === null
                ? 0
                : ((int) $currentMaximum + 1);

            $surveyWork = SurveyWorkChecklist::create([
                'survey_plan_member_id' =>
                    $assignment->getKey(),
                'work_title' =>
                    Str::squish($validated['work_title']),
                'source' =>
                    SurveyWorkChecklist::SOURCE_MEMBER,
                'status' =>
                    SurveyWorkChecklist::STATUS_PENDING,
                'added_by_type' =>
                    $member->getMorphClass(),
                'added_by_id' => $member->getKey(),
                'completed_by_member_id' => null,
                'completed_at' => null,
                'sort_order' => $nextSortOrder,
                'client_reference' =>
                    $validated['client_reference'] ?? null,
            ]);

            $activityService->log(
                module: 'survey_checklist',
                action: 'member_work_added',
                actor: $member,
                reference: $surveyWork,
                companyId:
                    $lockedPlan->project->company_id,
                projectId:
                    (int) $lockedPlan->project_id,
                meta: [
                    'survey_plan_id' =>
                        $lockedPlan->getKey(),
                    'survey_plan_member_id' =>
                        $assignment->getKey(),
                ],
                request: $request
            );

            return [$surveyWork, true];
        }
    );
return response()->json([
    'success' => true,
    'message' => $wasCreated
        ? 'Checklist work added successfully.'
        : 'Checklist work already exists.',
    'data' =>
        $this->checklistWorkPayload($surveyWork),
], $wasCreated ? 201 : 200);
}

    /**
     * Update Survey Work Checklist
     *
     * Marks an item in the survey work checklist as completed or pending.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param SurveyPlan $surveyPlan
     * @param SurveyWorkChecklist $surveyWorkChecklist
     * @param ConstructionActivityService $activityService
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateSurveyChecklistWork(
        Request $request,
        SurveyPlan $surveyPlan,
        SurveyWorkChecklist $surveyWorkChecklist,
        ConstructionActivityService $activityService
    ) {
    $member = $request->user();

    abort_unless($member instanceof Member, 403);

    $request->validate([
        'is_completed' => [
            'required',
            'boolean',
        ],
    ]);

    $isCompleted = $request->boolean('is_completed');

    $surveyWork = DB::transaction(
        function () use (
            $activityService,
            $isCompleted,
            $member,
            $request,
            $surveyPlan,
            $surveyWorkChecklist
        ): SurveyWorkChecklist {
            $lockedPlan = SurveyPlan::query()
                ->whereKey($surveyPlan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $assignment = $this->ensureSurveyAssignment(
                $lockedPlan,
                $member,
                lockForUpdate: true
            );

            $lockedWork = SurveyWorkChecklist::query()
                ->whereKey(
                    $surveyWorkChecklist->getKey()
                )
                ->where(
                    'survey_plan_member_id',
                    $assignment->getKey()
                )
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = $isCompleted
                ? SurveyWorkChecklist::STATUS_COMPLETED
                : SurveyWorkChecklist::STATUS_PENDING;

            if ((int) $lockedWork->status !== $newStatus) {
                $lockedWork->update([
                    'status' => $newStatus,
                    'completed_by_member_id' =>
                        $isCompleted
                            ? $member->getKey()
                            : null,
                    'completed_at' =>
                        $isCompleted ? now() : null,
                ]);

                $activityService->log(
                    module: 'survey_checklist',
                    action: $isCompleted
                        ? 'work_completed'
                        : 'work_reopened',
                    actor: $member,
                    reference: $lockedWork,
                    companyId:
                        $lockedPlan->project->company_id,
                    projectId:
                        (int) $lockedPlan->project_id,
                    meta: [
                        'survey_plan_id' =>
                            $lockedPlan->getKey(),
                        'survey_plan_member_id' =>
                            $assignment->getKey(),
                        'is_completed' =>
                            $isCompleted,
                    ],
                    request: $request
                );
            }

            return $lockedWork->fresh();
        }
    );

   return response()->json([
    'success' => true,
    'message' => $isCompleted
        ? 'Checklist work completed.'
        : 'Checklist work marked as pending.',
    'data' =>
        $this->checklistWorkPayload($surveyWork),
]);
}

    /**
     * Survey Day Duty Check-In
     *
     * Records GPS location and begins field survey day duty.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param ConstructionActivityService $activityService
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkIn(
        Request $request,
        ConstructionActivityService $activityService
    ) {
        $member = $request->user();

        $validated = $request->validate([
            'survey_plan_id' => [
                'required',
                'exists:construction_survey_plans,id',
            ],
            'check_in_latitude' => ['nullable', 'numeric'],
            'check_in_longitude' => ['nullable', 'numeric'],
            'gps_distance_meters' => ['nullable', 'numeric'],
        ]);

        $surveyPlan = SurveyPlan::findOrFail(
            $validated['survey_plan_id']
        );

        $this->ensureSurveyAssignment($surveyPlan, $member);

        $visit = SurveyVisit::create([
            'project_id' => $surveyPlan->project_id,
            'survey_plan_id' => $surveyPlan->id,
            'checked_in_by_member_id' => $member->getKey(),
            'check_in_at' => \App\Support\IstTime::now(),
            'check_in_latitude' => $validated['check_in_latitude'] ?? null,
            'check_in_longitude' => $validated['check_in_longitude'] ?? null,
            'gps_distance_meters' => $validated['gps_distance_meters'] ?? null,
            'gps_verified' => (float) (
                $validated['gps_distance_meters'] ?? 99999
            ) <= 150,
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        $surveyPlan->update([
            'status' => SurveyPlan::STATUS_IN_PROGRESS,
        ]);

        $surveyPlan->project->update([
            'current_stage' => 'survey_in_progress',
        ]);

        $activityService->log(
            module: 'survey_visit',
            action: 'check_in',
            actor: $member,
            reference: $visit,
            companyId: $surveyPlan->project->company_id,
            projectId: $surveyPlan->project_id,
            request: $request
        );

        try {
            if ($surveyPlan->project) {
                $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
                $coordinator->notifyTeamReachedSite($surveyPlan->project, $member, [
                    'last_latitude' => $visit->check_in_latitude,
                    'last_longitude' => $visit->check_in_longitude,
                    'survey_visit_id' => $visit->id,
                ]);
                $coordinator->notifyDailyWorkStarted($surveyPlan->project, $member, (int) ($visit->day_number ?? 1), [
                    'survey_visit_id' => $visit->id,
                ]);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'data' => $visit,
        ], 201);
    }

    /**
     * Add Survey Entry & Media
     *
     * Adds an observation note, photo, or media recording to an active survey visit.
     *
     * @tags Mobile Field Operations
     * @param SurveyVisit $surveyVisit
     * @param Request $request
     * @param ConstructionActivityService $activityService
     * @param ConstructionDocumentService $documentService
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeEntry(
        SurveyVisit $surveyVisit,
        Request $request,
        ConstructionActivityService $activityService,
        ConstructionDocumentService $documentService
    ) {
        $member = $request->user();

        $this->ensureVisitOwnedBy($surveyVisit, $member);

        $validated = $request->validate([
            'entry_type' => [
                'required',
                'in:photo,video,note,voice,observation',
            ],
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'sort_order' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'supporting_document' => [
                'nullable',
                'file',
                'max:20480',
            ],
        ]);

        $supportingDocumentId = null;

        if (!empty($validated['supporting_document'])) {
            $document = $documentService->storeDocument(
                documentable: $surveyVisit,
                actor: $member,
                folder: 'construction/survey/entries',
                file: $validated['supporting_document'],
                companyId: $surveyVisit->project->company_id,
                projectId: $surveyVisit->project_id
            );

            $supportingDocumentId = $document->id;
        }

        $entry = SurveyEntry::create([
            'project_id' => $surveyVisit->project_id,
            'survey_visit_id' => $surveyVisit->id,
            'entry_type' => $validated['entry_type'],
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'supporting_document_id' => $supportingDocumentId,
            'captured_by_member_id' => $member->getKey(),
            'captured_at' => now(),
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        $activityService->log(
            module: 'survey_entry',
            action: 'created',
            actor: $member,
            reference: $entry,
            projectId: $surveyVisit->project_id,
            request: $request
        );

        try {
            if ($surveyVisit->project) {
                $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
                if ($validated['entry_type'] === 'photo') {
                    $coordinator->notifySitePhotosUploaded($surveyVisit->project, 1, $member, [
                        'survey_visit_id' => $surveyVisit->id,
                    ]);
                } elseif (in_array($validated['entry_type'], ['note', 'observation'], true) || $supportingDocumentId !== null) {
                    $coordinator->notifyFieldDocumentationSubmitted($surveyVisit->project, $member, [
                        'survey_visit_id' => $surveyVisit->id,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'data' => $entry->load('supportingDocument'),
        ], 201);
    }

    /**
     * Record Survey Measurement
     *
     * Logs field measurements (length, width, depth, area) for a survey visit.
     *
     * @tags Mobile Field Operations
     * @param SurveyVisit $surveyVisit
     * @param Request $request
     * @param ConstructionActivityService $activityService
     * @return \Illuminate\Http\JsonResponse
     */
    public function storeMeasurement(
        SurveyVisit $surveyVisit,
        Request $request,
        ConstructionActivityService $activityService
    ) {
        $member = $request->user();

        $this->ensureVisitOwnedBy($surveyVisit, $member);

        $validated = $request->validate([
            'area_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'measurement_type' => [
                'required',
                'string',
                'max:100',
            ],
            'length' => [
                'nullable',
                'numeric',
            ],
            'width' => [
                'nullable',
                'numeric',
            ],
            'height' => [
                'nullable',
                'numeric',
            ],
            'unit' => [
                'required',
                'string',
                'max:20',
            ],
            'quantity' => [
                'nullable',
                'numeric',
            ],
            'notes' => [
                'nullable',
                'string',
            ],
        ]);

        $measurement = SurveyMeasurement::create([
            ...$validated,
            'project_id' => $surveyVisit->project_id,
            'survey_visit_id' => $surveyVisit->id,
            'captured_by_member_id' => $member->getKey(),
        ]);

        $activityService->log(
            module: 'survey_measurement',
            action: 'created',
            actor: $member,
            reference: $measurement,
            projectId: $surveyVisit->project_id,
            request: $request
        );

        return response()->json([
            'success' => true,
            'data' => $measurement,
        ], 201);
    }

    /**
     * Submit Completed Survey Visit
     *
     * Finalizes and submits the survey visit along with review notes for admin review.
     *
     * @tags Mobile Field Operations
     * @param SurveyVisit $surveyVisit
     * @param Request $request
     * @param ConstructionActivityService $activityService
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitVisit(
        SurveyVisit $surveyVisit,
        Request $request,
        ConstructionActivityService $activityService
    ) {
    $member = $request->user();

    $this->ensureVisitOwnedBy(
        $surveyVisit,
        $member
    );

    $validated = $request->validate([
        'review_notes' => [
            'nullable',
            'string',
            'max:5000',
        ],
    ]);

    $submission = DB::transaction(
        function () use (
            $activityService,
            $member,
            $request,
            $surveyVisit,
            $validated
        ): SurveySubmission {
            $lockedSubmission =
                SurveySubmission::query()
                    ->where(
                        'survey_visit_id',
                        $surveyVisit->getKey()
                    )
                    ->lockForUpdate()
                    ->first();

            $lockedVisit =
                SurveyVisit::query()
                    ->whereKey(
                        $surveyVisit->getKey()
                    )
                    ->lockForUpdate()
                    ->firstOrFail();

            $this->ensureVisitOwnedBy(
                $lockedVisit,
                $member
            );

            $submissionData = [
                'project_id' =>
                    $lockedVisit->project_id,

                'submitted_by_member_id' =>
                    $member->getKey(),

                'submitted_at' =>
                    now(),

                'status' =>
                    SurveySubmission::STATUS_SUBMITTED,

                'review_notes' =>
                    $validated['review_notes']
                    ?? null,

                'reviewed_by_member_id' =>
                    null,

                'reviewed_at' =>
                    null,
            ];

            if ($lockedSubmission) {
                $lockedSubmission->update(
                    $submissionData
                );

                $submission =
                    $lockedSubmission;
            } else {
                $submission =
                    SurveySubmission::create([
                        'survey_visit_id' =>
                            $lockedVisit->getKey(),

                        ...$submissionData,
                    ]);
            }

            $lockedVisit->update([
                'status' =>
                    SurveyVisit::STATUS_SUBMITTED,
            ]);

            SurveyPlan::query()
                ->whereKey(
                    $lockedVisit->survey_plan_id
                )
                ->lockForUpdate()
                ->firstOrFail()
                ->update([
                    'status' =>
                        SurveyPlan::STATUS_SUBMITTED,
                ]);

            $activityService->log(
                module: 'survey_submission',
                action: 'submitted',
                actor: $member,
                reference: $submission,
                projectId:
                    $lockedVisit->project_id,
                request: $request
            );

            return $submission;
        }
    );

    return response()->json([
        'success' => true,
        'data' => $submission,
    ]);
}

    /**
     * List Member Drafting Jobs
     *
     * Retrieves assigned CAD drafting jobs and revisions for the authenticated member.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function draftingJobs(Request $request)
    {
        $member = $request->user();

        $projectId = (int) $request->integer('project');

        $query = DraftingJob::with([
            'project',
            'surveySubmission',
            'drawingRevisions.dwgDocument',
            'drawingRevisions.pdfDocument',
            'drawingRevisions.approvals',
        ])->where('assigned_to_member_id', $member->getKey());

        if ($projectId > 0) {
            $query->where('project_id', $projectId);
        }

        return response()->json([
            'success' => true,
            'data' => $query->latest()->get(),
        ]);
    }

    /**
     * Submit Drafting Job Revision
     *
     * Submits a CAD revision file, markup, or CAD drawing for a drafting assignment.
     *
     * @tags Mobile Field Operations
     * @param DraftingJob $draftingJob
     * @param Request $request
     * @param ConstructionActivityService $activityService
     * @param ConstructionDocumentService $documentService
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitRevision(
        DraftingJob $draftingJob,
        Request $request,
        ConstructionActivityService $activityService,
        ConstructionDocumentService $documentService,
        CadApprovalAssignmentService $cadApprovalAssignment
    ) {
        $member = $request->user();

        abort_unless(
            (int) $draftingJob->assigned_to_member_id
                === (int) $member->getKey(),
            403,
            'You are not assigned to this drafting job.'
        );

        $validated = $request->validate([
            'khasra_number' => [
                'nullable',
                'string',
                'max:255',
            ],
            'site_area' => [
                'nullable',
                'string',
                'max:255',
            ],
            'scope_of_work' => [
                'nullable',
                'string',
                'max:5000',
            ],
            'notes' => [
                'nullable',
                'string',
            ],
            'dwg_file' => [
                'nullable',
                'file',
                'max:51200',
                ConstructionDocumentService::allowedDrawingFileRule(),
            ],
            'pdf_file' => [
                'nullable',
                'file',
                'max:51200',
                ConstructionDocumentService::allowedDrawingFileRule(),
            ],
            'dwg_file_name' => [
                'nullable',
                'string',
                'max:255',
            ],
            'pdf_file_name' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $project = $draftingJob->project;

        $dwgDocument = !empty($validated['dwg_file'])
            ? $documentService->storeDocument(
                documentable: $draftingJob,
                actor: $member,
                folder: 'construction/drawings/dwg',
                file: $validated['dwg_file'],
                companyId: $project->company_id,
                projectId: $project->id
            )
            : (
                !empty($validated['dwg_file_name'])
                    ? $documentService->createPlaceholderDocument(
                        documentable: $draftingJob,
                        actor: $member,
                        folder: 'construction/drawings/dwg',
                        originalName: $validated['dwg_file_name'],
                        companyId: $project->company_id,
                        projectId: $project->id,
                        mimeType: 'application/acad'
                    )
                    : null
            );

        $pdfDocument = !empty($validated['pdf_file'])
            ? $documentService->storeDocument(
                documentable: $draftingJob,
                actor: $member,
                folder: 'construction/drawings/pdf',
                file: $validated['pdf_file'],
                companyId: $project->company_id,
                projectId: $project->id
            )
            : (
                !empty($validated['pdf_file_name'])
                    ? $documentService->createPlaceholderDocument(
                        documentable: $draftingJob,
                        actor: $member,
                        folder: 'construction/drawings/pdf',
                        originalName: $validated['pdf_file_name'],
                        companyId: $project->company_id,
                        projectId: $project->id,
                        mimeType: 'application/pdf'
                    )
                    : null
            );

        $revision = DrawingRevision::create([
            'project_id' => $project->id,
            'drafting_job_id' => $draftingJob->id,
            'revision_no' => (int) $draftingJob
                    ->drawingRevisions()
                    ->max('revision_no') + 1,
            'dwg_document_id' => $dwgDocument?->id,
            'pdf_document_id' => $pdfDocument?->id,
            'preview_image_path' => $documentService->resolvePreviewImagePath($dwgDocument, $pdfDocument),
            'notes' => $validated['notes'] ?? null,
            'uploaded_by_member_id' => $member->getKey(),
            'uploaded_at' => now(),
            'status' => 'submitted',
        ]);

        $approval = DrawingApproval::create([
            'project_id' => $project->id,
            'drawing_revision_id' => $revision->id,
            'requested_by_type' => $member::class,
            'requested_by_id' => $member->getKey(),
            'requested_at' => now(),
            'decision' => 'pending',
        ]);

        $cadApprovalAssignment->autoAssignPendingApproval($project, $approval, $member);

        $jobUpdates = ['status' => 'submitted'];
        if ($request->filled('khasra_number')) {
            $jobUpdates['khasra_number'] = $validated['khasra_number'];
        }
        if ($request->filled('site_area')) {
            $jobUpdates['site_area'] = $validated['site_area'];
        }
        if ($request->filled('scope_of_work')) {
            $jobUpdates['scope_of_work'] = $validated['scope_of_work'];
        }
        $draftingJob->update($jobUpdates);

        $projectUpdates = ['current_stage' => 'drawing_approval_pending'];
        if ($request->filled('khasra_number')) {
            $projectUpdates['khasra_number'] = $validated['khasra_number'];
        }
        if ($request->filled('site_area')) {
            $projectUpdates['site_area'] = $validated['site_area'];
        }
        if ($request->filled('scope_of_work')) {
            $projectUpdates['scope_of_work'] = $validated['scope_of_work'];
        }
        $project->update($projectUpdates);

        $activityService->log(
            module: 'drawing_revision',
            action: 'submitted',
            actor: $member,
            reference: $revision,
            projectId: $project->id,
            request: $request
        );

        return response()->json([
            'success' => true,
            'data' => [
                'revision' => $revision,
                'approval' => $approval,
            ],
        ], 201);
    }

    /**
     * List Member Assigned Field Tasks
     *
     * Retrieves execution tasks assigned to the member under a specific project.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function assignedTasks(Request $request)
    {
        $member = $request->user();

        $projectId = (int) $request->integer('project');

        return response()->json([
            'success' => true,
            'data' => ExecutionTask::with([
                'project',
                'executionPlan',
                'supervisor',
                'assignees.member',
            ])
                ->where('project_id', $projectId)
                ->whereHas(
                    'assignees',
                    function ($query) use ($member) {
                        $query
                            ->where(
                                'member_id',
                                $member->getKey()
                            )
                            ->where('status', 'active');
                    }
                )
                ->latest()
                ->get(),
        ]);
    }

    /**
     * Field Attendance Check-In
     *
     * Submits field worker daily check-in with GPS verification.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param ConstructionExecutionService $executionService
     * @return \Illuminate\Http\JsonResponse
     */
    public function attendanceCheckIn(
        Request $request,
        ConstructionExecutionService $executionService
    ) {
        $member = $request->user();
        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $today = \App\Support\IstTime::today();
        $attendanceDate = $request->input('attendance_date', $today);

        // Check if already checked in
        $existing = AttendanceRecord::where('member_id', $member->getKey())
            ->where('attendance_date', $attendanceDate)
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => $existing->check_out_at ? 'Already checked out for today.' : 'Already checked in for today.',
                'attendance' => $existing,
                'data' => $existing,
                'check_in_time_formatted' => \App\Support\IstTime::format($existing->check_in_at, 'h:i A'),
                'check_out_time_formatted' => \App\Support\IstTime::format($existing->check_out_at, 'h:i A'),
            ]);
        }

        $resolution = $executionService->resolveCheckInProjectForMember(
            $member,
            $request->input('project_id')
        );

        if (!$resolution['project']) {
            return response()->json([
                'success' => false,
                'message' => $resolution['error'],
                'error_code' => $resolution['error_code'],
            ], $resolution['status']);
        }

        $project = $resolution['project'];
        $executionTaskId = $executionService->resolveValidExecutionTaskId(
            $project->id,
            $request->input('execution_task_id')
        );

        $lat = $request->input('check_in_latitude', $request->input('latitude'));
        $lng = $request->input('check_in_longitude', $request->input('longitude'));
        $acc = $request->input('gps_accuracy_meters', $request->input('accuracy'));
        $notes = $request->input('notes', $request->input('check_in_notes'));
        $type = $request->input('attendance_type', 'present');

        $validated = [
            'project_id' => $project->id,
            'execution_task_id' => $executionTaskId,
            'attendance_date' => $attendanceDate,
            'check_in_latitude' => is_numeric($lat) ? $lat : null,
            'check_in_longitude' => is_numeric($lng) ? $lng : null,
            'gps_accuracy_meters' => is_numeric($acc) ? $acc : null,
            'attendance_type' => in_array($type, ['present', 'half_day', 'overtime']) ? $type : 'present',
            'notes' => $notes,
        ];

        $attendance = $executionService->checkInAttendance(
            $project,
            $validated,
            $member,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Checked in successfully.',
            'attendance' => $attendance,
            'data' => $attendance,
            'check_in_time_formatted' => \App\Support\IstTime::format($attendance->check_in_at, 'h:i A'),
        ], 201);
    }

    /**
     * Field Attendance Check-Out
     *
     * Submits field worker daily check-out and computes shift duration.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param ConstructionExecutionService $executionService
     * @param AttendanceRecord|int|null $attendance
     * @return \Illuminate\Http\JsonResponse
     */
    public function attendanceCheckOut(
        Request $request,
        ConstructionExecutionService $executionService,
        $attendance = null
    ) {
        $member = $request->user();
        if (!$member) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $record = null;
        if ($attendance instanceof AttendanceRecord && $attendance->exists) {
            $record = $attendance;
        } elseif (!empty($attendance) && is_numeric($attendance)) {
            $record = AttendanceRecord::find((int) $attendance);
        } elseif ($request->filled('attendance_id') && is_numeric($request->input('attendance_id'))) {
            $record = AttendanceRecord::find((int) $request->input('attendance_id'));
        } elseif ($request->filled('attendance') && is_numeric($request->input('attendance'))) {
            $record = AttendanceRecord::find((int) $request->input('attendance'));
        }

        if ($record) {
            abort_unless(
                (int) $record->member_id === (int) $member->getKey(),
                403,
                'You can only check out your own attendance record.'
            );
        } else {
            // Find active open record for the token member
            $today = \App\Support\IstTime::today();
            $record = AttendanceRecord::where('member_id', $member->getKey())
                ->where('attendance_date', $today)
                ->whereNull('check_out_at')
                ->latest('id')
                ->first();

            if (!$record) {
                $record = AttendanceRecord::where('member_id', $member->getKey())
                    ->whereNull('check_out_at')
                    ->latest('id')
                    ->first();
            }
        }

        if (!$record) {
            $alreadyCheckedOut = AttendanceRecord::where('member_id', $member->getKey())
                ->where('attendance_date', \App\Support\IstTime::today())
                ->whereNotNull('check_out_at')
                ->latest('id')
                ->first();

            if ($alreadyCheckedOut) {
                return response()->json([
                    'success' => true,
                    'message' => 'Already checked out for today.',
                    'attendance' => $alreadyCheckedOut,
                    'data' => $alreadyCheckedOut,
                    'check_out_time_formatted' => \App\Support\IstTime::format($alreadyCheckedOut->check_out_at, 'h:i A'),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'No active check-in record found to check out.',
            ], 422);
        }

        if ($record->check_out_at) {
            return response()->json([
                'success' => true,
                'message' => 'Already checked out.',
                'attendance' => $record,
                'data' => $record,
                'check_out_time_formatted' => \App\Support\IstTime::format($record->check_out_at, 'h:i A'),
            ]);
        }

        $lat = $request->input('check_out_latitude', $request->input('latitude'));
        $lng = $request->input('check_out_longitude', $request->input('longitude'));
        $acc = $request->input('gps_accuracy_meters', $request->input('accuracy'));
        $notes = $request->input('notes', $request->input('check_out_notes'));

        $validated = [
            'check_out_latitude' => is_numeric($lat) ? $lat : null,
            'check_out_longitude' => is_numeric($lng) ? $lng : null,
            'gps_accuracy_meters' => is_numeric($acc) ? $acc : null,
            'notes' => $notes,
        ];

        $attendanceResult = $executionService->checkOutAttendance(
            $record,
            $validated,
            $member,
            $request
        );

        return response()->json([
            'success' => true,
            'message' => 'Checked out successfully.',
            'attendance' => $attendanceResult,
            'data' => $attendanceResult,
        ]);
    }

    /**
     * Update Task Progress % & Quantity
     *
     * Updates field execution progress percentage, completed quantities, and status.
     *
     * @tags Mobile Field Operations
     * @param ExecutionTask $task
     * @param Request $request
     * @param ConstructionExecutionService $executionService
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateTaskProgress(
        ExecutionTask $task,
        Request $request,
        ConstructionExecutionService $executionService
    ) {
        $member = $request->user();

        $isAssigned = ExecutionTaskAssignee::where(
            'execution_task_id',
            $task->id
        )
            ->where('member_id', $member->getKey())
            ->where('status', 'active')
            ->exists();

        abort_unless(
            $isAssigned,
            403,
            'You are not assigned to this task.'
        );

        $validated = $request->validate([
            'progress_percent' => [
                'required',
                'numeric',
                'min:0',
                'max:100',
            ],
            'completed_quantity' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'status' => [
                'required',
                'in:planned,in_progress,completed,blocked',
            ],
        ]);

        $task = $executionService->updateTaskProgress(
            $task,
            $validated,
            $member,
            $request
        );

        try {
            $coordinator = app(\App\Services\Notifications\SurveyNotificationCoordinator::class);
            if ($validated['status'] === 'in_progress') {
                $coordinator->notifyTaskStarted($task, $task->project, $member);
            } elseif ($validated['status'] === 'completed') {
                $coordinator->notifyTaskCompletedOrIncomplete($task, 'completed', null, $task->project, $member);
            } elseif ($validated['status'] === 'blocked') {
                $coordinator->notifyTaskCompletedOrIncomplete($task, 'incomplete', null, $task->project, $member);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'data' => $task,
        ]);
    }

    /**
     * Submit Daily Progress Report (DPR)
     *
     * Submits daily construction progress report with work accomplishments, manpower, and delays.
     *
     * @tags Mobile Field Operations
     * @param Request $request
     * @param ConstructionExecutionService $executionService
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitDailyProgress(
        Request $request,
        ConstructionExecutionService $executionService
    ) {
        $member = $request->user();

        $validated = $request->validate([
            'project_id' => [
                'required',
                'exists:construction_projects,id',
            ],
            'execution_task_id' => [
                'nullable',
                'exists:construction_execution_tasks,id',
            ],
            'report_date' => [
                'required',
                'date',
            ],
            'summary' => [
                'nullable',
                'string',
            ],
            'work_completed' => [
                'nullable',
                'string',
            ],
            'blockers' => [
                'nullable',
                'string',
            ],
            'workforce_count' => [
                'nullable',
                'integer',
                'min:0',
            ],
            'latitude' => [
                'nullable',
                'numeric',
            ],
            'longitude' => [
                'nullable',
                'numeric',
            ],
            'gps_accuracy_meters' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'weather_summary' => [
                'nullable',
                'string',
                'max:255',
            ],
            'items' => [
                'nullable',
                'array',
            ],
            'items.*.execution_task_id' => [
                'nullable',
                'exists:construction_execution_tasks,id',
            ],
            'items.*.title' => [
                'required_with:items',
                'string',
                'max:255',
            ],
            'items.*.description' => [
                'nullable',
                'string',
            ],
            'items.*.unit' => [
                'nullable',
                'string',
                'max:50',
            ],
            'items.*.planned_quantity' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'items.*.completed_quantity' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'items.*.percent_complete' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
            ],
            'items.*.remarks' => [
                'nullable',
                'string',
            ],
        ]);

        $project = Project::findOrFail(
            $validated['project_id']
        );

        // Prevent cross-project task IDs in the report header.
        if (!empty($validated['execution_task_id'])) {
            $this->ensureTaskInProject(
                (int) $validated['execution_task_id'],
                $project->id
            );
        }

        // Prevent cross-project task IDs in report items.
        foreach ($validated['items'] ?? [] as $item) {
            if (!empty($item['execution_task_id'])) {
                $this->ensureTaskInProject(
                    (int) $item['execution_task_id'],
                    $project->id
                );
            }
        }

        $report = $executionService->submitDailyProgress(
            $project,
            $validated,
            $member,
            $request
        );

        try {
            app(\App\Services\Notifications\SurveyNotificationCoordinator::class)
                ->notifyDailyWorkSubmitted($project, $member);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'data' => $report,
        ], 201);
    }

    /**
     * List Project Vehicles & Live Pings
     *
     * Retrieves fleet vehicles and recent GPS telemetry pings for a project.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function vehicles(
        Project $project,
        Request $request
    ) {
        $member = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'vehicles' => ConstructionVehicle::where(
                    'project_id',
                    $project->id
                )
                    ->latest()
                    ->get(),
                'pings' => VehicleLocationPing::with([
                    'vehicle',
                    'reportedBy',
                ])
                    ->where('project_id', $project->id)
                    ->latest('recorded_at')
                    ->take(100)
                    ->get(),
            ],
        ]);
    }

    /**
     * Submit Vehicle GPS Ping
     *
     * Ingests real-time vehicle GPS ping including speed, odometer reading, and coordinates.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @param ConstructionFleetService $fleetService
     * @return \Illuminate\Http\JsonResponse
     */
    public function vehiclePing(
        Project $project,
        Request $request,
        ConstructionFleetService $fleetService
    ) {
        $member = $request->user();

        $validated = $request->validate([
            'vehicle_id' => [
                'required',
                'exists:construction_vehicles,id',
            ],
            'recorded_at' => [
                'nullable',
                'date',
            ],
            'latitude' => [
                'required',
                'numeric',
            ],
            'longitude' => [
                'required',
                'numeric',
            ],
            'gps_accuracy_meters' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'speed_kmph' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'heading_degrees' => [
                'nullable',
                'numeric',
                'min:0',
                'max:360',
            ],
            'odometer_km' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'source' => [
                'nullable',
                'string',
                'max:30',
            ],
        ]);

        $vehicle = ConstructionVehicle::findOrFail(
            $validated['vehicle_id']
        );

        $this->ensureResourceInProject(
            $vehicle,
            $project->id
        );

        // Driver-specific action: the authenticated member must be the active
        // assigned driver for this vehicle. Never trust a body-supplied
        // reported_by_member_id.
        $this->ensureVehicleDriverAssignment(
            $vehicle,
            $member
        );

        $ping = $fleetService->recordLocationPing(
            $project,
            $validated,
            $member,
            $request
        );

        return response()->json([
            'success' => true,
            'data' => $ping,
        ], 201);
    }

    /**
     * List Project Equipment & Usage Logs
     *
     * Retrieves assigned heavy equipment, allocations, and operational usage logs.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function equipment(
        Project $project,
        Request $request
    ) {
        $member = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'equipments' => ConstructionEquipment::where(
                    'project_id',
                    $project->id
                )
                    ->latest()
                    ->get(),
                'allocations' => EquipmentAllocation::with([
                    'equipment',
                    'assignedTo',
                ])
                    ->where('project_id', $project->id)
                    ->latest()
                    ->get(),
                'usage_logs' => EquipmentUsageLog::with([
                    'equipment',
                    'member',
                ])
                    ->where('project_id', $project->id)
                    ->latest()
                    ->take(100)
                    ->get(),
            ],
        ]);
    }

    /**
     * Log Equipment Usage Hours
     *
     * Records equipment runtime hours and GPS location for daily machinery operations.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @param ConstructionEquipmentService $equipmentService
     * @return \Illuminate\Http\JsonResponse
     */
    public function equipmentUsage(
        Project $project,
        Request $request,
        ConstructionEquipmentService $equipmentService
    ) {
        $member = $request->user();

        $validated = $request->validate([
            'equipment_id' => [
                'required',
                'exists:construction_equipments,id',
            ],
            'log_date' => [
                'required',
                'date',
            ],
            'hours_used' => [
                'required',
                'numeric',
                'min:0.01',
            ],
            'latitude' => [
                'nullable',
                'numeric',
            ],
            'longitude' => [
                'nullable',
                'numeric',
            ],
            'gps_accuracy_meters' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'notes' => [
                'nullable',
                'string',
            ],
        ]);

        $equipment = ConstructionEquipment::findOrFail(
            $validated['equipment_id']
        );

        $this->ensureResourceInProject(
            $equipment,
            $project->id
        );

        // Work assignment: the member must have an active allocation for this
        // equipment. Never trust a body-supplied member_id.
        $this->ensureEquipmentAllocationAccess(
            $equipment,
            $member
        );

        $log = $equipmentService->recordUsage(
            $project,
            $validated,
            $member,
            $request
        );

        return response()->json([
            'success' => true,
            'data' => $log,
        ], 201);
    }

    /**
     * Return Allocated Equipment
     *
     * Records return of equipment back to yard or site pool with GPS verification.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @param ConstructionEquipmentService $equipmentService
     * @return \Illuminate\Http\JsonResponse
     */
    public function equipmentReturn(
        Project $project,
        Request $request,
        ConstructionEquipmentService $equipmentService
    ) {
        $member = $request->user();

        $validated = $request->validate([
            'allocation_id' => [
                'required',
                'exists:construction_equipment_allocations,id',
            ],
            'returned_at' => [
                'nullable',
                'date',
            ],
            'return_latitude' => [
                'nullable',
                'numeric',
            ],
            'return_longitude' => [
                'nullable',
                'numeric',
            ],
            'return_gps_accuracy_meters' => [
                'nullable',
                'numeric',
                'min:0',
            ],
        ]);

        $allocation = EquipmentAllocation::findOrFail(
            $validated['allocation_id']
        );

        $this->ensureResourceInProject(
            $allocation,
            $project->id
        );

        // Only the assigned member (or a manager with equipment_allocation.manage)
        // may return the allocation. Inactive/returned allocations are rejected.
        $this->ensureEquipmentAllocationReturnAccess(
            $allocation,
            $member
        );

        $allocation = $equipmentService->returnEquipment(
            $project,
            $validated,
            $member,
            $request
        );

        return response()->json([
            'success' => true,
            'data' => $allocation,
        ]);
    }

    /**
     * Get Project Invoices & Payments
     *
     * Retrieves billing invoices and payments associated with a construction project.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function billing(
        Project $project,
        Request $request
    ) {
        $member = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'invoices' => ClientInvoice::with([
                    'items',
                    'payments',
                ])
                    ->where('project_id', $project->id)
                    ->latest()
                    ->get(),
                'payments' => ClientPayment::where(
                    'project_id',
                    $project->id
                )
                    ->latest()
                    ->get(),
            ],
        ]);
    }

    /**
     * Get Project Handover Documents
     *
     * Retrieves project handover items, sign-off reports, and final client delivery documents.
     *
     * @tags Mobile Field Operations
     * @param Project $project
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handover(
        Project $project,
        Request $request
    ) {
        $member = $request->user();

        return response()->json([
            'success' => true,
            'data' => ProjectHandover::with([
                'items',
                'finalDocument',
            ])
                ->where('project_id', $project->id)
                ->latest()
                ->get(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Private authorization helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Prevent cross-project IDOR for any route/body resource ID.
     */
    private function ensureResourceInProject(
        Model $resource,
        int $projectId
    ): void {
        abort_unless(
            (int) $resource->getAttribute('project_id')
                === $projectId,
            403,
            'Resource does not belong to this project.'
        );
    }

    /**
     * Prevent cross-project execution task IDs in DPR submissions.
     */
    private function ensureTaskInProject(
        int $taskId,
        int $projectId
    ): void {
        abort_unless(
            ExecutionTask::where('id', $taskId)
                ->where('project_id', $projectId)
                ->exists(),
            403,
            'Execution task does not belong to this project.'
        );
    }
    private function checklistWorkPayload(
    SurveyWorkChecklist $surveyWork
): array {
    return [
        'id' => (int) $surveyWork->getKey(),
        'survey_plan_member_id' =>
            (int) $surveyWork->survey_plan_member_id,
        'work_title' => $surveyWork->work_title,
        'source' => (int) $surveyWork->source,
        'status' => (int) $surveyWork->status,
        'is_completed' =>
            (int) $surveyWork->status
            === SurveyWorkChecklist::STATUS_COMPLETED,
        'completed_by_member_id' =>
            $surveyWork->completed_by_member_id,
        'completed_at' =>
            $surveyWork->completed_at?->toISOString(),
        'sort_order' => (int) $surveyWork->sort_order,
        'client_reference' =>
            $surveyWork->client_reference,
    ];
}

    /**
     * Survey work assignment: the member must have an active SurveyPlanMember
     * record for the survey plan.
     *
     * The schema default status is 'assigned'; 'active' is also accepted for
     * backward compatibility with any code that uses the active convention.
     */
   private function ensureSurveyAssignment(
    SurveyPlan $surveyPlan,
    Member $member,
    bool $lockForUpdate = false
): SurveyPlanMember {
    $query = SurveyPlanMember::query()
        ->where(
            'survey_plan_id',
            $surveyPlan->getKey()
        )
        ->where('member_id', $member->getKey())
        ->whereIn('status', ['assigned', 'active']);

    if ($lockForUpdate) {
        $query->lockForUpdate();
    }

    $assignment = $query->first();

    abort_unless(
        $assignment instanceof SurveyPlanMember,
        403,
        'You are not actively assigned to this survey plan.'
    );

    return $assignment;
}
    /**
     * Execution work assignment: the member must have an ACTIVE
     * ExecutionTaskAssignee record for the task.
     */
    private function ensureTaskAssignment(
        ExecutionTask $task,
        Member $member
    ): void {
        abort_unless(
            ExecutionTaskAssignee::where(
                'execution_task_id',
                $task->id
            )
                ->where('member_id', $member->getKey())
                ->where('status', 'active')
                ->exists(),
            403,
            'You are not actively assigned to this task.'
        );
    }

    /**
     * Vehicle driver work assignment: the authenticated member must be the
     * active assigned driver for the vehicle.
     */
    private function ensureVehicleDriverAssignment(
        ConstructionVehicle $vehicle,
        Member $member
    ): void {
        abort_unless(
            VehicleAssignment::where(
                'vehicle_id',
                $vehicle->id
            )
                ->where(
                    'driver_member_id',
                    $member->getKey()
                )
                ->where('status', 'active')
                ->exists(),
            403,
            'You are not the active assigned driver for this vehicle.'
        );
    }

    /**
     * Equipment work assignment: the member must have an ACTIVE allocation
     * for the equipment.
     */
    private function ensureEquipmentAllocationAccess(
        ConstructionEquipment $equipment,
        Member $member
    ): void {
        abort_unless(
            EquipmentAllocation::where(
                'equipment_id',
                $equipment->id
            )
                ->where(
                    'assigned_to_member_id',
                    $member->getKey()
                )
                ->where('status', 'active')
                ->exists(),
            403,
            'You do not have an active allocation for this equipment.'
        );
    }

    /**
     * Equipment return access: only the assigned member may return an active
     * allocation. Inactive/returned allocations are rejected.
     */
    private function ensureEquipmentAllocationReturnAccess(
        EquipmentAllocation $allocation,
        Member $member
    ): void {
        abort_unless(
            (int) $allocation->assigned_to_member_id
                === (int) $member->getKey(),
            403,
            'You are not the assigned member for this allocation.'
        );

        abort_unless(
            $allocation->status === 'active',
            403,
            'Only active allocations can be returned.'
        );
    }

    /**
     * Survey visit ownership: the member must own the visit they are mutating.
     */
   private function ensureVisitOwnedBy(
    SurveyVisit $surveyVisit,
    Member $member
): void {
    abort_unless(
        (int) $surveyVisit->checked_in_by_member_id
            === (int) $member->getKey(),
        403,
        'You are not allowed to modify this survey visit.'
    );

    abort_unless(
        $surveyVisit->status
            === SurveyVisit::STATUS_IN_PROGRESS,
        409,
        'Only an in-progress survey visit can be modified or submitted.'
    );
}
}