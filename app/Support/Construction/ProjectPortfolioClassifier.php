<?php

namespace App\Support\Construction;

/**
 * Single source of truth for bucketing construction projects into
 * running / completed / pending / cancelled so every dashboard agrees.
 */
class ProjectPortfolioClassifier
{
    public const CANCELLED_STAGES = ['cancelled', 'canceled'];

    public const CANCELLED_STATUSES = ['cancelled', 'canceled'];

    public const COMPLETED_STAGES = [
        'completed',
        'closed',
        'handed_over',
        'client_handover_completed',
        'project_closed',
    ];

    public const COMPLETED_STATUSES = ['completed', 'closed', 'handed_over'];

    public const PENDING_STAGES = ['budget_pending', 'draft', 'pending', 'on_hold'];

    public const PENDING_STATUSES = ['draft', 'pending', 'on_hold'];

    public const RUNNING_STAGES = [
        'budget_approved',
        'team_assigned',
        'survey_planned',
        'survey_in_progress',
        'survey_submitted',
        'drafting_in_progress',
        'draft_ready_for_review',
        'drawing_approval_pending',
        'drawing_approved',
        'accounts_pending',
        'awaiting_supervisor_review',
        'ready_for_construction',
        'execution_planned',
        'construction_in_progress',
        'in_progress',
        'planning',
        'survey',
        'finishing',
        'handover',
        'client_handover',
    ];

    public static function classify(?string $currentStage, ?string $status = null): string
    {
        $stage = strtolower(trim((string) $currentStage));
        $status = strtolower(trim((string) $status));

        if (in_array($stage, self::CANCELLED_STAGES, true) || in_array($status, self::CANCELLED_STATUSES, true)) {
            return 'cancelled';
        }

        if (in_array($stage, self::COMPLETED_STAGES, true) || in_array($status, self::COMPLETED_STATUSES, true)) {
            return 'completed';
        }

        if (in_array($stage, self::PENDING_STAGES, true)) {
            return 'pending';
        }

        if (in_array($stage, self::RUNNING_STAGES, true) || in_array($status, ['active', 'in_progress'], true)) {
            return 'running';
        }

        if ($stage === '') {
            return ($status === '' || in_array($status, self::PENDING_STATUSES, true)) ? 'pending' : 'running';
        }

        // Unknown but non-empty workflow stage means work is in flight.
        return 'running';
    }

    /**
     * @param iterable<mixed> $projects Models, arrays or objects exposing current_stage/status
     * @return array{total:int,running:int,completed:int,pending:int,cancelled:int}
     */
    public static function summarize(iterable $projects): array
    {
        $out = ['total' => 0, 'running' => 0, 'completed' => 0, 'pending' => 0, 'cancelled' => 0];

        foreach ($projects as $project) {
            $bucket = self::classify(
                data_get($project, 'current_stage'),
                data_get($project, 'status')
            );
            $out['total']++;
            $out[$bucket]++;
        }

        return $out;
    }

    /**
     * @param iterable<mixed> $projects
     * @return array<string,int>
     */
    public static function stageDistribution(iterable $projects): array
    {
        $dist = [];
        foreach ($projects as $project) {
            $stage = (string) data_get($project, 'current_stage', '');
            $dist[$stage] = ($dist[$stage] ?? 0) + 1;
        }

        return $dist;
    }
}
