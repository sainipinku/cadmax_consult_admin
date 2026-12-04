<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\FcmTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Member Notifications
 */
class FcmTokenController extends Controller
{
    /**
     * Register or Refresh Mobile FCM Token
     *
     * Stores or updates the Firebase Cloud Messaging token for the authenticated member's mobile device.
     *
     * @tags Member Notifications
     */
    public function store(Request $request, FcmTokenService $fcmTokens): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json([
                'success' => false,
                'message' => 'Only member accounts can register FCM tokens.',
            ], 403);
        }

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:255'],
        ]);

        $record = $fcmTokens->registerForMember(
            $member,
            $validated['token'],
            $validated['device_id'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'FCM token registered successfully.',
            'data' => [
                'id' => $record->id,
                'device_id' => $record->device_id,
                'guard' => $record->guard,
            ],
        ]);
    }

    /**
     * Remove Mobile FCM Token
     *
     * Deactivates a device FCM token (or all registered tokens for the member).
     *
     * @tags Member Notifications
     */
    public function destroy(Request $request, FcmTokenService $fcmTokens): JsonResponse
    {
        $member = $request->user();
        if (! $member instanceof Member) {
            return response()->json([
                'success' => false,
                'message' => 'Only member accounts can manage FCM tokens.',
            ], 403);
        }

        $validated = $request->validate([
            'token' => ['nullable', 'string', 'max:4096'],
            'device_id' => ['nullable', 'string', 'max:255'],
            'all_devices' => ['nullable', 'boolean'],
        ]);

        if (empty($validated['token']) && empty($validated['device_id']) && empty($validated['all_devices'])) {
            return response()->json([
                'success' => false,
                'message' => 'Provide token, device_id, or all_devices=true.',
            ], 422);
        }

        $removed = $fcmTokens->removeForMember(
            $member,
            $validated['token'] ?? null,
            $validated['device_id'] ?? null,
            (bool) ($validated['all_devices'] ?? false)
        );

        return response()->json([
            'success' => true,
            'message' => 'FCM token removed.',
            'removed' => $removed,
        ]);
    }
}
