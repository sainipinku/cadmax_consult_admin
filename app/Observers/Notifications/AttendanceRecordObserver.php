<?php

namespace App\Observers\Notifications;

use App\Models\AttendanceRecord;
use App\Services\Notifications\FleetAndTeamNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class AttendanceRecordObserver
{
    public function created(AttendanceRecord $record): void
    {
        if (! $this->isReady() || ! $record->check_in_at || ! $record->member) {
            return;
        }

        app(FleetAndTeamNotificationCoordinator::class)
            ->notifyFieldDutyStartedOrCompleted($record, 'started', $record->member);
    }

    public function updated(AttendanceRecord $record): void
    {
        if (! $this->isReady() || ! $record->wasChanged('check_out_at') || ! $record->check_out_at || ! $record->member) {
            return;
        }

        app(FleetAndTeamNotificationCoordinator::class)
            ->notifyFieldDutyStartedOrCompleted($record, 'completed', $record->member);
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
