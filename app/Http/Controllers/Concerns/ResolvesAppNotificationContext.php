<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Member;
use App\Models\Notification;
use App\Models\SuperAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

trait ResolvesAppNotificationContext
{
    /**
     * Resolve the active authenticated notification model key and actor instance.
     *
     * @param  array<int, string>  $guardPriority
     * @return array{model: string, user: object}
     */
    protected function resolveNotificationContext(array $guardPriority = ['admin', 'member', 'callingteam', 'superadmin']): array
    {
        foreach ($guardPriority as $guard) {
            if (Auth::guard($guard)->check()) {
                $user = Auth::guard($guard)->user();
                if ($user) {
                    return ['model' => $guard, 'user' => $user];
                }
            }
        }

        abort(401, 'Unauthenticated.');
    }

    /**
     * Guard order preference used by this controller's notification endpoints.
     *
     * @return array<int, string>
     */
    protected function notificationGuardPriority(): array
    {
        return ['admin', 'member', 'callingteam', 'superadmin'];
    }

    /**
     * Notification `model` discriminator values visible to the authenticated actor.
     *
     * @return array<int, string>
     */
    protected function allowedNotificationModelsForActor(object $user, string $model): array
    {
        if ($user instanceof SuperAdmin) {
            return ['superadmin'];
        }

        // Members signed in through the `admin` guard receive domain alerts saved under `'member'`
        // as well as legacy admin alerts saved under `'admin'`.
        if ($user instanceof Member && $model === 'admin') {
            return ['member', 'admin'];
        }

        return [$model];
    }

    protected function notificationQueryForActor(object $user, string $model): Builder|HasMany
    {
        if ($user instanceof SuperAdmin) {
            return $user->notifications();
        }

        $models = $this->allowedNotificationModelsForActor($user, $model);
        if (count($models) === 1) {
            return $user->appNotifications($models[0]);
        }

        return Notification::query()
            ->where('listing_id', $user->id)
            ->whereIn('model', $models);
    }

    protected function unreadNotificationsCountForActor(object $user, string $model): int
    {
        if ($user instanceof SuperAdmin) {
            return $user->unreadNotificationsCount();
        }

        return $this->notificationQueryForActor($user, $model)
            ->where('status', 'unread')
            ->whereNull('viewed_at')
            ->count();
    }

    protected function markAllNotificationsReadForActor(object $user, string $model): int
    {
        if ($user instanceof SuperAdmin) {
            return $user->markAllNotificationsAsRead();
        }

        return $this->notificationQueryForActor($user, $model)
            ->where('status', 'unread')
            ->whereNull('viewed_at')
            ->update([
                'status' => 'read',
                'viewed_at' => now(),
            ]);
    }

    protected function markNotificationUnreadForActor(object $user, string $model, string $uuid): bool
    {
        if ($user instanceof SuperAdmin) {
            return $user->markNotificationAsUnread($uuid);
        }

        $notification = $this->notificationQueryForActor($user, $model)
            ->where('uuid', $uuid)
            ->first();

        if (! $notification) {
            return false;
        }

        $notification->update([
            'status' => 'unread',
            'viewed_at' => null,
        ]);

        return true;
    }

    protected function deleteAllNotificationsForActor(object $user, string $model): int
    {
        if ($user instanceof SuperAdmin) {
            return $user->deleteAllNotifications();
        }

        return $this->notificationQueryForActor($user, $model)->delete();
    }

