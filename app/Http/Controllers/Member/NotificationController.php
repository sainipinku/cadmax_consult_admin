<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Concerns\ResolvesAppNotificationContext;
use App\Http\Controllers\Controller;

class NotificationController extends Controller
{
    use ResolvesAppNotificationContext;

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
