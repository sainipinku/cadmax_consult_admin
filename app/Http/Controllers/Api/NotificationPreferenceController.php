<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SuperAdmin;
use App\Services\Notifications\NotificationPreferenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Member Notifications
 */
class NotificationPreferenceController extends Controller
{
    public function __construct(
        private readonly NotificationPreferenceService $preferenceService
    ) {
    }

    /**
     * Get Notification Preferences
     *
     * Returns category-level and event-level push/email/in-app preferences, including policy-locked alerts.
     */
    public function show(Request $request): JsonResponse
    {
        $recipient = $this->resolveRecipient($request);
        if ($recipient instanceof JsonResponse) {
            return $recipient;
        }

        return response()->json([
            'success' => true,
            'data' => $this->preferenceService->getPreferencesPayload($recipient),
        ]);
    }

    /**
     * Update Notification Preferences
     *
     * Updates non-critical push/email/in-app notification preferences; policy-locked critical alerts remain enabled.
     */
    public function update(Request $request): JsonResponse
    {
        $recipient = $this->resolveRecipient($request);
        if ($recipient instanceof JsonResponse) {
            return $recipient;
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.category' => ['nullable', 'string', 'max:64'],
            'items.*.event_key' => ['nullable', 'string', 'max:100'],
            'items.*.push_enabled' => ['nullable', 'boolean'],
            'items.*.email_enabled' => ['nullable', 'boolean'],
            'items.*.in_app_enabled' => ['nullable', 'boolean'],
        ]);

        $result = $this->preferenceService->updatePreferences($recipient, $validated['items']);

        return response()->json([
            'success' => true,
            'message' => 'Notification preferences updated.',
            'data' => $result['preferences'],
            'skipped_policy_locked' => $result['skipped_policy_locked'],
        ]);
    }

    private function resolveRecipient(Request $request): Model|JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Member && ! $user instanceof SuperAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Authenticated member or admin account required.',
            ], 403);
        }

        return $user;
    }
}
