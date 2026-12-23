<?php

namespace App\Services\Notifications;

use App\Models\AttendanceRecord;
use App\Models\ConstructionActivityLog;
use App\Models\DailyProgressReport;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluates time-based & SLA-based notification rules (Phase 1 & Phase 2 scheduled checks).
 */
class ScheduledNotificationEvaluator
{
    public function __construct(
        private readonly NotificationRuleService $ruleService,
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
        private readonly GpsEvaluationService $gpsEvaluator,
    ) {
    }

    /**
     * Run all scheduled notification checks as of $now.
     *
     * @return array<string, int>
     */
    public function evaluateAll(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $summary = [
            'gps_signal_lost' => 0,
            'no_movement_detected' => 0,
            'daily_route_available' => 0,
            'assignment_not_accepted' => 0,
            'task_not_started' => 0,
            'task_delayed_overdue' => 0,
            'daily_report_pending' => 0,
            'daily_report_overdue' => 0,
            'no_daily_work_record' => 0,
            'approval_pending' => 0,
            'approval_overdue' => 0,
            'project_deadline_approaching' => 0,
            'project_overdue' => 0,
            'project_starting_soon' => 0,
            'project_inactive' => 0,
            'trip_delayed' => 0,
            'vehicle_document_expiring' => 0,
            'attendance_not_recorded' => 0,
        ];

        if (! Schema::hasTable('notifications') || ! Schema::hasTable('notification_cooldowns')) {
            return $summary;
        }

        $gpsCounts = $this->gpsEvaluator->evaluateScheduledGpsChecks($now);
        $summary['gps_signal_lost'] = $gpsCounts['gps_signal_lost'];
        $summary['no_movement_detected'] = $gpsCounts['no_movement_detected'];
        $summary['daily_route_available'] = $gpsCounts['daily_route_available'];

        $summary['assignment_not_accepted'] = $this->evaluateAssignmentsNotAccepted($now);
        $summary['task_not_started'] = $this->evaluateTasksNotStarted($now);
        $summary['task_delayed_overdue'] = $this->evaluateOverdueTasks($now);
        $dailyCounts = $this->evaluateDailyReportsAndWorkRecords($now);
        $summary['daily_report_pending'] = $dailyCounts['pending'];
        $summary['daily_report_overdue'] = $dailyCounts['overdue'];
        $summary['no_daily_work_record'] = $dailyCounts['no_record'];
        $approvalCounts = $this->evaluateApprovalsPendingAndOverdue($now);
        $summary['approval_pending'] = $approvalCounts['pending'];
        $summary['approval_overdue'] = $approvalCounts['overdue'];
        $projectCounts = $this->evaluateProjectDeadlines($now);
        $summary['project_deadline_approaching'] = $projectCounts['approaching'];
        $summary['project_overdue'] = $projectCounts['overdue'];
        $summary['project_starting_soon'] = $this->evaluateProjectsStartingSoon($now);
        $summary['project_inactive'] = $this->evaluateInactiveProjects($now);
        $summary['trip_delayed'] = $this->evaluateTripDelays($now);
        $summary['vehicle_document_expiring'] = $this->evaluateVehicleDocumentExpiries($now);
        $summary['attendance_not_recorded'] = $this->evaluateAttendanceNotRecorded($now);

        return $summary;
    }

    private function evaluateAssignmentsNotAccepted(Carbon $now): int
    {
        if (! Schema::hasTable('task_assignments')) {
            return 0;
        }

        $sent = 0;
        $assignments = TaskAssignment::query()
            ->with(['task.project', 'project', 'assignee'])
            ->where('status', 'pending_acceptance')
            ->whereNull('accepted_at')
            ->get();

        foreach ($assignments as $assignment) {
            $project = $assignment->project ?? $assignment->task?->project;
            $rules = $this->ruleService->resolveEffective($project?->company_id, $project?->id);
            $timeoutMinutes = (int) ($rules['assignment_acceptance_timeout_minutes'] ?? 60);

            if (! $assignment->created_at || $now->lt(Carbon::parse($assignment->created_at)->addMinutes($timeoutMinutes))) {
                continue;
            }

            $supervisors = $this->recipients->resolveSupervisors($project);
            if ($supervisors->isEmpty()) {
                continue;
            }

            $created = $this->dispatcher->dispatch(
                'assignment_not_accepted',
                $supervisors,
                [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name ?? 'Project',
                    'company_id' => $project?->company_id,
                    'task_id' => $assignment->task_id,
                    'task_title' => $assignment->task?->title ?? 'Task',
                    'assignee_name' => $assignment->assignee?->name ?? 'Surveyor',
                ],
                null,
                [
                    'dedupe_key' => "assignment_not_accepted:assignment:{$assignment->id}",
                    'cooldown_minutes' => 1440,
                ]
            );

            $sent += $created->count();
        }

        return $sent;
    }

