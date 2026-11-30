<?php

namespace App\Http\Controllers\SuperAdmin\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\ConstructionDocument;
use App\Models\DraftingJob;
use App\Models\DrawingApproval;
use App\Models\DrawingRevision;
use App\Models\SurveySubmission;
use App\Models\Member;
use App\Services\Construction\CadApprovalAssignmentService;
use App\Services\Construction\ConstructionActivityService;
use App\Services\Construction\ConstructionDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DraftingController extends Controller
{
    use ResolvesConstructionActor;

    public function index(): Response
    {
        $actor = $this->constructionActor();
        $projectIds = $this->getAccessibleProjectIds($actor);
        $memberIds = $this->getOwnedMemberIds($actor);

        $members = Member::where('status', 1)
            ->whereIn('id', $memberIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'departments', 'designation', 'roles', 'slug']);

        $members->transform(function ($member) {
            $desigStr = '';
            if (!empty($member->designation)) {
                if (is_array($member->designation)) {
                    $desigValues = array_values($member->designation);
                    if (isset($desigValues[0]) && is_numeric($desigValues[0])) {
                        $desigStr = \App\Models\Designation::whereIn('id', $desigValues)->pluck('name')->implode(', ');
                    } else {
                        $desigStr = implode(', ', $desigValues);
                    }
                } else {
                    $desigStr = (string)$member->designation;
                }
            }
            $member->designation_text = $desigStr;
            return $member;
        });

        return Inertia::render('SuperAdmin/Construction/Drafting/Index', [
            'draftingJobs' => DraftingJob::with([
                'project.company',
                'surveySubmission.submittedBy',
                'assignedTo',
                'drawingRevisions.uploadedBy',
                'drawingRevisions.dwgDocument',
                'drawingRevisions.pdfDocument',
                'drawingRevisions.approvals.approvedBy',
            ])
                ->whereIn('project_id', $projectIds)
                ->latest()
                ->get(),
            'approvedSurveySubmissions' => SurveySubmission::with('project')
                ->whereIn('project_id', $projectIds)
                ->where('status', SurveySubmission::STATUS_APPROVED)
                ->orderByDesc('submitted_at')
                ->get(),
            'members' => $members,
        ]);
    }

    public function createJob(Request $request, ConstructionActivityService $activityService): RedirectResponse
    {
        $actor = $this->constructionActor();

        $validated = $request->validate([
            'survey_submission_id' => ['required', 'exists:construction_survey_submissions,id'],
            'assigned_to_member_id' => ['nullable', 'exists:members,id'],
            'due_date' => ['nullable', 'date'],
            'khasra_number' => ['nullable', 'string', 'max:255'],
            'site_area' => ['nullable', 'string', 'max:255'],
            'scope_of_work' => ['nullable', 'string', 'max:5000'],
        ]);

        $submission = SurveySubmission::with('project')->findOrFail($validated['survey_submission_id']);
        $this->ensureProjectAccess((int) $submission->project_id, $actor);

        $job = DraftingJob::create([
            'project_id' => $submission->project_id,
            'survey_submission_id' => $submission->id,
            'assigned_to_member_id' => $validated['assigned_to_member_id'] ?? null,
            'assigned_by_type' => $actor ? $actor::class : null,
            'assigned_by_id' => $actor?->getKey(),
            'assigned_at' => now(),
            'due_date' => $validated['due_date'] ?? null,
            'khasra_number' => $validated['khasra_number'] ?? null,
            'site_area' => $validated['site_area'] ?? null,
            'scope_of_work' => $validated['scope_of_work'] ?? null,
            'status' => 'queued',
        ]);

        $projectUpdate = ['current_stage' => 'drafting_in_progress'];
        if (!empty($validated['khasra_number'])) {
            $projectUpdate['khasra_number'] = $validated['khasra_number'];
        }
        if (!empty($validated['site_area'])) {
            $projectUpdate['site_area'] = $validated['site_area'];
        }
        if (!empty($validated['scope_of_work'])) {
            $projectUpdate['scope_of_work'] = $validated['scope_of_work'];
        }
        $submission->project->update($projectUpdate);

        $activityService->log(
            module: 'drafting',
            action: 'job_created',
            actor: $actor,
            reference: $job,
            companyId: $submission->project->company_id,
            projectId: $submission->project_id,
            request: $request
        );

        return back()->with('success', 'Drafting job created successfully.');
    }

    public function updateJob(DraftingJob $draftingJob, Request $request, ConstructionActivityService $activityService): RedirectResponse
    {
        $actor = $this->constructionActor();
        $this->ensureProjectAccess((int) $draftingJob->project_id, $actor);

        $validated = $request->validate([
            'assigned_to_member_id' => ['nullable', 'exists:members,id'],
            'due_date' => ['nullable', 'date'],
            'khasra_number' => ['nullable', 'string', 'max:255'],
            'site_area' => ['nullable', 'string', 'max:255'],
            'scope_of_work' => ['nullable', 'string', 'max:5000'],
        ]);

        $project = $draftingJob->project;

        $draftingJob->update([
            'assigned_to_member_id' => $validated['assigned_to_member_id'] ?? null,
            'due_date' => $validated['due_date'] ?? null,
            'khasra_number' => $validated['khasra_number'] ?? null,
            'site_area' => $validated['site_area'] ?? null,
            'scope_of_work' => $validated['scope_of_work'] ?? null,
        ]);

        $projectUpdate = [];
        if (array_key_exists('khasra_number', $validated)) {
            $projectUpdate['khasra_number'] = $validated['khasra_number'];
        }
        if (array_key_exists('site_area', $validated)) {
            $projectUpdate['site_area'] = $validated['site_area'];
        }
        if (array_key_exists('scope_of_work', $validated)) {
            $projectUpdate['scope_of_work'] = $validated['scope_of_work'];
        }
        if (!empty($projectUpdate)) {
            $project->update($projectUpdate);
        }

        $activityService->log(
            module: 'drafting',
            action: 'job_updated',
            actor: $actor,
            reference: $draftingJob,
            companyId: $project->company_id,
            projectId: $project->id,
            request: $request
        );

        return back()->with('success', 'Drafting job updated successfully.');
    }

    public function storeRevision(
        DraftingJob $draftingJob,
        Request $request,
        ConstructionActivityService $activityService,
        ConstructionDocumentService $documentService,
        CadApprovalAssignmentService $cadApprovalAssignment
    ): RedirectResponse
    {
        $actor = $this->constructionActor();
        $this->ensureProjectAccess((int) $draftingJob->project_id, $actor);

        $validated = $request->validate([
            'notes' => ['nullable', 'string'],
            'dwg_file' => ['nullable', 'file', 'max:51200', ConstructionDocumentService::allowedDrawingFileRule()],
            'pdf_file' => ['nullable', 'file', 'max:51200', ConstructionDocumentService::allowedDrawingFileRule()],
            'dwg_file_name' => ['nullable', 'string', 'max:255'],
            'pdf_file_name' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:draft,submitted'],
        ]);

        $dwgDocument = null;
        $pdfDocument = null;
        $project = $draftingJob->project;
        $actorMemberId = $actor instanceof Member ? $actor->getKey() : null;

        if (!empty($validated['dwg_file'])) {
            $dwgDocument = $documentService->storeDocument(
                documentable: $draftingJob,
                actor: $actor,
                folder: 'construction/drawings/dwg',
                file: $validated['dwg_file'],
                companyId: $project->company_id,
                projectId: $project->id
            );
        } elseif (!empty($validated['dwg_file_name'])) {
            $dwgDocument = $documentService->createPlaceholderDocument(
                documentable: $draftingJob,
                actor: $actor,
                folder: 'construction/drawings/dwg',
                originalName: $validated['dwg_file_name'],
                companyId: $project->company_id,
                projectId: $project->id,
                mimeType: 'application/acad'
            );
        }

        if (!empty($validated['pdf_file'])) {
            $pdfDocument = $documentService->storeDocument(
                documentable: $draftingJob,
                actor: $actor,
                folder: 'construction/drawings/pdf',
                file: $validated['pdf_file'],
                companyId: $project->company_id,
                projectId: $project->id
            );
        } elseif (!empty($validated['pdf_file_name'])) {
            $pdfDocument = $documentService->createPlaceholderDocument(
                documentable: $draftingJob,
                actor: $actor,
                folder: 'construction/drawings/pdf',
                originalName: $validated['pdf_file_name'],
                companyId: $project->company_id,
                projectId: $project->id,
                mimeType: 'application/pdf'
            );
        }

        $revision = DrawingRevision::create([
            'project_id' => $project->id,
            'drafting_job_id' => $draftingJob->id,
            'revision_no' => (int) $draftingJob->drawingRevisions()->max('revision_no') + 1,
            'dwg_document_id' => $dwgDocument?->id,
            'pdf_document_id' => $pdfDocument?->id,
            'preview_image_path' => $documentService->resolvePreviewImagePath($dwgDocument, $pdfDocument),
            'notes' => $validated['notes'] ?? null,
            'uploaded_by_member_id' => $actorMemberId,
            'uploaded_at' => now(),
            'status' => $validated['status'],
        ]);

        if ($validated['status'] === 'submitted') {
            $approval = DrawingApproval::create([
                'project_id' => $project->id,
                'drawing_revision_id' => $revision->id,
                'requested_by_type' => $actor ? $actor::class : null,
                'requested_by_id' => $actor?->getKey(),
                'requested_at' => now(),
                'decision' => 'pending',
            ]);

            $cadApprovalAssignment->autoAssignPendingApproval($project, $approval, $actor);

            $draftingJob->update(['status' => 'submitted']);
            $project->update(['current_stage' => 'drawing_approval_pending']);
        } else {
            $draftingJob->update(['status' => 'in_progress']);
        }

        $activityService->log(
            module: 'drawing_revision',
            action: $validated['status'],
            actor: $actor,
            reference: $revision,
            companyId: $project->company_id,
            projectId: $project->id,
            request: $request
        );

        return back()->with('success', 'Drawing revision saved successfully.');
    }

    public function approveDrawing(DrawingApproval $drawingApproval, Request $request, ConstructionActivityService $activityService): RedirectResponse
    {
        $actor = $this->constructionActor();
        $this->ensureProjectAccess((int) $drawingApproval->project_id, $actor);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,revision_requested,rejected'],
            'remarks' => ['nullable', 'string'],
        ]);

        app(\App\Services\Construction\CadApprovalAssignmentService::class)->processDrawingApprovalDecision(
            $drawingApproval,
            $validated['decision'],
            $validated['remarks'] ?? null,
            $actor
        );

        $project = $drawingApproval->project;

        $activityService->log(
            module: 'drawing_approval',
            action: $validated['decision'],
            actor: $actor,
            reference: $drawingApproval,
            companyId: $project->company_id,
            projectId: $project->id,
            request: $request
        );

        return back()->with('success', 'Drawing approval updated successfully.');
    }
}
