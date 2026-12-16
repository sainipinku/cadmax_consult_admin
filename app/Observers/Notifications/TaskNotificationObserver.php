<?php

namespace App\Observers\Notifications;

use App\Models\Task;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class TaskNotificationObserver
{
    public function updated(Task $task): void
    {
        if (! $this->isReady()) {
            return;
        }

        $coordinator = app(SurveyNotificationCoordinator::class);

        if ($task->wasChanged('status') && strtolower((string) $task->status) === 'cancelled') {
            $coordinator->notifyTaskCancelled($task);
            return;
        }

        if ($task->wasChanged('supervisor_approved_at') && $task->supervisor_approved_at !== null) {
            $coordinator->notifyCompletionConfirmed($task);
        }

        if ($task->wasChanged(['end_date', 'start_date', 'priority'])) {
            $coordinator->notifyDeadlineOrPriorityChanged($task);
        }

        if ($task->wasChanged(['title', 'description', 'planned_qty', 'qty_unit', 'latitude', 'longitude', 'category'])) {
            $coordinator->notifyTaskDetailsUpdated($task);
        }
    }

    public function deleted(Task $task): void
    {
        if (! $this->isReady()) {
            return;
        }

        if (strtolower((string) $task->status) !== 'completed') {
            app(SurveyNotificationCoordinator::class)->notifyTaskCancelled($task);
        }
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications') && Schema::hasTable('notification_cooldowns');
    }
}
