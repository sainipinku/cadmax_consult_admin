<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\ConstructionDocument;
use App\Models\Member;
use App\Models\Project;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Member Uploads & Documents
 */
class DocumentNotificationController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        private readonly SurveyNotificationCoordinator $coordinator
    ) {
    }

    /**
     * Report Photo / Document Upload Failure (Triggers Retry Alert to Uploader)
     */
    public function reportUploadFailure(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'file_name' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $project = ! empty($validated['project_id'])
            ? Project::query()->find((int) $validated['project_id'])
            : null;

        $this->coordinator->notifyUploadFailed(
            $member,
            $project,
            $validated['reason'] ?? 'Network or storage error during upload.',
            $validated['file_name'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'Upload failure notification dispatched.',
        ]);
    }

    /**
     * Review Uploaded Document (Approved or Correction Required)
     */
    public function reviewDocument(Request $request, ConstructionDocument $document): JsonResponse
    {
        $actor = $this->constructionActor();
        if (! $actor || ($actor instanceof Member && $this->isActingInNonAdminRole($actor) && ! $actor->hasRole('manager') && ! $actor->hasRole('project_admin') && ! $actor->hasRole('senior_survey_men') && ! $actor->hasRole('review_approver'))) {
            return response()->json(['success' => false, 'message' => 'Supervisor or Admin privileges required.'], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', 'string', 'in:approved,reviewed,correction_required'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $decision = $validated['decision'] === 'correction_required'
            ? 'correction_required'
            : 'reviewed';

        $this->coordinator->notifyDocumentReviewed(
            $document,
            $decision,
            $validated['notes'] ?? null,
            $actor
        );

        return response()->json([
            'success' => true,
            'message' => $decision === 'correction_required'
                ? 'Document correction requested.'
                : 'Document marked as reviewed.',
        ]);
    }
}
