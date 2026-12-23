<?php

namespace App\Services\Construction;

use App\Models\ExecutionTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskChecklistItem;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class ProjectIndexSummaryService
{
    /**
     * Fetch projects for the given IDs along with relations and workflow/checklist counts.
     *
     * @param  iterable<int|string>  $projectIds
     */
    public function getProjectsWithWorkflowCounts(iterable $projectIds): EloquentCollection
    {
        $ids = collect($projectIds)->filter()->values()->all();
        if ($ids === []) {
            return new EloquentCollection();
        }

        $projects = Project::with(['company', 'client', 'latestBudget'])
            ->whereIn('id', $ids)
            ->withCount([
                'executionTasks as tasks_total_count',
                'surveyPlans as survey_plans_count',
                'surveySubmissions as survey_submissions_count',
                'dailyProgressReports as dpr_count',
                'attendanceRecords as attendance_count',
                'clientInvoices as invoice_count',
            ])
            ->latest()
            ->get();

        return $this->attachWorkflowCounts($projects);
    }

    /**
     * Attach aggregated workflow, survey, DPR, attendance, billing, and checklist counts to projects.
     */
    public function attachWorkflowCounts(EloquentCollection $projects): EloquentCollection
    {
        if ($projects->isEmpty()) {
            return $projects;
        }

        $projects->loadMissing(['company', 'client', 'latestBudget']);

        $first = $projects->first();
        if (
            $first !== null && (
                !isset($first->tasks_total_count) ||
                !isset($first->survey_plans_count) ||
                !isset($first->survey_submissions_count) ||
                !isset($first->dpr_count) ||
                !isset($first->attendance_count) ||
                !isset($first->invoice_count)
            )
        ) {
            $projects->loadCount([
                'executionTasks as tasks_total_count',
                'surveyPlans as survey_plans_count',
                'surveySubmissions as survey_submissions_count',
                'dailyProgressReports as dpr_count',
                'attendanceRecords as attendance_count',
                'clientInvoices as invoice_count',
            ]);
        }

        $projectIds = $projects->pluck('id')->all();
        $taskChecklistsByProject = [];

        TaskChecklist::query()
            ->selectRaw('et.project_id as p_id, COUNT(*) as c_total, SUM(CASE WHEN construction_task_checklists.is_completed = 1 THEN 1 ELSE 0 END) as c_completed')
            ->join('construction_execution_tasks as et', 'et.id', '=', 'construction_task_checklists.execution_task_id')
            ->whereIn('et.project_id', $projectIds)
            ->groupBy('et.project_id')
            ->reorder()
            ->orderBy('p_id')
            ->each(static function ($row) use (&$taskChecklistsByProject) {
                $taskChecklistsByProject[(int) $row->p_id] = [
                    'total' => (int) ($taskChecklistsByProject[(int) $row->p_id]['total'] ?? 0) + (int) $row->c_total,
                    'completed' => (int) ($taskChecklistsByProject[(int) $row->p_id]['completed'] ?? 0) + (int) $row->c_completed,
                ];
            });

        TaskChecklist::query()
            ->selectRaw('sp.project_id as p_id, COUNT(*) as c_total, SUM(CASE WHEN construction_task_checklists.is_completed = 1 THEN 1 ELSE 0 END) as c_completed')
            ->join('construction_survey_plans as sp', 'sp.id', '=', 'construction_task_checklists.survey_plan_id')
            ->whereIn('sp.project_id', $projectIds)
            ->groupBy('sp.project_id')
            ->reorder()
            ->orderBy('p_id')
            ->each(static function ($row) use (&$taskChecklistsByProject) {
                $taskChecklistsByProject[(int) $row->p_id] = [
                    'total' => (int) ($taskChecklistsByProject[(int) $row->p_id]['total'] ?? 0) + (int) $row->c_total,
                    'completed' => (int) ($taskChecklistsByProject[(int) $row->p_id]['completed'] ?? 0) + (int) $row->c_completed,
                ];
            });

        TaskChecklistItem::query()
            ->selectRaw('task_checklist_items.project_id as p_id, COUNT(*) as c_total, SUM(CASE WHEN task_checklist_items.is_completed = 1 THEN 1 ELSE 0 END) as c_completed')
            ->whereNotNull('task_checklist_items.project_id')
            ->whereIn('task_checklist_items.project_id', $projectIds)
            ->whereNull('task_checklist_items.deleted_at')
            ->groupBy('task_checklist_items.project_id')
            ->reorder()
            ->orderBy('p_id')
            ->each(static function ($row) use (&$taskChecklistsByProject) {
                $taskChecklistsByProject[(int) $row->p_id] = [
                    'total' => (int) ($taskChecklistsByProject[(int) $row->p_id]['total'] ?? 0) + (int) $row->c_total,
                    'completed' => (int) ($taskChecklistsByProject[(int) $row->p_id]['completed'] ?? 0) + (int) $row->c_completed,
                ];
            });

        $tasksCompletedByProject = ExecutionTask::query()
            ->selectRaw('project_id, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress', ['completed', 'in_progress'])
            ->whereIn('project_id', $projectIds)
            ->groupBy('project_id')
            ->reorder()
            ->orderBy('project_id')
            ->get()
            ->keyBy('project_id');

        $unifiedTasksSummaryByProject = Task::query()
            ->selectRaw('project_id, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress', ['completed', 'in_progress'])
            ->whereIn('project_id', $projectIds)
            ->whereNull('deleted_at')
            ->groupBy('project_id')
            ->reorder()
            ->orderBy('project_id')
            ->get()
            ->keyBy('project_id');

        $projects->transform(function (Project $project) use (
            $taskChecklistsByProject,
            $tasksCompletedByProject,
            $unifiedTasksSummaryByProject
        ) {
            $taskStats = $tasksCompletedByProject->get($project->id);
            $unifiedStats = $unifiedTasksSummaryByProject->get($project->id);
            $checklistStats = $taskChecklistsByProject[(int) $project->id] ?? ['total' => 0, 'completed' => 0];
            $totalTasks = (int) ($taskStats?->total ?? 0) + (int) ($unifiedStats?->total ?? 0);
            $completedTasks = (int) ($taskStats?->completed ?? 0) + (int) ($unifiedStats?->completed ?? 0);
            $inProgressTasks = (int) ($taskStats?->in_progress ?? 0) + (int) ($unifiedStats?->in_progress ?? 0);
            $effectiveTotalTasks = max($totalTasks, (int) ($project->tasks_total_count ?? 0));

            $project->workflow_counts = [
                'execution_tasks' => [
                    'total' => $effectiveTotalTasks,
                    'completed' => $completedTasks,
                    'in_progress' => $inProgressTasks,
                    'pending' => max(0, $effectiveTotalTasks - $completedTasks - $inProgressTasks),
                ],
                'survey' => [
                    'plans' => (int) ($project->survey_plans_count ?? 0),
                    'submissions' => (int) ($project->survey_submissions_count ?? 0),
                ],
                'daily_progress' => [
                    'reports' => (int) ($project->dpr_count ?? 0),
                    'attendance' => (int) ($project->attendance_count ?? 0),
                ],
                'billing' => [
                    'invoices' => (int) ($project->invoice_count ?? 0),
                ],
                'checklists' => [
                    'total' => (int) $checklistStats['total'],
                    'completed' => (int) $checklistStats['completed'],
                ],
            ];

            unset(
                $project->tasks_total_count,
                $project->survey_plans_count,
                $project->survey_submissions_count,
                $project->dpr_count,
                $project->attendance_count,
                $project->invoice_count
            );

            return $project;
        });

        return app(ProjectSeniorSurveyAssignmentService::class)->enrichProjectsCollection($projects);
    }
}
