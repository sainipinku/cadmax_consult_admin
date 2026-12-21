<?php

namespace App\Observers\Notifications;

use App\Models\ExecutionTask;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Support\Facades\Schema;

class ExecutionTaskNotificationObserver
{
    public function updated(ExecutionTask $task): void
    {
        if (! $this->isReady()) {
            return;
        }

        $coordinator = app(SurveyNotificationCoordinator::class);

        if ($task->wasChanged('status') && strtolower((string) $task->status) === 'cancelled') {
            $coordinator->notifyTaskCancelled($task);
            return;
        }

        if ($task->wasChanged(['planned_end_date', 'planned_start_date', 'priority'])) {
            $coordinator->notifyDeadlineOrPriorityChanged($task);
        }

        if ($task->wasChanged(['title', 'description', 'planned_quantity', 'unit'])) {
            $coordinator->notifyTaskDetailsUpdated($task);
        }
    }

    public function deleted(ExecutionTask $task): void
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
        return Schema::hasTable('notifications');
    }
}