    private function evaluateTasksNotStarted(Carbon $now): int
    {
        if (! Schema::hasTable('tasks')) {
            return 0;
        }

        $sent = 0;
        $tasks = Task::query()
            ->with('project')
            ->whereIn('status', ['pending', 'planned', 'not_started'])
            ->whereNotNull('start_date')
            ->get();

        foreach ($tasks as $task) {
            $project = $task->project;
            $rules = $this->ruleService->resolveEffective($project?->company_id, $project?->id);
            $graceMinutes = (int) ($rules['task_not_started_grace_minutes'] ?? 30);

            $scheduledStart = Carbon::parse($task->start_date, 'Asia/Kolkata');
            // If start_date is date-only midnight, assume 09:00 AM local shift start
            if ($scheduledStart->format('H:i:s') === '00:00:00') {
                $scheduledStart->setTime(9, 0, 0);
            }
            $scheduledStartUtc = $scheduledStart->copy()->setTimezone('UTC');

            if ($now->lt($scheduledStartUtc->copy()->addMinutes($graceMinutes))) {
                continue;
            }

            $supervisors = $this->recipients->resolveSupervisors($project);
            if ($supervisors->isEmpty()) {
                continue;
            }

            $created = $this->dispatcher->dispatch(
                'task_not_started',
                $supervisors,
                [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name ?? 'Project',
                    'company_id' => $project?->company_id,
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                ],
                null,
                [
                    'dedupe_key' => "task_not_started:task:{$task->id}",
                    'cooldown_minutes' => 1440,
                ]
            );

            $sent += $created->count();
        }

        return $sent;
    }

    private function evaluateOverdueTasks(Carbon $now): int
    {
        if (! Schema::hasTable('tasks')) {
            return 0;
        }

        $sent = 0;
        $hasEndDate = Schema::hasColumn('tasks', 'end_date');
        $hasDueDate = Schema::hasColumn('tasks', 'due_date');
        if (! $hasEndDate && ! $hasDueDate) {
            return 0;
        }

        $tasks = Task::query()
            ->with('project')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where(function ($q) use ($now, $hasEndDate, $hasDueDate) {
                if ($hasEndDate) {
                    $q->where('end_date', '<', $now);
                }
                if ($hasDueDate) {
                    $hasEndDate
                        ? $q->orWhere('due_date', '<', $now)
                        : $q->where('due_date', '<', $now);
                }
            })
            ->get();

        foreach ($tasks as $task) {
            $project = $task->project;
            $rules = $this->ruleService->resolveEffective($project?->company_id, $project?->id);
            $supervisors = $this->recipients->resolveSupervisors($project);
            $targets = $supervisors;

            if (! empty($rules['escalate_critical_to_admin'])) {
                $targets = $targets->merge($this->recipients->resolveAdmins($project, null, true));
            }

            if ($targets->isEmpty()) {
                continue;
            }

            $deadline = $task->end_date ?? $task->due_date;

            $created = $this->dispatcher->dispatch(
                'task_delayed_overdue',
                $targets,
                [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name ?? 'Project',
                    'company_id' => $project?->company_id,
                    'task_id' => $task->id,
                    'task_title' => $task->title,
                    'due_date' => $deadline ? Carbon::parse($deadline)->toDateString() : $now->toDateString(),
                ],
                null,
                [
                    'dedupe_key' => "task_delayed_overdue:task:{$task->id}:" . $now->toDateString(),
                    'cooldown_minutes' => 1440,
                ]
            );

            $sent += $created->count();
        }

        return $sent;
    }

