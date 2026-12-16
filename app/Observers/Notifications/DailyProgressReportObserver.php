<?php

namespace App\Observers\Notifications;

use App\Models\DailyProgressReport;
use App\Models\Member;
use App\Models\Project;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\RecipientResolverService;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class DailyProgressReportObserver
{
    public function created(DailyProgressReport $report): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $report->project_id ? Project::query()->find($report->project_id) : null;
        if (! $project) {
            return;
        }

        $submitter = $report->submitted_by_member_id
            ? Member::query()->find($report->submitted_by_member_id)
            : null;
        $supervisors = app(RecipientResolverService::class)->resolveSupervisors($project, null, $submitter);

        if ($supervisors->isEmpty()) {
            return;
        }

        $dispatcher = app(NotificationDispatcherService::class);
        $context = [
            'project_id' => $project->id,
            'project_name' => $project->name,
            'company_id' => $project->company_id,
            'submission_id' => $report->id,
            'actor_name' => $submitter?->name ?? 'Surveyor',
        ];

        $dispatcher->dispatch('daily_update_submitted', $supervisors, $context, $submitter, [
            'dedupe_key' => "daily_update_submitted:dpr:{$report->id}",
            'cooldown_minutes' => 10,
        ]);

        $dispatcher->dispatch('new_submission_for_review', $supervisors, $context, $submitter, [
            'dedupe_key' => "new_submission_for_review:dpr:{$report->id}",
            'cooldown_minutes' => 10,
        ]);
    }

    public function updated(DailyProgressReport $report): void
    {
        if (! $this->isReady() || ! $report->wasChanged('status')) {
            return;
        }

        $status = strtolower((string) $report->status);
        $coordinator = app(SurveyNotificationCoordinator::class);

        if (in_array($status, ['approved', 'rejected', 'correction_requested', 'revision_requested'], true)) {
            $coordinator->notifyDailyReportDecision($report, $status);
        } elseif (in_array($status, ['submitted', 'resubmitted'], true)) {
            $project = $report->project_id ? Project::query()->find($report->project_id) : null;
            $submitter = $report->submitted_by_member_id
                ? Member::query()->find($report->submitted_by_member_id)
                : null;
            if ($project) {
                $supervisors = app(RecipientResolverService::class)->resolveSupervisors($project, null, $submitter);
                if ($supervisors->isNotEmpty()) {
                    app(NotificationDispatcherService::class)->dispatch(
                        'correction_resubmitted',
                        $supervisors,
                        [
                            'project_id' => $project->id,
                            'project_name' => $project->name,
                            'company_id' => $project->company_id,
                            'submission_id' => $report->id,
                            'actor_name' => $submitter?->name ?? 'Surveyor',
                        ],
                        $submitter,
                        [
                            'dedupe_key' => "correction_resubmitted:dpr:{$report->id}",
                            'cooldown_minutes' => 5,
                        ]
                    );
                }
            }
        }
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
