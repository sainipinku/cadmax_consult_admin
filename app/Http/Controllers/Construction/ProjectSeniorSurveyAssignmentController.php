<?php

namespace App\Http\Controllers\Construction;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Project;
use App\Services\Construction\ProjectSeniorSurveyAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProjectSeniorSurveyAssignmentController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        private readonly ProjectSeniorSurveyAssignmentService $assignmentService
    ) {
    }

    public function store(Request $request, Project $project): JsonResponse|RedirectResponse
    {
        $actor = $this->constructionActor($request);

        abort_unless(
            $actor && $this->assignmentService->canManageSeniorSurveyAssignment($actor, $project),
            403,
            'Only company Admin or Super Admin can assign Senior Survey Men to projects.'
        );

        $this->ensureProjectAccess($project, $actor);

        $validated = $request->validate([
            'member_id' => ['required', 'integer', 'exists:members,id'],
        ]);

        $memberId = (int) $validated['member_id'];
        $this->assignmentService->assignToProject($project, $memberId, $actor, true, true);

        $memberName = Member::where('id', $memberId)->value('name') ?: "Member #{$memberId}";
        $message = "Assigned {$memberName} as Senior Survey Men on {$project->name}.";

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'assigned_senior_survey_man' => [
                    'id' => $memberId,
                    'name' => $memberName,
                ],
            ]);
        }

        return back()->with('success', $message);
    }
}
