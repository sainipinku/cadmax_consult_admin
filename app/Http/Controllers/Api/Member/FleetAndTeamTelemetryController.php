<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Project;
use App\Models\Vehicle;
use App\Models\VehicleIssue;
use App\Services\Notifications\FleetAndTeamNotificationCoordinator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Driver, Fleet & Team Telemetry
 */
class FleetAndTeamTelemetryController extends Controller
{
    public function __construct(
        private readonly FleetAndTeamNotificationCoordinator $coordinator
    ) {
    }

    /**
     * Report Vehicle Issue / Fault
     */
    public function reportVehicleIssue(Request $request, Vehicle $vehicle): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'issue_type' => ['nullable', 'string', 'max:64'],
            'severity' => ['nullable', 'string', 'in:low,medium,high,critical'],
            'title' => ['nullable', 'string', 'max:191'],
            'description' => ['required', 'string', 'max:3000'],
        ]);

        $project = ! empty($validated['project_id'])
            ? Project::query()->find((int) $validated['project_id'])
            : null;

        $issue = VehicleIssue::create([
            'company_id' => $vehicle->company_id ?? $project?->company_id,
            'project_id' => $project?->id,
            'vehicle_id' => $vehicle->id,
            'reported_by_member_id' => $member->id,
            'issue_type' => $validated['issue_type'] ?? 'mechanical',
            'severity' => $validated['severity'] ?? 'high',
            'title' => $validated['title'] ?? 'Vehicle Fault Reported',
            'description' => $validated['description'],
            'status' => 'open',
        ]);

        $this->coordinator->notifyVehicleIssueReported($issue->loadMissing('vehicle'), $member);

        return response()->json([
            'success' => true,
            'message' => 'Vehicle issue reported successfully.',
            'data' => $issue,
        ], 201);
    }

    /**
     * Report Driver Unavailability
     */
    public function reportDriverUnavailability(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'dates' => ['nullable', 'string', 'max:191'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $project = ! empty($validated['project_id'])
            ? Project::query()->find((int) $validated['project_id'])
            : null;

        $this->coordinator->notifyDriverUnavailable(
            $member,
            $project,
            $validated['reason'] ?? null,
            $validated['dates'] ?? now()->toDateString()
        );

        return response()->json([
            'success' => true,
            'message' => 'Driver unavailability reported.',
        ]);
    }

    /**
     * Report Trip Started / Completed
     */
    public function reportTripStatus(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:started,completed'],
            'project_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'trip_id' => ['nullable', 'integer'],
        ]);

        $project = ! empty($validated['project_id'])
            ? Project::query()->find((int) $validated['project_id'])
            : null;

        $this->coordinator->notifyTripStatus($project, $member, $validated['status'], [
            'vehicle_id' => $validated['vehicle_id'] ?? null,
            'trip_id' => $validated['trip_id'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Trip {$validated['status']} notification sent.",
        ]);
    }

    /**
     * Submit Employee Leave / Unavailability
     */
    public function submitLeaveOrUnavailability(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'dates' => ['required', 'string', 'max:191'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $project = ! empty($validated['project_id'])
            ? Project::query()->find((int) $validated['project_id'])
            : null;

        $this->coordinator->notifyLeaveOrUnavailabilitySubmitted(
            $member,
            $validated['dates'],
            $validated['reason'] ?? null,
            $project
        );

        return response()->json([
            'success' => true,
            'message' => 'Leave / unavailability submitted and supervisor notified.',
        ]);
    }
}