    /**
     * @return array{pending: int, overdue: int, no_record: int}
     */
    private function evaluateDailyReportsAndWorkRecords(Carbon $now): array
    {
        $counts = ['pending' => 0, 'overdue' => 0, 'no_record' => 0];
        if (! Schema::hasTable('construction_projects')) {
            return $counts;
        }

        $nowIst = $now->copy()->setTimezone('Asia/Kolkata');
        $today = $nowIst->toDateString();
        $todayStartUtc = $nowIst->copy()->startOfDay()->setTimezone('UTC');

        $projects = Project::query()
            ->whereIn('status', ['active', 'in_progress'])
            ->get();

        foreach ($projects as $project) {
            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $cutoffStr = (string) ($rules['daily_report_cutoff_time'] ?? '19:00');
            [$h, $m] = array_pad(explode(':', $cutoffStr), 2, '00');
            $cutoffIst = $nowIst->copy()->setTime((int) $h, (int) $m, 0);
            $windowStart = $cutoffIst->copy()->subMinutes(60);

            $hasReportToday = (Schema::hasTable('construction_daily_progress_reports')
                    && DailyProgressReport::query()->where('project_id', $project->id)->whereDate('report_date', $today)->exists())
                || (Schema::hasTable('construction_survey_submissions')
                    && SurveySubmission::query()->where('project_id', $project->id)->where('submitted_at', '>=', $todayStartUtc)->exists());

            if ($hasReportToday) {
                continue;
            }

            $surveyors = $this->recipients->resolveProjectSurveyors($project);
            $supervisors = $this->recipients->resolveSupervisors($project);
            $targets = $surveyors->merge($supervisors);

            if ($nowIst->gte($windowStart) && $nowIst->lte($cutoffIst) && $targets->isNotEmpty()) {
                $created = $this->dispatcher->dispatch(
                    'daily_report_pending',
                    $targets,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'cutoff_time' => $cutoffStr,
                    ],
                    null,
                    [
                        'dedupe_key' => "daily_report_pending:project:{$project->id}:{$today}",
                        'cooldown_minutes' => 1440,
                    ]
                );
                $counts['pending'] += $created->count();
            } elseif ($nowIst->gt($cutoffIst)) {
                $hasWorkActivityToday = (Schema::hasTable('construction_survey_visits')
                        && SurveyVisit::query()->where('project_id', $project->id)->where('check_in_at', '>=', $todayStartUtc)->exists())
                    || (Schema::hasTable('construction_attendance_records')
                        && AttendanceRecord::query()->where('project_id', $project->id)->whereDate('attendance_date', $today)->exists());

                if ($hasWorkActivityToday && $targets->isNotEmpty()) {
                    $created = $this->dispatcher->dispatch(
                        'daily_report_overdue',
                        $targets,
                        [
                            'project_id' => $project->id,
                            'project_name' => $project->name,
                            'company_id' => $project->company_id,
                            'cutoff_time' => $cutoffStr,
                        ],
                        null,
                        [
                            'dedupe_key' => "daily_report_overdue:project:{$project->id}:{$today}",
                            'cooldown_minutes' => 1440,
                        ]
                    );
                    $counts['overdue'] += $created->count();
                } elseif (! $hasWorkActivityToday && $supervisors->isNotEmpty()) {
                    $created = $this->dispatcher->dispatch(
                        'no_daily_work_record',
                        $supervisors,
                        [
                            'project_id' => $project->id,
                            'project_name' => $project->name,
                            'company_id' => $project->company_id,
                            'cutoff_time' => $cutoffStr,
                        ],
                        null,
                        [
                            'dedupe_key' => "no_daily_work_record:project:{$project->id}:{$today}",
                            'cooldown_minutes' => 1440,
                        ]
                    );
                    $counts['no_record'] += $created->count();
                }
            }
        }

