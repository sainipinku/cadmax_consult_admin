<?php

namespace App\Services\Notifications;

use App\Models\AttendanceRecord;
use App\Models\Construction\Project as ConstructionProject;
use App\Models\Member;
use App\Models\Project;
use App\Models\VehicleAssignment;
use App\Models\VehicleIssue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Coordinates Category G (Driver & Vehicle) and Category H (Employee & Team) notifications.
 */
class FleetAndTeamNotificationCoordinator
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
    ) {
    }

    public function notifyVehicleAndDriverAssigned(
        VehicleAssignment $assignment,
        bool $notifyDriver = true,
        bool $notifyTeam = true,
        ?Model $actor = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $project = $assignment->project_id ? Project::query()->find($assignment->project_id) : null;
        $driver = $assignment->driver_member_id ? Member::query()->find($assignment->driver_member_id) : null;
        $vehicle = $assignment->vehicle;
        $vehicleName = trim((string) ($vehicle?->registration_number ?: $vehicle?->vehicle_code ?: 'Vehicle'));

        $context = [
            'project_id' => $project?->id,
            'project_name' => $project?->name ?? 'Project',
            'company_id' => $project?->company_id,
            'vehicle_id' => $assignment->vehicle_id,
            'vehicle_name' => $vehicleName,
            'trip_id' => $assignment->id,
        ];

        if ($notifyDriver && $driver) {
            $driverTargets = collect([$driver]);
            if ($project) {
                $driverTargets = $driverTargets->merge(
                    $this->recipients->resolveTaskOversightRecipients($project, null, $actor)
                );
            }

            $this->dispatcher->dispatch(
                'driver_assigned',
                $driverTargets,
                $context,
                $actor,
                [
                    'dedupe_key' => "driver_assigned:assignment:{$assignment->id}:driver:{$driver->id}",
                    'cooldown_minutes' => 5,
                ]
            );
        }

        if ($notifyTeam) {
            $targets = collect();
            if ($driver) {
                $targets->push($driver);
            }
            if ($project) {
                $targets = $targets->merge($this->recipients->resolveProjectTeam($project, $actor));
            }

            if ($targets->isNotEmpty()) {
                $this->dispatcher->dispatch(
                    'vehicle_assigned_or_changed',
                    $targets,
                    $context,
                    $actor,
                    [
                        'dedupe_key' => "vehicle_assigned_or_changed:assignment:{$assignment->id}:v:{$assignment->vehicle_id}:d:{$assignment->driver_member_id}",
                        'cooldown_minutes' => 5,
                    ]
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyTripStatus(Project|ConstructionProject|null $project, Member $driver, string $status, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $recipients = $this->recipients->resolveTaskOversightRecipients($project, null, $driver);
        if ($recipients->isEmpty()) {
            return;
        }

        $eventKey = $status === 'completed' ? 'trip_completed' : 'trip_started';
        $this->dispatcher->dispatch(
            $eventKey,
            $recipients,
            array_merge([
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Project',
                'company_id' => $project?->company_id,
                'actor_name' => $driver->name,
                'member_id' => $driver->id,
            ], $extra),
            $driver,
            [
                'dedupe_key' => "{$eventKey}:driver:{$driver->id}:project:" . ($project?->id ?? 0) . ':' . now()->format('Y-m-d-H'),
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyDriverUnavailable(Member $driver, Project|ConstructionProject|null $project = null, ?string $reason = null, ?string $dates = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $supervisors = $this->recipients->resolveSupervisors($project, null, $driver);
        if ($supervisors->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'driver_unavailable',
            $supervisors,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Fleet Schedule',
                'company_id' => $project?->company_id,
                'member_id' => $driver->id,
                'actor_name' => $driver->name,
                'reason' => $reason,
                'dates' => $dates,
            ],
            $driver,
            [
                'dedupe_key' => "driver_unavailable:driver:{$driver->id}:" . now()->toDateString(),
                'cooldown_minutes' => 30,
            ]
        );
    }

    public function notifyVehicleIssueReported(VehicleIssue $issue, Member $reporter): void
    {
        if (! $this->isReady()) {
            return;
        }

        $project = $issue->project_id ? Project::query()->find($issue->project_id) : null;
        $companyId = $issue->company_id ?? $project?->company_id;
        $supervisors = $this->recipients->resolveSupervisors($project, $companyId ? (int) $companyId : null, $reporter);
        $admins = $this->recipients->resolveAdmins($project, $companyId ? (int) $companyId : null, true, $reporter);
        $targets = $supervisors->merge($admins);

        if ($targets->isEmpty()) {
            return;
        }

        $vehicleName = $issue->vehicle?->vehicle_number
            ?? $issue->vehicle?->vehicle_name
            ?? ('Vehicle #' . $issue->vehicle_id);

        $this->dispatcher->dispatch(
            'vehicle_issue_reported',
            $targets,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Fleet Operations',
                'company_id' => $companyId,
                'vehicle_id' => $issue->vehicle_id,
                'vehicle_name' => $vehicleName,
                'issue_title' => $issue->title ?: $issue->issue_type,
                'reason' => $issue->description,
                'actor_name' => $reporter->name,
            ],
            $reporter,
            [
                'dedupe_key' => "vehicle_issue_reported:{$issue->id}",
                'cooldown_minutes' => 5,
            ]
        );
    }

    public function notifyTeamMemberAddedOrRemoved(
        Project|ConstructionProject $project,
        Member $member,
        string $action,
        ?Model $actor = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $eventKey = $action === 'removed' ? 'team_member_removed' : 'team_member_added';

        $supervisorsAndAdmins = $this->recipients->resolveSupervisors($project, null, $actor)
            ->merge($this->recipients->resolveAdmins($project, null, true, $actor));

        if ($supervisorsAndAdmins->isNotEmpty()) {
            $this->dispatcher->dispatch(
                $eventKey,
                $supervisorsAndAdmins,
                [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'member_id' => $member->id,
                    'member_name' => $member->name,
                ],
                $actor,
                [
                    'dedupe_key' => "{$eventKey}:project:{$project->id}:member:{$member->id}:" . now()->format('Y-m-d-H-i'),
                    'cooldown_minutes' => 1,
                ]
            );
        }

        $this->notifyTeamCompositionChanged($project, $actor, [
            'member_id' => $member->id,
            'member_name' => $member->name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function notifyTeamCompositionChanged(Project|ConstructionProject $project, ?Model $actor = null, array $extra = []): void
    {
        if (! $this->isReady()) {
            return;
        }

        $team = $this->recipients->resolveProjectTeam($project, $actor);
        if ($team->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'team_composition_changed',
            $team,
            array_merge([
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
            ], $extra),
            $actor,
            [
                'dedupe_key' => "team_composition_changed:project:{$project->id}:" . now()->format('Y-m-d-H-i'),
                'cooldown_minutes' => 2,
            ]
        );
    }

    public function notifyLeaveOrUnavailabilitySubmitted(
        Member $member,
        string $dates,
        ?string $reason = null,
        Project|ConstructionProject|null $project = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
        if ($supervisors->isEmpty()) {
            return;
        }

        $this->dispatcher->dispatch(
            'leave_unavailability_submitted',
            $supervisors,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Team Schedule',
                'company_id' => $project?->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
                'dates' => $dates,
                'reason' => $reason,
            ],
            $member,
            [
                'dedupe_key' => "leave_unavailability:member:{$member->id}:{$dates}",
                'cooldown_minutes' => 10,
            ]
        );
    }

    public function notifyFieldDutyStartedOrCompleted(
        AttendanceRecord $record,
        string $phase,
        Member $member,
        Project|ConstructionProject|null $project = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $project = $project ?? ($record->project_id ? Project::query()->find($record->project_id) : null);
        $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
        if ($supervisors->isEmpty()) {
            return;
        }

        $eventKey = $phase === 'completed' ? 'field_duty_completed' : 'field_duty_started';
        $this->dispatcher->dispatch(
            $eventKey,
            $supervisors,
            [
                'project_id' => $project?->id,
                'project_name' => $project?->name ?? 'Field Duty',
                'company_id' => $project?->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
            ],
            $member,
            [
                'dedupe_key' => "{$eventKey}:attendance:{$record->id}",
                'cooldown_minutes' => 10,
            ]
        );
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications');
    }
}
