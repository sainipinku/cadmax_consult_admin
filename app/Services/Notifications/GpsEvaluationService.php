<?php

namespace App\Services\Notifications;

use App\Models\AttendanceRecord;
use App\Models\EmployeeLocation;
use App\Models\Member;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SurveyVisit;
use App\Models\VehicleLocationPing;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluates live GPS pings and scheduled GPS health rules with Section 6 safeguards:
 * - Requires fresh, accurate timestamped coordinates for geofence decisions
 * - Never treats GPS signal loss as leaving a site
 * - Includes last_received_at and coordinates in alerts
 */
class GpsEvaluationService
{
    public function __construct(
        private readonly NotificationRuleService $ruleService,
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
    ) {
    }

    /**
     * Evaluate a newly recorded location ping for geofence arrival, boundary exit/breach, and signal restoration.
     */
    public function evaluateLocationPing(Member $member, EmployeeLocation $location): void
    {
        if (! Schema::hasTable('notifications') || ! Schema::hasTable('notification_cooldowns')) {
            return;
        }

        $capturedAt = $location->captured_at ? Carbon::parse($location->captured_at) : now();

        // 1. Always resolve active gps_signal_lost cooldown and emit gps_signal_restored if previously lost
        $lostDedupePrefix = "gps_signal_lost:member:{$member->id}";
        $resolvedCount = $this->dispatcher->resolveCooldown($lostDedupePrefix);
        if ($resolvedCount > 0) {
            $activeProject = $this->resolvePrimaryActiveProject($member);
            $supervisors = $this->recipients->resolveSupervisors($activeProject, null, $member);
            $targets = $supervisors->push($member);

            $this->dispatcher->dispatch(
                'gps_signal_restored',
                $targets,
                [
                    'project_id' => $activeProject?->id,
                    'project_name' => $activeProject?->name ?? 'Field Duty',
                    'company_id' => $activeProject?->company_id,
                    'member_id' => $member->id,
                    'actor_name' => $member->name,
                    'last_latitude' => (float) $location->latitude,
                    'last_longitude' => (float) $location->longitude,
                    'last_received_at' => $capturedAt->toIso8601String(),
                    'last_update_time' => $capturedAt->copy()->setTimezone('Asia/Kolkata')->format('h:i A'),
                ],
                $member,
                [
                    'allow_self' => true,
                    'dedupe_key' => "gps_signal_restored:member:{$member->id}",
                    'cooldown_minutes' => 5,
                ]
            );
        }

        // 2. Section 6 Safeguard: ignore stale points (> 10 min old) for live geofence evaluation
        if ($capturedAt->lt(now()->subMinutes(10))) {
            return;
        }

        $this->evaluateUnusualMovement($member, $location, $capturedAt);

        $projects = $this->resolveMonitoredProjectsForMember($member);
        foreach ($projects as $project) {
            if ($project->latitude === null || $project->longitude === null) {
                continue;
            }

            $rules = $this->ruleService->resolveEffective(
                $project->company_id ? (int) $project->company_id : null,
                (int) $project->id
            );

            // Accuracy safeguard
            $maxAccuracy = (int) ($rules['gps_max_accuracy_meters'] ?? 150);
            if ($location->accuracy !== null && (float) $location->accuracy > $maxAccuracy) {
                continue;
            }

            $radiusMeters = (int) ($rules['geofence_radius_meters'] ?? 250);
            $distanceMeters = self::haversineMeters(
                (float) $project->latitude,
                (float) $project->longitude,
                (float) $location->latitude,
                (float) $location->longitude
            );

            $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
            $admins = ! empty($rules['escalate_critical_to_admin'])
                ? $this->recipients->resolveAdmins($project, null, true, $member)
                : collect();
            $oversightTargets = $this->recipients->resolveTaskOversightRecipients($project, null, $member);

            if ($supervisors->isEmpty() && $admins->isEmpty() && $oversightTargets->isEmpty()) {
                continue;
            }

            $supervisorOrAdminTargets = $supervisors->isNotEmpty() ? $supervisors : $admins;
            $criticalTargets = $supervisors->merge($admins);

            $context = [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'member_id' => $member->id,
                'actor_name' => $member->name,
                'distance_meters' => (int) round($distanceMeters),
                'geofence_radius_meters' => $radiusMeters,
                'last_latitude' => (float) $location->latitude,
                'last_longitude' => (float) $location->longitude,
                'accuracy_meters' => $location->accuracy !== null ? (float) $location->accuracy : null,
                'last_received_at' => $capturedAt->toIso8601String(),
                'last_update_time' => $capturedAt->copy()->setTimezone('Asia/Kolkata')->format('h:i A'),
            ];

            $insideKey = "geofence_inside:project:{$project->id}:member:{$member->id}";
            $outsideKey = "geofence_outside:project:{$project->id}:member:{$member->id}";

            if ($distanceMeters <= $radiusMeters) {
                // Transitioned inside site: resolve any outside alert and notify reached_assigned_site once
                $wasOutside = $this->dispatcher->resolveCooldown($outsideKey) > 0;
                if ($wasOutside || ! $this->hasActiveCooldown($insideKey)) {
                    $this->dispatcher->dispatch(
                        'reached_assigned_site',
                        $oversightTargets,
                        $context,
                        $member,
                        [
                            'dedupe_key' => $insideKey,
                            'until_resolved' => true,
                        ]
                    );
                }
            } else {
                // Transitioned outside site during active monitored visit/duty
                $wasInside = $this->dispatcher->resolveCooldown($insideKey) > 0;
                $this->dispatcher->dispatch(
                    'outside_assigned_location',
                    $oversightTargets,
                    $context,
                    $member,
                    [
                        'dedupe_key' => $outsideKey,
                        'cooldown_minutes' => (int) ($rules['duplicate_cooldown_minutes'] ?? 30),
                    ]
                );

                if ($wasInside) {
                    $this->dispatcher->dispatch(
                        'left_assigned_site',
                        $supervisorOrAdminTargets,
                        $context,
                        $member,
                        [
                            'dedupe_key' => "geofence_left:project:{$project->id}:member:{$member->id}",
                            'cooldown_minutes' => (int) ($rules['duplicate_cooldown_minutes'] ?? 30),
                        ]
                    );
                }

                // Location deviation check when far beyond site boundary (> max(3 * radius, 2000m))
                $deviationThreshold = max($radiusMeters * 3, 2000);
                if ($distanceMeters >= $deviationThreshold) {
                    $this->dispatcher->dispatch(
                        'location_deviation',
                        $criticalTargets,
                        $context,
                        $member,
                        [
                            'dedupe_key' => "location_deviation:project:{$project->id}:member:{$member->id}",
                            'cooldown_minutes' => (int) ($rules['duplicate_cooldown_minutes'] ?? 30),
                        ]
                    );
                }
            }
        }
    }

