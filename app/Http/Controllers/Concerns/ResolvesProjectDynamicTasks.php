<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\Task;
use App\Services\Construction\TaskMirrorSyncService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait ResolvesProjectDynamicTasks
{
    /**
     * Safely resolve a string from a scalar, BackedEnum, UnitEnum, or Stringable object.
     */
    public function stringifyTaskField(mixed $value, string $default = ''): string
    {
        if ($value === null) {
            return $default;
        }

        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        if (is_object($value)) {
            if (isset($value->value)) {
                return (string) $value->value;
            }
            if (method_exists($value, '__toString')) {
                return (string) $value;
            }
            return $default;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return $default;
    }

    /**
     * Safely normalize a task priority to an allowed string value.
     */
    public function normalizeTaskPriority(mixed $priority, string $default = 'medium'): string
    {
        $raw = strtolower(trim($this->stringifyTaskField($priority, $default)));
        return in_array($raw, ['low', 'medium', 'high', 'critical'], true) ? $raw : $default;
    }

    /**
     * Resolve and merge all dynamic execution tasks for the given projects,
     * unifying both legacy ExecutionTask and unified Task records.
     * Ensures an ExecutionTask record exists for foreign key referential integrity.
     */
    public function getDynamicTasksForProjects(Collection|array $projectIds): Collection
    {
        $ids = collect($projectIds)
            ->filter(fn ($id) => !empty($id) && is_numeric($id) && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return collect();
        }

        try {
            // 1. Fetch all existing ExecutionTasks
            $executionTasks = ExecutionTask::whereIn('project_id', $ids)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                ->orderBy('task_code')
                ->get(['id', 'project_id', 'task_code', 'title', 'status', 'priority']);

            // 2. Fetch all unified Tasks
            $unifiedTasks = Task::whereIn('project_id', $ids)
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
                ->orderBy('task_code')
                ->get([
                    'id',
                    'project_id',
                    'task_code',
                    'title',
                    'status',
                    'priority',
                    'start_date',
                    'end_date',
                    'assigned_supervisor_member_id',
                    'member_id',
                    'progress_percent',
                ]);
        } catch (\Throwable $e) {
            report($e);
            return collect();
        }

        $sync = app(TaskMirrorSyncService::class);

        // Map existing ExecutionTasks by [project_id:task_code] and [project_id:normalized_title]
        $execByCode = [];
        $execByTitle = [];
        foreach ($executionTasks as $et) {
            $et->setAttribute('_source', 'legacy');
            $normCode = $sync->normalizeCode($et->task_code);
            if ($normCode !== null) {
                $execByCode[$et->project_id . ':' . $normCode] = $et;
                $stripped = $sync->stripMirrorSuffix($normCode);
                if ($stripped !== null && !isset($execByCode[$et->project_id . ':' . $stripped])) {
                    $execByCode[$et->project_id . ':' . $stripped] = $et;
                }
            }
            $normTitle = $sync->normalizeTitle($et->title);
            if ($normTitle !== '') {
                $execByTitle[$et->project_id . ':' . $normTitle] = $et;
            }
        }

        // Read-only merge: keep GET requests 100% write-free; write paths lazily mirror via resolveExecutionTaskId().
        foreach ($unifiedTasks as $ut) {
            $normCode = $sync->normalizeCode($ut->task_code);
            $fallbackCode = $sync->expectedFallbackCodeForUnifiedId((int) $ut->id);
            $codeKey = $normCode !== null ? ($ut->project_id . ':' . $normCode) : null;
            $fallbackKey = $ut->project_id . ':' . $fallbackCode;
            $normTitle = $sync->normalizeTitle($ut->title);
            $titleKey = $normTitle !== '' ? ($ut->project_id . ':' . $normTitle) : null;

            $matched = null;
            if ($codeKey && isset($execByCode[$codeKey])) {
                $matched = $execByCode[$codeKey];
            } elseif (isset($execByCode[$fallbackKey])) {
                $matched = $execByCode[$fallbackKey];
            } elseif ($titleKey && isset($execByTitle[$titleKey])) {
                $candidate = $execByTitle[$titleKey];
                $candidateCode = $sync->normalizeCode($candidate->task_code);
                $codesConflict = $normCode !== null
                    && $candidateCode !== null
                    && $normCode !== $candidateCode
                    && $sync->stripMirrorSuffix($normCode) !== $sync->stripMirrorSuffix($candidateCode);
                if (!$codesConflict) {
                    $matched = $candidate;
                }
            }

            if ($matched) {
                if (empty($matched->task_code) && !empty($ut->task_code)) {
                    $matched->task_code = $ut->task_code;
                }
                if (!empty($ut->status) && $matched->status !== $ut->status) {
                    $matched->status = $ut->status;
                }
            } else {
                $executionTasks->push((object) [
                    'id' => $ut->id,
                    'project_id' => $ut->project_id,
                    'task_code' => $this->stringifyTaskField($ut->task_code) ?: ('UNIFIED-' . $ut->id),
                    'title' => $this->stringifyTaskField($ut->title),
                    'status' => $this->stringifyTaskField($ut->status, 'planned'),
                    'priority' => $this->normalizeTaskPriority($ut->priority, 'medium'),
                    '_source' => 'unified',
                ]);
            }
        }

        // Return deduplicated collection keyed by (source, id) so unified Task #N never collides with ExecutionTask #N.
        return $executionTasks
            ->unique(fn ($et) => ($et->_source ?? 'legacy') . ':' . $et->id)
            ->values()
            ->map(function ($et) {
                return [
                    'id' => $et->id,
                    'project_id' => $et->project_id,
                    'task_code' => $this->stringifyTaskField($et->task_code),
                    'title' => $this->stringifyTaskField($et->title),
                    'status' => $this->stringifyTaskField($et->status, 'planned'),
                    'priority' => $this->normalizeTaskPriority($et->priority, 'medium'),
                    'task_source' => $et->_source ?? 'legacy',
                ];
            });
    }

    /**
     * Resolves task_id from either ExecutionTask or Task, ensuring the returned ID
     * belongs to construction_execution_tasks and matches the given project.
     */
    public function resolveExecutionTaskId(?int $taskId, int $projectId, ?string $preferredSource = null): ?int
    {
        if (empty($taskId) || (int) $taskId <= 0) {
            return null;
        }

        $taskId = (int) $taskId;
        $preferUnified = in_array(strtolower((string) $preferredSource), ['unified', 'task'], true);

        try {
            if ($preferUnified) {
                $ut = Task::where('id', $taskId)->where('project_id', $projectId)->first();
                if ($ut) {
                    return app(TaskMirrorSyncService::class)->ensureLegacyMirror($ut)->id;
                }
            }

            // 1. Direct ExecutionTask match on project
            $et = ExecutionTask::where('id', $taskId)->where('project_id', $projectId)->first();
            if ($et) {
                return $et->id;
            }

            // 2. Check unified Task match on project
            if (!$preferUnified) {
                $ut = Task::where('id', $taskId)->where('project_id', $projectId)->first();
                if ($ut) {
                    return app(TaskMirrorSyncService::class)->ensureLegacyMirror($ut)->id;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return null;
    }
}

