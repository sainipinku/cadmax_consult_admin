<?php

namespace App\Observers\Notifications;

use App\Models\Member;
use App\Models\Project;
use App\Models\SurveySubmission;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\RecipientResolverService;
use Illuminate\Support\Facades\Schema;

class SurveySubmissionObserver
{
    public function created(SurveySubmission $submission): void
    {
        if (! $this->isReady()) {
            return;
        }

        if ((int) $submission->status === SurveySubmission::STATUS_SUBMITTED) {
            $this->dispatchToSupervisors($submission, 'new_submission_for_review');
        }
    }

    public function updated(SurveySubmission $submission): void
    {
        if (! $this->isReady() || ! $submission->wasChanged('status')) {
            return;
        }

        $status = (int) $submission->status;
        if ($status === SurveySubmission::STATUS_SUBMITTED) {
            $this->dispatchToSupervisors($submission, 'correction_resubmitted');
            return;
        }

        $project = $submission->project_id ? Project::query()->find($submission->project_id) : null;
        if (! $project) {
            return;
        }

        $submitter = $submission->submitted_by_member_id
            ? Member::query()->find($submission->submitted_by_member_id)
            : null;
        $targets = $submitter
            ? collect([$submitter])
            : app(RecipientResolverService::class)->resolveProjectSurveyors($project);

        if ($targets->isEmpty()) {
            return;
        }

        $eventKey = match ($status) {
            SurveySubmission::STATUS_APPROVED => 'work_approved',
            SurveySubmission::STATUS_REVISION_REQUESTED => 'correction_requested',
            SurveySubmission::STATUS_REJECTED => 'work_rejected',
            default => null,
        };

        if ($eventKey === null) {
            return;
        }

        app(NotificationDispatcherService::class)->dispatch(
            $eventKey,
            $targets,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'submission_id' => $submission->id,
                'survey_visit_id' => $submission->survey_visit_id,
                'reason' => $submission->review_notes,
            ],
            null,
            [
                'dedupe_key' => "{$eventKey}:submission:{$submission->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    private function dispatchToSupervisors(SurveySubmission $submission, string $eventKey): void
    {
        $project = $submission->project_id ? Project::query()->find($submission->project_id) : null;
        if (! $project) {
            return;
        }

        $submitter = $submission->submitted_by_member_id
            ? Member::query()->find($submission->submitted_by_member_id)
            : null;

        $supervisors = app(RecipientResolverService::class)->resolveSupervisors($project, null, $submitter);
        if ($supervisors->isEmpty()) {
            return;
        }

        app(NotificationDispatcherService::class)->dispatch(
            $eventKey,
            $supervisors,
            [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'submission_id' => $submission->id,
                'survey_visit_id' => $submission->survey_visit_id,
                'actor_name' => $submitter?->name ?? 'Surveyor',
            ],
            $submitter,
            [
                'dedupe_key' => "{$eventKey}:submission:{$submission->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
