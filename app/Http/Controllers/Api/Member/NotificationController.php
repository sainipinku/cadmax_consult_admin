<?php

namespace App\Http\Controllers\Api\Member;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Notification;
use App\Support\NotificationEventCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Member Notifications
 */
class NotificationController extends Controller
{
    /**
     * List Member Notifications (Paginated)
     *
     * Retrieves paginated web/mobile notifications with unread count and optional status filter (`all`, `unread`, `read`).
     *
     * @tags Member Notifications
     */
    public function index(Request $request): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $perPage = max(1, min((int) $request->input('per_page', 15), 50));
        $statusFilter = strtolower(trim($request->string('status')->toString()));

        $query = $member->appNotifications('member')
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
            if (array_key_exists($category, NotificationEventCatalog::CATEGORIES)) {
                $query->where('category', $category);
            }
        }

        if ($request->filled('priority')) {
            $priority = strtolower(trim($request->string('priority')->toString()));
            if (in_array($priority, [
                NotificationEventCatalog::PRIORITY_CRITICAL,
                NotificationEventCatalog::PRIORITY_IMPORTANT,
                NotificationEventCatalog::PRIORITY_NORMAL,
            ], true)) {
                $query->where('priority', $priority);
            }
        }

        if ($request->filled('project_id')) {
            $query->where('project_id', (int) $request->input('project_id'));
        }

        if ($statusFilter === 'unread') {
            $query->where('status', 'unread')->whereNull('viewed_at');
        } elseif ($statusFilter === 'read') {
            $query->where(function ($sub) {
                $sub->where('status', 'read')->orWhereNotNull('viewed_at');
            });
        }

        $paginator = $query->paginate($perPage)->withQueryString();
        $paginator->setCollection(
            $paginator->getCollection()->map(static fn (Notification $n): array => $n->toMemberApiPayload())
        );

        return response()->json([
            'success' => true,
            'data' => $paginator,
            'unread' => $member->unreadAppNotificationsCount('member'),
            'unread_by_category' => $this->unreadCountsByCategory($member),
            'categories' => NotificationEventCatalog::CATEGORIES,
        ]);
    }

    /**
     * Get Notification Categories & Event Catalog Summary
     *
     * Returns the 5 in-app notification categories and unread counts.
     *
     * @tags Member Notifications
     */
    public function categories(Request $request): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        return response()->json([
            'success' => true,
            'categories' => NotificationEventCatalog::CATEGORIES,
            'unread_by_category' => $this->unreadCountsByCategory($member),
        ]);
    }

    /**
     * Get Unread Notification Count
     *
     * Returns the count of unread notifications for the authenticated member.
     *
     * @tags Member Notifications
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        return response()->json([
            'success' => true,
            'unread' => $member->unreadAppNotificationsCount('member'),
            'unread_by_category' => $this->unreadCountsByCategory($member),
        ]);
    }

    /**
     * Mark Notification as Read
     *
     * Marks a single member notification as read.
     *
     * @tags Member Notifications
     */
    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $member = $this->resolveOwnedNotification($request, $notification);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $member->markAppNotificationAsRead((string) $notification->uuid, 'member');

        return response()->json([
            'success' => true,
            'unread' => $member->unreadAppNotificationsCount('member'),
        ]);
    }

    /**
     * Mark Notification as Unread
     *
     * Marks a single member notification back to unread.
     *
     * @tags Member Notifications
     */
    public function markUnread(Request $request, Notification $notification): JsonResponse
    {
        $member = $this->resolveOwnedNotification($request, $notification);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $member->markAppNotificationAsUnread((string) $notification->uuid, 'member');

        return response()->json([
            'success' => true,
            'unread' => $member->unreadAppNotificationsCount('member'),
        ]);
    }

    /**
     * Mark All Notifications as Read
     *
     * Marks every unread notification for the authenticated member as read.
     *
     * @tags Member Notifications
     */
    public function markAllRead(Request $request): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $category = $request->filled('category')
            ? strtolower(trim($request->string('category')->toString()))
            : null;

        if ($category !== null && array_key_exists($category, NotificationEventCatalog::CATEGORIES)) {
            $updated = $member->appNotifications('member')
                ->where('category', $category)
                ->where('status', 'unread')
                ->whereNull('viewed_at')
                ->update([
                    'status' => 'read',
                    'viewed_at' => now(),
                ]);
        } else {
            $updated = $member->markAllAppNotificationsAsRead('member');
        }

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'unread' => $member->unreadAppNotificationsCount('member'),
            'unread_by_category' => $this->unreadCountsByCategory($member),
        ]);
    }

    /**
     * Clear Single Notification
     *
     * Soft-deletes a single notification belonging to the authenticated member.
     *
     * @tags Member Notifications
     */
    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        $member = $this->resolveOwnedNotification($request, $notification);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $member->deleteAppNotification((string) $notification->uuid, 'member');

        return response()->json([
            'success' => true,
            'unread' => $member->unreadAppNotificationsCount('member'),
        ]);
    }

    /**
     * Clear All Notifications
     *
     * Soft-deletes all notifications for the authenticated member.
     *
     * @tags Member Notifications
     */
    public function clearAll(Request $request): JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        $deleted = $member->deleteAllAppNotifications('member');

        return response()->json([
            'success' => true,
            'deleted' => $deleted,
            'unread' => 0,
        ]);
    }

    private function resolveMember(Request $request): Member|JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof Member) {
            return response()->json([
                'success' => false,
                'message' => 'Only member accounts can access member notifications.',
            ], 403);
        }

        return $user;
    }

    private function resolveOwnedNotification(Request $request, Notification $notification): Member|JsonResponse
    {
        $member = $this->resolveMember($request);
        if ($member instanceof JsonResponse) {
            return $member;
        }

        if ($notification->model !== 'member' || (int) $notification->listing_id !== (int) $member->getKey()) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found.',
            ], 404);
        }

        return $member;
    }

    /**
     * @return array<string, int>
     */
    private function unreadCountsByCategory(Member $member): array
    {
        $counts = array_fill_keys(array_keys(NotificationEventCatalog::CATEGORIES), 0);

        $rows = $member->appNotifications('member')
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
}
