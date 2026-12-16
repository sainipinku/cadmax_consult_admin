<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Concerns\ResolvesAppNotificationContext;
use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationPreferenceService;
use App\Support\NotificationEventCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    use ResolvesAppNotificationContext;

    public function index(Request $request): Response
    {
        $member = Auth::guard('member')->user();
        abort_unless($member !== null, 401);

        return Inertia::render('Member/Notifications/Index', [
            'categories' => NotificationEventCatalog::CATEGORIES,
            'unread' => $member->unreadAppNotificationsCount('member'),
            'unreadByCategory' => $this->unreadNotificationsByCategoryForActor($member, 'member'),
            'initialCategory' => $request->string('category')->toString() ?: 'all',
            'initialStatus' => $request->string('status')->toString() ?: 'all',
        ]);
    }

    public function preferences(NotificationPreferenceService $preferenceService): Response
    {
        $member = Auth::guard('member')->user();
        abort_unless($member !== null, 401);

        return Inertia::render('Member/Notifications/Preferences', [
            'preferences' => $preferenceService->getPreferencesPayload($member),
            'categories' => NotificationEventCatalog::CATEGORIES,
        ]);
    }

    public function updatePreferences(Request $request, NotificationPreferenceService $preferenceService)
    {
        $member = Auth::guard('member')->user();
        abort_unless($member !== null, 401);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.category' => ['nullable', 'string', 'max:64'],
            'items.*.event_key' => ['nullable', 'string', 'max:100'],
            'items.*.push_enabled' => ['nullable', 'boolean'],
            'items.*.email_enabled' => ['nullable', 'boolean'],
            'items.*.in_app_enabled' => ['nullable', 'boolean'],
        ]);

        $result = $preferenceService->updatePreferences($member, $validated['items']);

        return response()->json([
            'success' => true,
            'message' => 'Notification preferences saved.',
            'data' => $result['preferences'],
            'skipped_policy_locked' => $result['skipped_policy_locked'],
        ]);
    }

    /**
     * Always scope /member/api/notifications/* to the authenticated member guard.
     *
     * @return array<int, string>
     */
    protected function notificationGuardPriority(): array
    {
        return ['member'];
    }
}
