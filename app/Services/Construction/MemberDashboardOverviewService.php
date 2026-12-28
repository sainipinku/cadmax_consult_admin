<?php

namespace App\Services\Construction;

use App\Models\AttendanceRecord;
use App\Models\DraftingJob;
use App\Models\ExecutionTask;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Project;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Services\Auth\MemberRoleRedirectResolver;
use App\Support\Construction\ProjectPortfolioClassifier;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class MemberDashboardOverviewService
{
    public const RUNNING_PROJECT_STAGES = [
        'budget_approved',
        'team_assigned',
        'survey_planned',
        'survey_in_progress',
        'drafting_in_progress',
        'drawing_approval_pending',
        'drawing_approved',
        'ready_for_construction',
        'execution_planned',
        'construction_in_progress',
        'planning',
        'survey',
        'finishing',
        'handover',
    ];

    public const PENDING_PROJECT_STAGES = [
        'budget_pending',
        'draft',
        'pending',
    ];

    public const COMPLETED_PROJECT_STAGES = [
        'completed',
        'closed',
        'handed_over',
    ];

    public const COMPLETED_TASK_STATUSES = [
        'completed',
        'approved',
        'survey_approved',
        'drawing_approved',
        'done',
        'closed',
        'finished',
    ];

    public const RUNNING_TASK_STATUSES = [
        'in_progress',
        'submitted',
        'under_review',
        'drafting_in_progress',
        'review',
    ];

    /**
     * Classify a Project into running, completed, pending, or cancelled.
     */
    public function classifyProjectBucket(Project $project): string
    {
        return ProjectPortfolioClassifier::classify($project->current_stage, $project->status);
    }

    /**
     * Legacy implementation retained for reference (unused).
     */
    private function legacyClassifyProjectBucket(Project $project): string
    {
        $stage = strtolower(trim((string) ($project->current_stage ?? '')));
        $status = strtolower(trim((string) ($project->status ?? '')));

        if ($status === 'cancelled' || $stage === 'cancelled') {
            return 'cancelled';
        }

        if (in_array($stage, self::COMPLETED_PROJECT_STAGES, true) || $status === 'completed') {
            return 'completed';
        }

        if (in_array($stage, self::PENDING_PROJECT_STAGES, true) || ($status === 'draft' && $stage === '')) {
            return 'pending';
        }

        if (in_array($stage, self::RUNNING_PROJECT_STAGES, true) || $status === 'active') {
            return 'running';
        }

        return 'pending';
    }

    /**
     * Classify a Task / ExecutionTask / DraftingJob into completed, running, pending, or cancelled.
     */
    public function classifyTaskBucket(mixed $task): string
    {
        $status = $this->extractStringStatus(data_get($task, 'status'));
        $clientReview = $this->extractStringStatus(data_get($task, 'client_review_status'));
        $isCompletedFlag = !empty(data_get($task, 'is_completed')) || !empty(data_get($task, 'completed_at'));
        $progress = (float) (data_get($task, 'progress_percent') ?? 0);

        if (in_array($status, ['cancelled', 'revoked'], true)) {
            return 'cancelled';
        }

        if (
            in_array($status, self::COMPLETED_TASK_STATUSES, true)
            || $clientReview === 'approved'
            || $isCompletedFlag
            || $progress >= 100.0
        ) {
            return 'completed';
        }

        if (in_array($status, self::RUNNING_TASK_STATUSES, true) || ($progress > 0.0 && $progress < 100.0)) {
            return 'running';
        }

        return 'pending';
    }

    /**
     * Compute deduplicated attendance percentage and working hours metrics across check-in sessions.
     *
     * @param iterable<int, array<string, mixed>|object> $logs
     * @return array<string, mixed>
     */
    public function computeAttendanceMetrics(iterable $logs, ?int $nowTimestamp = null, ?string $todayDate = null): array
    {
        $nowTs = $nowTimestamp ?? time();
        $today = $todayDate ?: Carbon::createFromTimestamp($nowTs, 'Asia/Kolkata')->toDateString();
        $deduped = [];

        foreach ($logs as $log) {
            $checkInRaw = data_get($log, 'check_in_at');
            $checkOutRaw = data_get($log, 'check_out_at');
            $dateRaw = data_get($log, 'attendance_date');
            $durationMinutes = data_get($log, 'duration_minutes');
            $attendanceType = $this->extractStringStatus(data_get($log, 'attendance_type'));
            $status = $this->extractStringStatus(data_get($log, 'status'));
            $logMemberId = data_get($log, 'member_id');

            $checkInTs = $this->parseTimestamp($checkInRaw);
            $checkOutTs = $this->parseTimestamp($checkOutRaw);
            $dateKey = $this->extractDateKey($dateRaw, $checkInTs);

            if ($checkInTs === null && $dateKey === null) {
                continue;
            }

            $memberPrefix = $logMemberId !== null ? ('m' . (int) $logMemberId . ':') : '';
            $key = $memberPrefix . ($checkInTs !== null ? "ts:{$checkInTs}" : "date:{$dateKey}");

            if (!isset($deduped[$key])) {
                $deduped[$key] = [
                    'date' => $dateKey,
                    'check_in_ts' => $checkInTs,
                    'check_out_ts' => $checkOutTs,
                    'duration_minutes' => $durationMinutes !== null ? (float) $durationMinutes : null,
                    'attendance_type' => $attendanceType,
                    'status' => $status,
                ];
            } else {
                if ($deduped[$key]['check_out_ts'] === null && $checkOutTs !== null) {
                    $deduped[$key]['check_out_ts'] = $checkOutTs;
                }
                if ($deduped[$key]['duration_minutes'] === null && $durationMinutes !== null) {
                    $deduped[$key]['duration_minutes'] = (float) $durationMinutes;
                }
                if ($deduped[$key]['attendance_type'] === '' && $attendanceType !== '') {
                    $deduped[$key]['attendance_type'] = $attendanceType;
                }
            }
        }

        $sessions = array_values($deduped);
        usort($sessions, fn (array $a, array $b) => ($b['check_in_ts'] ?? 0) <=> ($a['check_in_ts'] ?? 0));

        $totalMinutes = 0.0;
        $todayMinutes = 0.0;
        $presentDayMap = [];
        $trackedLogs = 0;
        $presentLogs = 0;
        $todayActiveSession = false;
        $todayHasCheckIn = false;

        foreach ($sessions as $session) {
            if (in_array($session['status'], ['cancelled'], true)) {
                continue;
            }

            $trackedLogs++;
            $isAbsent = in_array($session['attendance_type'], ['absent', 'leave'], true)
                || $session['status'] === 'rejected';

            if (!$isAbsent && ($session['check_in_ts'] !== null || in_array($session['attendance_type'], ['present', 'overtime', 'half_day', ''], true))) {
                $presentLogs++;
                if ($session['date'] !== null) {
                    $presentDayMap[$session['date']] = true;
                }
            }

            $sessionMinutes = 0.0;
            if ($session['check_in_ts'] !== null && $session['check_out_ts'] !== null) {
                $sessionMinutes = max(0.0, ($session['check_out_ts'] - $session['check_in_ts']) / 60.0);
            } elseif ($session['duration_minutes'] !== null) {
                $sessionMinutes = max(0.0, $session['duration_minutes']);
            } elseif ($session['check_in_ts'] !== null && $session['check_out_ts'] === null) {
                $sessionMinutes = max(0.0, ($nowTs - $session['check_in_ts']) / 60.0);
                if ($session['date'] === $today) {
                    $todayActiveSession = true;
                }
            }

            $totalMinutes += $sessionMinutes;

            if ($session['date'] === $today && $session['check_in_ts'] !== null) {
                $todayHasCheckIn = true;
                $todayMinutes += $sessionMinutes;
            }
        }

        $presentDays = count($presentDayMap);
        $avgRate = $trackedLogs > 0 ? (int) round(($presentLogs / $trackedLogs) * 100) : 0;
        $avgMinutesPerDay = $presentDays > 0 ? (int) round($totalMinutes / $presentDays) : 0;
        $latest = $sessions[0] ?? null;

        $todayStatus = 'Not Checked In';
        if ($todayActiveSession) {
            $todayStatus = 'Checked In (Active)';
        } elseif ($todayHasCheckIn) {
            $todayStatus = 'Checked Out';
        }

        return [
            'total_logs' => $trackedLogs,
            'present_days' => $presentDays,
            'attendance_avg_percent' => $avgRate,
            'total_minutes' => (int) round($totalMinutes),
            'total_working_hours' => $this->formatMinutes((int) round($totalMinutes)),
            'total_working_hours_numeric' => round($totalMinutes / 60.0, 2),
            'avg_minutes_per_day' => $avgMinutesPerDay,
            'avg_working_hours' => $this->formatMinutes($avgMinutesPerDay),
            'avg_working_hours_numeric' => round($avgMinutesPerDay / 60.0, 2),
            'today_working_hours' => $this->formatMinutes((int) round($todayMinutes)),
            'today_status' => $todayStatus,
            'latest_check_in' => $latest && $latest['check_in_ts']
                ? Carbon::createFromTimestamp($latest['check_in_ts'], 'Asia/Kolkata')->format('h:i A')
                : '-',
            'latest_check_out' => $latest && $latest['check_out_ts']
                ? Carbon::createFromTimestamp($latest['check_out_ts'], 'Asia/Kolkata')->format('h:i A')
                : ($todayActiveSession ? 'Checked In (Active)' : '-'),
        ];
    }

    /**
     * Build the full Member Dashboard overview across all projects or the selected active project.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function buildOverview(Member $member, array $context): array
    {
        /** @var Project|null $activeProject */
        $activeProject = $context['active_project'] ?? null;
        /** @var Collection<int, Project> $allProjects */
        $allProjects = $context['projects'] ?? collect();

        $scopedProjects = $activeProject !== null
            ? collect([$activeProject])
            : $allProjects;

        if ($scopedProjects instanceof \Illuminate\Database\Eloquent\Collection) {
            $scopedProjects->loadMissing(['company:id,name', 'client:id,name']);
        }

        $projectIds = $scopedProjects->pluck('id')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        $projectCounts = [
            'total' => $scopedProjects->count(),
            'running' => 0,
            'completed' => 0,
            'pending' => 0,
            'cancelled' => 0,
        ];

        $bucketByProject = [];
        foreach ($scopedProjects as $project) {
            $bucket = $this->classifyProjectBucket($project);
            $bucketByProject[(int) $project->id] = $bucket;
            if (array_key_exists($bucket, $projectCounts)) {
                $projectCounts[$bucket]++;
            }
        }

        $taskStats = $this->aggregateMemberTasks($member, $projectIds);
        $attendanceStats = $this->aggregateMemberAttendance($member, $projectIds);
        $teamAttendanceStats = $this->shouldIncludeTeamAttendance($member, $context, $projectIds)
            ? $this->aggregateTeamAttendance($projectIds)
            : null;

        $breakdown = $scopedProjects->map(function (Project $project) use ($bucketByProject, $taskStats): array {
            $pid = (int) $project->id;
            $projTasks = $taskStats['by_project'][$pid] ?? [
                'total' => 0,
                'running' => 0,
                'pending' => 0,
                'completed' => 0,
            ];

            return [
                'id' => $pid,
                'name' => $project->name,
                'project_code' => $project->project_code,
                'company_name' => $project->company?->name,
                'client_name' => $project->client?->name,
                'current_stage' => $project->current_stage,
                'status' => $project->status,
                'bucket' => $bucketByProject[$pid] ?? 'pending',
                'tasks_total' => $projTasks['total'],
                'tasks_running' => $projTasks['running'],
                'tasks_pending' => $projTasks['pending'],
                'tasks_completed' => $projTasks['completed'],
            ];
        })->values()->all();

        return [
            'scope' => $activeProject !== null ? 'project' : 'all',
            'projects' => $projectCounts,
            'tasks' => [
                'total' => $taskStats['total'],
                'running' => $taskStats['running'],
                'pending' => $taskStats['pending'],
                'completed' => $taskStats['completed'],
                'completion_rate' => $taskStats['total'] > 0
                    ? (int) round(($taskStats['completed'] / $taskStats['total']) * 100)
                    : 0,
            ],
            'attendance' => $attendanceStats,
            'team_attendance' => $teamAttendanceStats,
            'project_breakdown' => $breakdown,
        ];
    }

    /**
     * Aggregate deduplicated tasks assigned to or supervised by the member across target projects.
     *
     * @param array<int, int> $projectIds
     * @return array<string, mixed>
     */
    protected function aggregateMemberTasks(Member $member, array $projectIds): array
    {
        $summary = [
            'total' => 0,
            'running' => 0,
            'pending' => 0,
            'completed' => 0,
            'by_project' => [],
        ];

        if ($projectIds === []) {
            return $summary;
        }

        $memberId = (int) $member->getKey();
        $seen = [];

        $recordTask = function (int $projectId, string $dedupeKey, string $bucket) use (&$summary, &$seen): void {
            if ($bucket === 'cancelled') {
                return;
            }
            $compositeKey = $projectId . ':' . $dedupeKey;
            if (isset($seen[$compositeKey])) {
                return;
            }
            $seen[$compositeKey] = true;

            $summary['total']++;
            $summary[$bucket]++;

            if (!isset($summary['by_project'][$projectId])) {
                $summary['by_project'][$projectId] = [
                    'total' => 0,
                    'running' => 0,
                    'pending' => 0,
                    'completed' => 0,
                ];
            }
            $summary['by_project'][$projectId]['total']++;
            $summary['by_project'][$projectId][$bucket]++;
        };

        try {
            $unifiedTasks = Task::whereIn('project_id', $projectIds)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($memberId) {
                    $q->where('member_id', $memberId)
                        ->orWhere('assigned_supervisor_member_id', $memberId)
                        ->orWhereHas('taskAssignments', function ($aq) use ($memberId) {
                            $aq->where('assigned_to', $memberId)
                                ->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', '!=', 'revoked'))
                                ->where(fn ($tq) => $tq->whereNull('is_transferred')->orWhere('is_transferred', false));
                        });
                })
                ->get(['id', 'project_id', 'task_code', 'title', 'status', 'progress_percent', 'client_review_status', 'completed_at']);

            foreach ($unifiedTasks as $task) {
                $dedupe = $this->taskDedupeKey($task->task_code, $task->title, 'utask:' . $task->id);
                $recordTask((int) $task->project_id, $dedupe, $this->classifyTaskBucket($task));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $executionTasks = ExecutionTask::whereIn('project_id', $projectIds)
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($memberId) {
                    $q->where('supervisor_member_id', $memberId)
                        ->orWhereHas('assignees', function ($aq) use ($memberId) {
                            $aq->where('member_id', $memberId)
                                ->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', 'active'));
                        });
                })
                ->get(['id', 'project_id', 'task_code', 'title', 'status', 'progress_percent', 'client_review_status', 'completed_at']);

            foreach ($executionTasks as $execTask) {
                $dedupe = $this->taskDedupeKey($execTask->task_code, $execTask->title, 'etask:' . $execTask->id);
                $recordTask((int) $execTask->project_id, $dedupe, $this->classifyTaskBucket($execTask));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $draftingJobs = DraftingJob::whereIn('project_id', $projectIds)
                ->where('assigned_to_member_id', $memberId)
                ->get(['id', 'project_id', 'status']);

            foreach ($draftingJobs as $job) {
                $recordTask((int) $job->project_id, 'drafting:' . $job->id, $this->classifyTaskBucket($job));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $summary;
    }

    /**
     * Aggregate the logged-in member's own attendance records and survey check-ins across target projects.
     *
     * @param array<int, int> $projectIds
     * @return array<string, mixed>
     */
    protected function aggregateMemberAttendance(Member $member, array $projectIds): array
    {
        $logs = [];
        $memberId = (int) $member->getKey();

        try {
            $records = AttendanceRecord::where('member_id', $memberId)
                ->when($projectIds !== [], fn ($q) => $q->whereIn('project_id', $projectIds))
                ->get(['attendance_date', 'check_in_at', 'check_out_at', 'attendance_type', 'status']);

            foreach ($records as $record) {
                $logs[] = [
                    'attendance_date' => $record->attendance_date?->toDateString(),
                    'check_in_at' => $record->check_in_at,
                    'check_out_at' => $record->check_out_at,
                    'duration_minutes' => null,
                    'attendance_type' => $record->attendance_type,
                    'status' => $record->status,
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        try {
            $visits = SurveyVisit::where('checked_in_by_member_id', $memberId)
                ->when($projectIds !== [], fn ($q) => $q->whereIn('project_id', $projectIds))
                ->get(['check_in_at', 'check_out_at', 'duration_minutes', 'status']);

            foreach ($visits as $visit) {
                $logs[] = [
                    'attendance_date' => $visit->check_in_at?->toDateString(),
                    'check_in_at' => $visit->check_in_at,
                    'check_out_at' => $visit->check_out_at,
                    'duration_minutes' => $visit->duration_minutes,
                    'attendance_type' => 'present',
                    'status' => $visit->status,
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->computeAttendanceMetrics($logs);
    }

    /**
     * Aggregate project-wide team attendance metrics when viewed by Admin/Manager role.
     *
     * @param array<int, int> $projectIds
     * @return array<string, mixed>|null
     */
    protected function aggregateTeamAttendance(array $projectIds): ?array
    {
        if ($projectIds === []) {
            return null;
        }

        $logs = [];
        try {
            $records = AttendanceRecord::whereIn('project_id', $projectIds)
                ->get(['member_id', 'attendance_date', 'check_in_at', 'check_out_at', 'attendance_type', 'status']);

            foreach ($records as $record) {
                $logs[] = [
                    'attendance_date' => $record->attendance_date?->toDateString(),
                    'check_in_at' => $record->check_in_at,
                    'check_out_at' => $record->check_out_at,
                    'duration_minutes' => null,
                    'attendance_type' => $record->attendance_type,
                    'status' => $record->status,
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->computeAttendanceMetrics($logs);
    }

    /**
     * Determine whether the member holds managerial authority justifying team attendance overview visibility.
     *
     * @param array<string, mixed> $context
     * @param array<int, int> $projectIds
     */
    protected function shouldIncludeTeamAttendance(Member $member, array $context, array $projectIds): bool
    {
        $resolver = app(MemberRoleRedirectResolver::class);
        $elevatedSlugs = ['super_admin', 'admin', 'project_admin', 'senior_survey_men', 'manager'];

        $activeRole = $context['active_role'] ?? null;
        if ($activeRole !== null) {
            $normalized = $resolver->normalizeRoleToken($activeRole->slug ?? '') ?? '';
            return in_array($normalized, $elevatedSlugs, true);
        }

        try {
            return MemberRoleAssignment::where('member_id', $member->getKey())
                ->where('status', 1)
                ->where(fn ($q) => $q->whereNull('project_id')->orWhereIn('project_id', $projectIds))
                ->whereHas('role', fn ($q) => $q->whereIn('slug', $elevatedSlugs)->where('status', 'active'))
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    protected function extractStringStatus(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \BackedEnum) {
            return strtolower(trim((string) $value->value));
        }
        if ($value instanceof \UnitEnum) {
            return strtolower(trim($value->name));
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            return strtolower(trim((string) $value));
        }
        if (is_scalar($value)) {
            return strtolower(trim((string) $value));
        }

        return '';
    }

    protected function parseTimestamp(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        if ($raw instanceof \DateTimeInterface) {
            return $raw->getTimestamp();
        }
        $ts = strtotime((string) $raw);
        return $ts === false ? null : $ts;
    }

    protected function extractDateKey(mixed $dateRaw, ?int $checkInTs): ?string
    {
        if ($dateRaw instanceof \DateTimeInterface) {
            return $dateRaw->format('Y-m-d');
        }
        if (is_string($dateRaw) && trim($dateRaw) !== '') {
            return substr(trim($dateRaw), 0, 10);
        }
        if ($checkInTs !== null) {
            return date('Y-m-d', $checkInTs);
        }

        return null;
    }

    protected function formatMinutes(int $minutes): string
    {
        $safe = max(0, $minutes);
        $hrs = intdiv($safe, 60);
        $mins = $safe % 60;
        return "{$hrs}h {$mins}m";
    }

    protected function taskDedupeKey(?string $taskCode, ?string $title, string $fallback): string
    {
        $code = strtolower(trim((string) $taskCode));
        if ($code !== '') {
            return 'code:' . $code;
        }
        $normTitle = strtolower(trim((string) $title));
        if ($normTitle !== '') {
            return 'title:' . $normTitle;
        }
        return $fallback;
    }
}