    /**
     * Scheduled check for GPS signal loss on active monitored visits and end-of-day route availability.
     *
     * @return array{gps_signal_lost: int, daily_route_available: int}
     */
    public function evaluateScheduledGpsChecks(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $counts = ['gps_signal_lost' => 0, 'no_movement_detected' => 0, 'daily_route_available' => 0];

        if (! Schema::hasTable('construction_survey_visits')
            || ! Schema::hasTable('notifications')
            || ! Schema::hasTable('employee_locations')) {
            return $counts;
        }

        // 1. Active in-progress survey visits checked for GPS signal timeout
        $activeVisits = SurveyVisit::query()
            ->with(['project', 'checkedInBy'])
            ->whereNull('check_out_at')
            ->where('status', SurveyVisit::STATUS_IN_PROGRESS)
            ->get();

        foreach ($activeVisits as $visit) {
            $member = $visit->checkedInBy;
            $project = $visit->project;
            if (! $member || ! $project) {
                continue;
            }

            $rules = $this->ruleService->resolveEffective(
                $project->company_id ? (int) $project->company_id : null,
                (int) $project->id
            );
            $lostMinutes = (int) ($rules['gps_signal_lost_minutes'] ?? 15);

            $latestPing = EmployeeLocation::query()
                ->where('member_id', $member->id)
                ->orderByDesc('captured_at')
                ->orderByDesc('id')
                ->first();

            $lastUpdate = $latestPing?->captured_at
                ?? $member->location_captured_at
                ?? $visit->check_in_at;

            if (! $lastUpdate) {
                continue;
            }

            $lastCarbon = Carbon::parse($lastUpdate);
            $minutesSilent = (int) $lastCarbon->diffInMinutes($now);

            if ($minutesSilent >= $lostMinutes) {
                $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
                $targets = $supervisors->values();
                if (! empty($rules['escalate_critical_to_admin'])) {
                    $targets = $targets->merge($this->recipients->resolveAdmins($project, null, true, $member));
                }
                $targets = $targets->push($member);

                $sent = $this->dispatcher->dispatch(
                    'gps_signal_lost',
                    $targets,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'survey_visit_id' => $visit->id,
                        'member_id' => $member->id,
                        'actor_name' => $member->name,
                        'minutes' => $minutesSilent,
                        'last_received_at' => $lastCarbon->toIso8601String(),
                        'last_update_time' => $lastCarbon->copy()->setTimezone('Asia/Kolkata')->format('h:i A'),
                        'last_latitude' => $latestPing?->latitude ?? $member->latitude,
                        'last_longitude' => $latestPing?->longitude ?? $member->longitude,
                    ],
                    null,
                    [
                        'allow_self' => true,
                        'dedupe_key' => "gps_signal_lost:member:{$member->id}",
                        'until_resolved' => true,
                    ]
                );

                $counts['gps_signal_lost'] += $sent->count();
            } else {
                // GPS signal is healthy — check no_movement_detected across configured window
                $noMovementMinutes = (int) ($rules['gps_no_movement_minutes'] ?? 45);
                $noMovementRadius = (int) ($rules['gps_no_movement_radius_meters'] ?? 30);
                $maxAccuracy = (int) ($rules['gps_max_accuracy_meters'] ?? 150);
                $windowStart = $now->copy()->subMinutes($noMovementMinutes);

                $windowPings = EmployeeLocation::query()
                    ->where('member_id', $member->id)
                    ->where('captured_at', '>=', $windowStart)
                    ->where(function ($q) use ($maxAccuracy) {
                        $q->whereNull('accuracy')->orWhere('accuracy', '<=', $maxAccuracy);
                    })
                    ->orderBy('captured_at')
                    ->get();

                if ($windowPings->count() >= 2) {
                    $firstPing = $windowPings->first();
                    $lastPing = $windowPings->last();
                    $spanMinutes = (int) Carbon::parse($firstPing->captured_at)->diffInMinutes(Carbon::parse($lastPing->captured_at));

                    if ($spanMinutes >= (int) floor($noMovementMinutes * 0.75)) {
                        $maxDisplacement = 0.0;
                        foreach ($windowPings as $p) {
                            $dist = self::haversineMeters(
                                (float) $firstPing->latitude,
                                (float) $firstPing->longitude,
                                (float) $p->latitude,
                                (float) $p->longitude
                            );
                            if ($dist > $maxDisplacement) {
                                $maxDisplacement = $dist;
                            }
                        }

                        if ($maxDisplacement <= $noMovementRadius) {
                            $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
                            if ($supervisors->isNotEmpty()) {
                                $sent = $this->dispatcher->dispatch(
                                    'no_movement_detected',
                                    $supervisors,
                                    [
                                        'project_id' => $project->id,
                                        'project_name' => $project->name,
                                        'company_id' => $project->company_id,
                                        'survey_visit_id' => $visit->id,
                                        'member_id' => $member->id,
                                        'actor_name' => $member->name,
                                        'minutes' => $noMovementMinutes,
                                        'last_latitude' => (float) $lastPing->latitude,
                                        'last_longitude' => (float) $lastPing->longitude,
                                        'last_received_at' => Carbon::parse($lastPing->captured_at)->toIso8601String(),
                                    ],
                                    $member,
                                    [
                                        'dedupe_key' => "no_movement_detected:project:{$project->id}:member:{$member->id}",
                                        'cooldown_minutes' => (int) ($rules['duplicate_cooldown_minutes'] ?? 30),
                                    ]
                                );
                                $counts['no_movement_detected'] += $sent->count();
                            }
                        }
                    }
                }
            }
        }

