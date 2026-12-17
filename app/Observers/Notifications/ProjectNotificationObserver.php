<?php

namespace App\Observers\Notifications;

use App\Models\Project;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use App\Services\Notifications\ProjectNotificationSettingService;
use Illuminate\Support\Facades\Schema;

class ProjectNotificationObserver
{
    public function created(Project $project): void
    {
        if (! Schema::hasTable('notification_events') || ! Schema::hasTable('project_notification_settings')) {
            return;
        }

        app(ProjectNotificationSettingService::class)->initializeDefaultsForProject($project);
    }

    public function updated(Project $project): void
    {
        if (! Schema::hasTable('notifications') || ! Schema::hasTable('notification_cooldowns')) {
            return;
        }

        if (! $project->wasChanged('status')) {
            return;
        }

        $fromStatus = (string) ($project->getOriginal('status') ?? '');
        $toStatus = (string) ($project->status ?? '');

        app(LifecycleAndSystemNotificationCoordinator::class)
            ->notifyProjectStatusLifecycle($project, $fromStatus, $toStatus);
    }
}
