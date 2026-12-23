<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Concerns\ResolvesAppNotificationContext;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\SuperAdmin;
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
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $actor = $context['user'];
        $model = $context['model'];

        return Inertia::render('Member/Notifications/Index', [
            'categories' => NotificationEventCatalog::CATEGORIES,
            'unread' => $this->unreadNotificationsCountForActor($actor, $model),
            'unreadByCategory' => $this->unreadNotificationsByCategoryForActor($actor, $model),
            'initialCategory' => $request->string('category')->toString() ?: 'all',
            'initialStatus' => $request->string('status')->toString() ?: 'all',
        ]);
    }

    public function preferences(NotificationPreferenceService $preferenceService): Response
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());

        return Inertia::render('Member/Notifications/Preferences', [
            'preferences' => $preferenceService->getPreferencesPayload($context['user']),
            'categories' => NotificationEventCatalog::CATEGORIES,
        ]);
    }

    public function updatePreferences(Request $request, NotificationPreferenceService $preferenceService)
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $actor = $context['user'];

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.category' => ['nullable', 'string', 'max:64'],
            'items.*.event_key' => ['nullable', 'string', 'max:100'],
            'items.*.push_enabled' => ['nullable', 'boolean'],
            'items.*.email_enabled' => ['nullable', 'boolean'],
            'items.*.in_app_enabled' => ['nullable', 'boolean'],
        ]);

        $result = $preferenceService->updatePreferences($actor, $validated['items']);

        return response()->json([
            'success' => true,
            'message' => 'Notification preferences saved.',
            'data' => $result['preferences'],
            'skipped_policy_locked' => $result['skipped_policy_locked'],
        ]);
    }

    /**
     * Resolve authenticated member first, falling back to admin/superadmin guards
     * for members authenticated via /login (admin guard) or permitted portal sessions.
     *
     * @param  array<int, string>  $guardPriority
     * @return array{model: string, user: object}
     */
    protected function resolveNotificationContext(array $guardPriority = ['member', 'admin', 'superadmin']): array
    {
        foreach ($guardPriority as $guard) {
            if (Auth::guard($guard)->check()) {
                $user = Auth::guard($guard)->user();
                if ($user) {
                    $model = $user instanceof SuperAdmin
                        ? 'superadmin'
                        : ($user instanceof Member ? 'member' : $guard);

                    return ['model' => $model, 'user' => $user];
                }
            }
        }

        abort(401, 'Unauthenticated.');
    }

    /**
     * Prioritize the member guard when present, then fall back to admin and superadmin.
     *
     * @return array<int, string>
     */
    protected function notificationGuardPriority(): array
    {
        return ['member', 'admin', 'superadmin'];
    }
}