        // 2. Daily route available check (after 18:00 IST or for checked-out visits today)
        $nowIst = $now->copy()->setTimezone('Asia/Kolkata');
        if ($nowIst->hour >= 18) {
            $todayDate = $nowIst->toDateString();
            $todayStartUtc = $nowIst->copy()->startOfDay()->setTimezone('UTC');

            $memberIdsWithRoutes = EmployeeLocation::query()
                ->where('captured_at', '>=', $todayStartUtc)
                ->distinct()
                ->pluck('member_id')
                ->all();

            foreach ($memberIdsWithRoutes as $memberId) {
                $member = Member::query()->find($memberId);
                if (! $member) {
                    continue;
                }

                $project = $this->resolvePrimaryActiveProject($member);
                if (! $project) {
                    continue;
                }

                $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
                if ($supervisors->isEmpty()) {
                    continue;
                }

                $sent = $this->dispatcher->dispatch(
                    'daily_route_available',
                    $supervisors,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'member_id' => $member->id,
                        'actor_name' => $member->name,
                        'date' => $todayDate,
                    ],
                    $member,
                    [
                        'dedupe_key' => "daily_route_available:project:{$project->id}:member:{$member->id}:{$todayDate}",
                        'cooldown_minutes' => 1440,
                    ]
                );

                $counts['daily_route_available'] += $sent->count();
            }
        }

        return $counts;
    }

    private function evaluateUnusualMovement(Member $member, EmployeeLocation $current, Carbon $capturedAt): void
    {
        $project = $this->resolvePrimaryActiveProject($member);
        if (! $project) {
            return;
        }

        $rules = $this->ruleService->resolveEffective(
            $project->company_id ? (int) $project->company_id : null,
            (int) $project->id
        );
        $maxAccuracy = (int) ($rules['gps_max_accuracy_meters'] ?? 150);
        if ($current->accuracy !== null && (float) $current->accuracy > $maxAccuracy) {
            return;
        }

        $previous = EmployeeLocation::query()
            ->where('member_id', $member->id)
            ->where('id', '!=', $current->id)
            ->where('captured_at', '>=', $capturedAt->copy()->subMinutes(60))
            ->where('captured_at', '<', $capturedAt)
            ->where(function ($q) use ($maxAccuracy) {
                $q->whereNull('accuracy')->orWhere('accuracy', '<=', $maxAccuracy);
            })
            ->orderByDesc('captured_at')
            ->first();

        if (! $previous) {
            return;
        }

        $elapsedSeconds = max(1, Carbon::parse($previous->captured_at)->diffInSeconds($capturedAt));
        $distanceMeters = self::haversineMeters(
            (float) $previous->latitude,
            (float) $previous->longitude,
            (float) $current->latitude,
            (float) $current->longitude
        );

        $speedKmh = ($distanceMeters / 1000.0) / ($elapsedSeconds / 3600.0);
        $speedLimit = (int) ($rules['gps_unusual_speed_kmh'] ?? 120);

        if ($elapsedSeconds >= 10 && $distanceMeters >= 500 && $speedKmh > $speedLimit) {
            $supervisors = $this->recipients->resolveSupervisors($project, null, $member);
            if ($supervisors->isNotEmpty()) {
                $this->dispatcher->dispatch(
                    'unusual_movement',
                    $supervisors,
                    [
                        'project_id' => $project->id,
                        'project_name' => $project->name,
                        'company_id' => $project->company_id,
                        'member_id' => $member->id,
                        'actor_name' => $member->name,
                        'reason' => round($speedKmh) . ' km/h speed jump detected',
                        'last_latitude' => (float) $current->latitude,
                        'last_longitude' => (float) $current->longitude,
                        'last_received_at' => $capturedAt->toIso8601String(),
                    ],
                    $member,
                    [
                        'dedupe_key' => "unusual_movement:member:{$member->id}",
                        'cooldown_minutes' => (int) ($rules['duplicate_cooldown_minutes'] ?? 30),
                    ]
                );
            }
        }
    }

    public static function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusMeters = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return $earthRadiusMeters * $c;
    }

    /**
     * @return \Illuminate\Support\Collection<int, Project>
     */
    private function resolveMonitoredProjectsForMember(Member $member)
    {
        $visitProjectIds = Schema::hasTable('construction_survey_visits')
            ? SurveyVisit::query()
                ->where('checked_in_by_member_id', $member->id)
                ->whereNull('check_out_at')
                ->whereNotNull('project_id')
                ->pluck('project_id')
                ->all()
            : [];

        $attendanceProjectIds = Schema::hasTable('construction_attendance_records')
            ? AttendanceRecord::query()
                ->where('member_id', $member->id)
                ->whereNull('check_out_at')
                ->whereNotNull('project_id')
                ->pluck('project_id')
                ->all()
            : [];

        $ids = array_values(array_unique(array_merge($visitProjectIds, $attendanceProjectIds)));
        if ($ids === []) {
            return collect();
        }

        return Project::query()->whereIn('id', $ids)->get();
    }

    private function resolvePrimaryActiveProject(Member $member): ?Project
    {
        $monitored = $this->resolveMonitoredProjectsForMember($member)->first();
        if ($monitored) {
            return $monitored;
        }

        if (Schema::hasTable('construction_project_team_members')) {
            $projectId = ProjectTeamMember::query()
                ->where('member_id', $member->id)
                ->where('status', 'active')
                ->latest('id')
                ->value('project_id');

            if ($projectId) {
                return Project::query()->find($projectId);
            }
        }

        return null;
    }

    private function hasActiveCooldown(string $dedupePrefix): bool
    {
        return \App\Models\NotificationCooldown::query()
            ->where(function ($q) use ($dedupePrefix) {
                $q->where('dedupe_key', $dedupePrefix)
                    ->orWhere('dedupe_key', 'like', $dedupePrefix . '|%');
            })
            ->whereNull('resolved_at')
            ->exists();
    }
}