        return $counts;
    }

    /**
     * @return array{pending: int, overdue: int}
     */
    private function evaluateApprovalsPendingAndOverdue(Carbon $now): array
    {
        $counts = ['pending' => 0, 'overdue' => 0];
        if (! Schema::hasTable('construction_survey_submissions')) {
            return $counts;
        }

        $submissions = SurveySubmission::query()
            ->with('project')
            ->where('status', SurveySubmission::STATUS_SUBMITTED)
            ->whereNotNull('submitted_at')
            ->get();

        foreach ($submissions as $submission) {
            $project = $submission->project;
            if (! $project) {
                continue;
            }

            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $slaHours = (int) ($rules['approval_sla_hours'] ?? 24);
            $escalationHours = (int) ($rules['approval_escalation_hours'] ?? 48);
            $submittedAt = Carbon::parse($submission->submitted_at);

            $supervisors = $this->recipients->resolveSupervisors($project);

            if ($now->gte($submittedAt->copy()->addHours($escalationHours))) {
                $targets = $supervisors;
                if (! empty($rules['escalate_critical_to_admin'])) {
                    $targets = $targets->merge($this->recipients->resolveAdmins($project, null, true));
                }

                if ($targets->isNotEmpty()) {
                    $created = $this->dispatcher->dispatch(
                        'approval_overdue',
                        $targets,
                        [
                            'project_id' => $project->id,
                            'project_name' => $project->name,
                            'company_id' => $project->company_id,
                            'submission_id' => $submission->id,
                            'survey_visit_id' => $submission->survey_visit_id,
                        ],
                        null,
                        [
                            'dedupe_key' => "approval_overdue:submission:{$submission->id}:" . $now->toDateString(),
                            'cooldown_minutes' => 1440,
                        ]
                    );
                    $counts['overdue'] += $created->count();
                }
            } elseif ($now->gte($submittedAt->copy()->addHours($slaHours)) && $supervisors->isNotEmpty()) {
                $created = $this->dispatcher->dispatch(
                    'approval_pending',
                    $supervisors,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'submission_id' => $submission->id,
                        'survey_visit_id' => $submission->survey_visit_id,
                    ],
                    null,
                    [
                        'dedupe_key' => "approval_pending:submission:{$submission->id}:" . $now->toDateString(),
                        'cooldown_minutes' => 1440,
                    ]
                );
                $counts['pending'] += $created->count();
            }
        }

        return $counts;
    }

    /**
     * @return array{approaching: int, overdue: int}
     */
    private function evaluateProjectDeadlines(Carbon $now): array
    {
        $counts = ['approaching' => 0, 'overdue' => 0];
        if (! Schema::hasTable('construction_projects')) {
            return $counts;
        }

        $today = $now->copy()->startOfDay();
        $projects = Project::query()
            ->whereNotIn('status', ['completed', 'closed', 'cancelled'])
            ->whereNotNull('expected_end_date')
            ->get();

        foreach ($projects as $project) {
            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $warningDays = (int) ($rules['project_deadline_warning_days'] ?? 3);
            $dueDate = Carbon::parse($project->expected_end_date)->startOfDay();

            $targets = $this->recipients->resolveSupervisors($project)
                ->merge($this->recipients->resolveAdmins($project, null, true));

            if ($targets->isEmpty()) {
                continue;
            }

            if ($dueDate->lt($today)) {
                $created = $this->dispatcher->dispatch(
                    'project_overdue',
                    $targets,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'due_date' => $dueDate->toDateString(),
                    ],
                    null,
                    [
                        'dedupe_key' => "project_overdue:project:{$project->id}:" . $today->toDateString(),
                        'cooldown_minutes' => 1440,
                    ]
                );
                $counts['overdue'] += $created->count();
            } elseif ($today->diffInDays($dueDate, false) <= $warningDays) {
                $created = $this->dispatcher->dispatch(
                    'project_deadline_approaching',
                    $targets,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'due_date' => $dueDate->toDateString(),
                    ],
                    null,
                    [
                        'dedupe_key' => "project_deadline_approaching:project:{$project->id}:" . $today->toDateString(),
                        'cooldown_minutes' => 1440,
                    ]
                );
                $counts['approaching'] += $created->count();
            }
        }

        return $counts;
    }

    private function evaluateTripDelays(Carbon $now): int
    {
        if (! Schema::hasTable('construction_vehicle_assignments')) {
            return 0;
        }

        $sent = 0;
        $assignments = VehicleAssignment::query()
            ->with(['project', 'driver', 'vehicle'])
            ->where('status', 'active')
            ->whereNotNull('assigned_to')
            ->get();

        foreach ($assignments as $assignment) {
            $project = $assignment->project;
            $rules = $this->ruleService->resolveEffective($project?->company_id, $project?->id);
            $graceMinutes = (int) ($rules['trip_delay_grace_minutes'] ?? 30);
            $expectedEnd = Carbon::parse($assignment->assigned_to);

            if ($now->lt($expectedEnd->copy()->addMinutes($graceMinutes))) {
                continue;
            }

            $supervisors = $this->recipients->resolveSupervisors($project);
            if ($supervisors->isEmpty()) {
                continue;
            }

            $created = $this->dispatcher->dispatch(
                'trip_delayed',
                $supervisors,
                [
                    'project_id' => $project?->id,
                    'project_name' => $project?->name ?? 'Fleet Schedule',
                    'company_id' => $project?->company_id,
                    'trip_id' => $assignment->id,
                    'vehicle_id' => $assignment->vehicle_id,
                    'actor_name' => $assignment->driver?->name ?? 'Driver',
                ],
                null,
                [
                    'dedupe_key' => "trip_delayed:assignment:{$assignment->id}:" . $now->toDateString(),
                    'cooldown_minutes' => 1440,
                ]
            );
            $sent += $created->count();
        }

        return $sent;
    }

    private function evaluateVehicleDocumentExpiries(Carbon $now): int
    {
        if (! Schema::hasTable('vehicles')) {
            return 0;
        }

        $sent = 0;
        $today = $now->copy()->startOfDay();
        $vehicles = Vehicle::query()->get();

        foreach ($vehicles as $vehicle) {
            $companyId = $vehicle->company_id ? (int) $vehicle->company_id : null;
            $rules = $this->ruleService->resolveEffective($companyId, null);
            $warningDays = (int) ($rules['vehicle_doc_expiry_warning_days'] ?? 15);
            $vehicleName = trim((string) ($vehicle->vehicle_number ?: $vehicle->vehicle_name ?: 'Vehicle #' . $vehicle->id));

            $docsToCheck = [
                'Insurance' => $vehicle->insurance_end_date,
                'PUC Certificate' => $vehicle->puc_expiry_date,
            ];

            foreach ($docsToCheck as $docLabel => $rawDate) {
                if (! $rawDate) {
                    continue;
                }

                $expiry = Carbon::parse($rawDate)->startOfDay();
                $daysLeft = $today->diffInDays($expiry, false);
                if ($daysLeft > $warningDays) {
                    continue;
                }

                $admins = $this->recipients->resolveAdmins(null, $companyId, true);
                if ($admins->isEmpty()) {
                    continue;
                }

                $created = $this->dispatcher->dispatch(
                    'vehicle_document_expiring',
                    $admins,
                    [
                        'company_id' => $companyId,
                        'vehicle_id' => $vehicle->id,
                        'vehicle_name' => $vehicleName,
                        'document_name' => $docLabel,
                        'expiry_date' => $expiry->toDateString(),
                    ],
                    null,
                    [
                        'dedupe_key' => "vehicle_doc_expiring:v:{$vehicle->id}:{$docLabel}:" . $today->toDateString(),
                        'cooldown_minutes' => 1440,
                    ]
                );
                $sent += $created->count();
            }
        }

        return $sent;
    }

    private function evaluateAttendanceNotRecorded(Carbon $now): int
    {
        if (! Schema::hasTable('construction_projects')
            || ! Schema::hasTable('construction_project_team_members')
            || ! Schema::hasTable('construction_attendance_records')) {
            return 0;
        }

        $sent = 0;
        $nowIst = $now->copy()->setTimezone('Asia/Kolkata');
        $today = $nowIst->toDateString();

        $projects = Project::query()
            ->whereIn('status', ['active', 'in_progress'])
            ->get();

        foreach ($projects as $project) {
            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $cutoffStr = (string) ($rules['attendance_cutoff_time'] ?? '10:30');
            [$h, $m] = array_pad(explode(':', $cutoffStr), 2, '00');
            $cutoffIst = $nowIst->copy()->setTime((int) $h, (int) $m, 0);

            if ($nowIst->lte($cutoffIst)) {
                continue;
            }

            $supervisors = $this->recipients->resolveSupervisors($project);
            if ($supervisors->isEmpty()) {
                continue;
            }

            $teamMembers = ProjectTeamMember::query()
                ->with('member')
                ->where('project_id', $project->id)
                ->where('status', 'active')
                ->get();

            foreach ($teamMembers as $ptm) {
                $member = $ptm->member;
                if (! $member) {
                    continue;
                }

                $hasAttendance = AttendanceRecord::query()
                    ->where('member_id', $member->id)
                    ->whereDate('attendance_date', $today)
                    ->exists();

                if ($hasAttendance) {
                    continue;
                }

                $created = $this->dispatcher->dispatch(
                    'attendance_not_recorded',
                    $supervisors,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'member_id' => $member->id,
                        'member_name' => $member->name,
                        'date' => $today,
                    ],
                    null,
                    [
                        'dedupe_key' => "attendance_not_recorded:project:{$project->id}:member:{$member->id}:{$today}",
                        'cooldown_minutes' => 1440,
                    ]
                );
                $sent += $created->count();
            }
        }

        return $sent;
    }

    private function evaluateProjectsStartingSoon(Carbon $now): int
    {
        if (! Schema::hasTable('construction_projects')) {
            return 0;
        }

        $sent = 0;
        $today = $now->copy()->startOfDay();
        $projects = Project::query()
            ->whereNotIn('status', ['completed', 'closed', 'cancelled'])
            ->whereNotNull('start_date')
            ->get();

        foreach ($projects as $project) {
            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $soonDays = (int) ($rules['project_starting_soon_days'] ?? 2);
            $startDate = Carbon::parse($project->start_date)->startOfDay();
            $daysUntil = $today->diffInDays($startDate, false);

            if ($daysUntil < 0 || $daysUntil > $soonDays) {
                continue;
            }

            $targets = $this->recipients->resolveProjectTeam($project)
                ->merge($this->recipients->resolveTaskOversightRecipients($project));
            if ($targets->isEmpty()) {
                continue;
            }

            $created = $this->dispatcher->dispatch(
                'project_starting_soon',
                $targets,
                [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'start_date' => $startDate->toDateString(),
                ],
                null,
                [
                    'dedupe_key' => "project_starting_soon:project:{$project->id}:" . $startDate->toDateString(),
                    'cooldown_minutes' => 1440,
                ]
            );
            $sent += $created->count();
        }

        return $sent;
    }

    private function evaluateInactiveProjects(Carbon $now): int
    {
        if (! Schema::hasTable('construction_projects')) {
            return 0;
        }

        $sent = 0;
        $projects = Project::query()
            ->whereIn('status', ['active', 'in_progress'])
            ->get();

        foreach ($projects as $project) {
            $rules = $this->ruleService->resolveEffective($project->company_id ? (int) $project->company_id : null, $project->id);
            $inactivityDays = (int) ($rules['project_inactivity_days'] ?? 5);
            $cutoff = $now->copy()->subDays($inactivityDays);

            $recentActivity = (Schema::hasTable('construction_activity_logs')
                    && ConstructionActivityLog::query()->where('project_id', $project->id)->where('created_at', '>=', $cutoff)->exists())
                || (Schema::hasTable('construction_survey_visits')
                    && SurveyVisit::query()->where('project_id', $project->id)->where('check_in_at', '>=', $cutoff)->exists())
                || (Schema::hasTable('construction_daily_progress_reports')
                    && DailyProgressReport::query()->where('project_id', $project->id)->where('created_at', '>=', $cutoff)->exists());

            if ($recentActivity) {
                continue;
            }

            if ($project->updated_at && Carbon::parse($project->updated_at)->gte($cutoff)) {
                continue;
            }

            $supervisors = $this->recipients->resolveSupervisors($project);
            if ($supervisors->isEmpty()) {
                continue;
            }

            $created = $this->dispatcher->dispatch(
                'project_inactive',
                $supervisors,
                [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'days' => $inactivityDays,
                ],
                null,
                [
                    'dedupe_key' => "project_inactive:project:{$project->id}:" . $now->toDateString(),
                    'cooldown_minutes' => 1440,
                ]
            );
            $sent += $created->count();
        }

        return $sent;
    }
}
