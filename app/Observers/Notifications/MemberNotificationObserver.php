<?php

namespace App\Observers\Notifications;

use App\Models\Member;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class MemberNotificationObserver
{
    public function created(Member $member): void
    {
        if (! $this->isReady()) {
            return;
        }

        app(LifecycleAndSystemNotificationCoordinator::class)->notifyAccountCreated($member);
    }

    public function updated(Member $member): void
    {
        if (! $this->isReady() || ! $member->wasChanged('status')) {
            return;
        }

        $oldStatus = (int) ($member->getOriginal('status') ?? Member::STATUS_ACTIVE);
        $newStatus = (int) ($member->status ?? 0);

        if ($oldStatus === Member::STATUS_ACTIVE && $newStatus !== Member::STATUS_ACTIVE) {
            app(LifecycleAndSystemNotificationCoordinator::class)->notifyAccountDeactivated($member);
        }
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