    public function notificationsUnreadCount(Request $request): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());

        return response()->json([
            'success' => true,
            'unread' => $this->unreadNotificationsCountForActor($context['user'], $context['model']),
            'unread_by_category' => $this->unreadNotificationsByCategoryForActor($context['user'], $context['model']),
        ]);
    }

    /**
     * @return array<string, int>
     */
    protected function unreadNotificationsByCategoryForActor(object $user, string $model): array
    {
        $counts = array_fill_keys(array_keys(\App\Support\NotificationEventCatalog::CATEGORIES), 0);
        $rows = $this->notificationQueryForActor($user, $model)
            ->where('status', 'unread')
            ->whereNull('viewed_at')
            ->selectRaw('category, COUNT(*) as aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category');

        foreach ($rows as $cat => $count) {
            if (is_string($cat) && array_key_exists($cat, $counts)) {
                $counts[$cat] = (int) $count;
            }
        }

        return $counts;
    }

    public function notificationsList(Request $request): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];
        $perPage = max(1, min((int) $request->input('per_page', 15), 50));

        $query = $this->notificationQueryForActor($user, $model)
            ->with(['job:id,uuid,title,company,status,created_by'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        if ($request->filled('event_key')) {
            $query->where('event_key', $request->string('event_key')->toString());
        }

        if ($request->filled('category')) {
            $category = strtolower(trim($request->string('category')->toString()));
            if (array_key_exists($category, \App\Support\NotificationEventCatalog::CATEGORIES)) {
                $query->where('category', $category);
            }
        }

        if ($request->filled('priority')) {
            $priority = strtolower(trim($request->string('priority')->toString()));
            if (in_array($priority, ['critical', 'important', 'normal'], true)) {
                $query->where('priority', $priority);
            }
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', (int) $request->input('project_id'));
        }

        $statusFilter = strtolower(trim($request->string('status')->toString()));
        if ($statusFilter === 'unread') {
            $query->where('status', 'unread')->whereNull('viewed_at');
        } elseif ($statusFilter === 'read') {
            $query->where(function ($sub) {
                $sub->where('status', 'read')->orWhereNotNull('viewed_at');
            });
        }

        $notifications = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $notifications,
            'unread' => $this->unreadNotificationsCountForActor($user, $model),
            'unread_by_category' => $this->unreadNotificationsByCategoryForActor($user, $model),
            'categories' => \App\Support\NotificationEventCatalog::CATEGORIES,
        ]);
    }

    public function notificationsMarkRead(Request $request, Notification $notification): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];

        if (! in_array($notification->model, $this->allowedNotificationModelsForActor($user, $model), true) || (int) $notification->listing_id !== (int) $user->id) {
            abort(404);
        }

        $notification->update([
            'status' => 'read',
            'viewed_at' => $notification->viewed_at ?? now(),
        ]);

        return response()->json([
            'success' => true,
            'unread' => $this->unreadNotificationsCountForActor($user, $model),
        ]);
    }

    public function notificationsMarkUnread(Request $request, Notification $notification): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];

        if (! in_array($notification->model, $this->allowedNotificationModelsForActor($user, $model), true) || (int) $notification->listing_id !== (int) $user->id) {
            abort(404);
        }

        $this->markNotificationUnreadForActor($user, $model, (string) $notification->uuid);

        return response()->json([
            'success' => true,
            'unread' => $this->unreadNotificationsCountForActor($user, $model),
        ]);
    }

    public function notificationsMarkAllRead(Request $request): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];

        $updated = $this->markAllNotificationsReadForActor($user, $model);

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'unread' => $this->unreadNotificationsCountForActor($user, $model),
        ]);
    }

    public function notificationsDelete(Request $request, Notification $notification): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];

        if (! in_array($notification->model, $this->allowedNotificationModelsForActor($user, $model), true) || (int) $notification->listing_id !== (int) $user->id) {
            abort(404);
        }

        $notification->delete();

        return response()->json([
            'success' => true,
            'unread' => $this->unreadNotificationsCountForActor($user, $model),
        ]);
    }

    public function notificationsDeleteAll(Request $request): JsonResponse
    {
        $context = $this->resolveNotificationContext($this->notificationGuardPriority());
        $model = $context['model'];
        $user = $context['user'];

        $deleted = $this->deleteAllNotificationsForActor($user, $model);

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
            'unread' => 0,
        ]);
    }
}
