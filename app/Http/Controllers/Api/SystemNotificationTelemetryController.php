<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\ResolvesConstructionActor;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\NotificationAppVersion;
use App\Models\SuperAdmin;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Account & System Telemetry
 */
class SystemNotificationTelemetryController extends Controller
{
    use ResolvesConstructionActor;

    public function __construct(
        private readonly LifecycleAndSystemNotificationCoordinator $coordinator
    ) {
    }

    /**
     * Get Latest App Version Config
     */
    public function latestAppVersion(Request $request): JsonResponse
    {
        $platform = strtolower(trim($request->string('platform', 'all')->toString()));

        $latest = NotificationAppVersion::query()
            ->when(
                in_array($platform, ['android', 'ios'], true),
                static fn ($q) => $q->whereIn('platform', ['all', $platform])
            )
            ->latest('id')
            ->first();

        return response()->json([
            'success' => true,
            'data' => $latest,
        ]);
    }

    /**
     * Broadcast App Update Available (Admin / SuperAdmin)
     */
    public function broadcastAppUpdate(Request $request): JsonResponse
    {
        $actor = $this->constructionActor();
        $isAdmin = $actor instanceof SuperAdmin
            || ($actor instanceof Member && $this->memberHasCompanyWideAdminRole($actor) && ! $this->isActingInNonAdminRole($actor));

        if (! $actor || ! $isAdmin) {
            return response()->json(['success' => false, 'message' => 'Admin privileges required.'], 403);
        }

        $validated = $request->validate([
            'platform' => ['nullable', 'string', 'in:all,android,ios'],
            'version_code' => ['required', 'string', 'max:32'],
            'version_name' => ['required', 'string', 'max:64'],
            'is_mandatory' => ['nullable', 'boolean'],
            'release_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $version = NotificationAppVersion::create([
            'platform' => $validated['platform'] ?? 'all',
            'version_code' => $validated['version_code'],
            'version_name' => $validated['version_name'],
            'is_mandatory' => (bool) ($validated['is_mandatory'] ?? false),
            'release_notes' => $validated['release_notes'] ?? null,
            'broadcasted_at' => now(),
            'created_by_type' => $actor::class,
            'created_by_id' => $actor->getKey(),
        ]);

        $notifiedCount = $this->coordinator->broadcastAppUpdate($version, $actor);

        return response()->json([
            'success' => true,
            'message' => 'App update notification broadcasted.',
            'notified_users' => $notifiedCount,
            'data' => $version,
        ], 201);
    }

    /**
     * Report Offline Data Sync Completed / Failed
     */
    public function reportSyncStatus(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:completed,failed'],
            'count' => ['nullable', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->coordinator->notifyDataSyncStatus(
            $member,
            $validated['status'],
            (int) ($validated['count'] ?? 1),
            $validated['reason'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => "Data sync {$validated['status']} notification recorded.",
        ]);
    }

    /**
     * Report Internet Connection Lost / Restored
     */
    public function reportConnectivityStatus(Request $request): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json(['success' => false, 'message' => 'Member account required.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:lost,restored'],
        ]);

        $this->coordinator->notifyConnectivityStatus($member, $validated['status']);

        return response()->json([
            'success' => true,
            'message' => "Connectivity {$validated['status']} notification recorded.",
        ]);
    }
}
