<?php

namespace App\Services\Notifications;

use App\Models\Member;
use App\Models\NotificationAppVersion;
use App\Models\Project;
use App\Services\Construction\ConstructionAuthorizationService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Coordinates Category I (Project & Deadline Alerts) and Category J (Account & System) notifications.
 */
class LifecycleAndSystemNotificationCoordinator
{
    public function __construct(
        private readonly NotificationDispatcherService $dispatcher,
        private readonly RecipientResolverService $recipients,
        private readonly ConstructionAuthorizationService $authService,
    ) {
    }

    public function notifyProjectStatusLifecycle(
        Project $project,
        string $fromStatus,
        string $toStatus,
        ?Model $actor = null
    ): void {
        if (! $this->isReady()) {
            return;
        }

        $from = strtolower(trim($fromStatus));
        $to = strtolower(trim($toStatus));
        if ($from === $to || $to === '') {
            return;
        }

        $team = $this->recipients->resolveProjectTeam($project, $actor);
        $admins = $this->recipients->resolveAdmins($project, null, true, $actor);

        if (in_array($to, ['on_hold', 'paused'], true)) {
            if ($team->isNotEmpty()) {
                $this->dispatcher->dispatch('project_put_on_hold', $team, [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'status' => $to,
                ], $actor, [
                    'dedupe_key' => "project_put_on_hold:project:{$project->id}:" . now()->format('Y-m-d-H'),
                    'cooldown_minutes' => 5,
                ]);
            }
            return;
        }

        if (in_array($from, ['on_hold', 'paused'], true) && in_array($to, ['active', 'in_progress'], true)) {
            if ($team->isNotEmpty()) {
                $this->dispatcher->dispatch('project_resumed', $team, [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'status' => $to,
                ], $actor, [
                    'dedupe_key' => "project_resumed:project:{$project->id}:" . now()->format('Y-m-d-H'),
                    'cooldown_minutes' => 5,
                ]);
            }
            return;
        }

        if (in_array($to, ['completed', 'closed'], true)) {
            $targets = $admins->merge($team);
            if ($targets->isNotEmpty()) {
                $this->dispatcher->dispatch('project_completed', $targets, [
                    'project_id' => $project->id,
                    'project_name' => $project->name,
                    'company_id' => $project->company_id,
                    'status' => $to,
                ], $actor, [
                    'dedupe_key' => "project_completed:project:{$project->id}",
                    'cooldown_minutes' => 60,
                ]);
            }
            return;
        }

        $targets = $team->merge($this->recipients->resolveTaskOversightRecipients($project, null, $actor));
        if ($targets->isNotEmpty()) {
            $this->dispatcher->dispatch('project_status_changed', $targets, [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'company_id' => $project->company_id,
                'status' => $to,
            ], $actor, [
                'dedupe_key' => "project_status_changed:project:{$project->id}:{$to}:" . now()->format('Y-m-d-H'),
                'cooldown_minutes' => 5,
            ]);
        }
    }

    public function notifyAccountCreated(Member $member, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $companyId = $this->authService->resolveCompanyId($member);
        $admins = $this->recipients->resolveAdmins(null, $companyId, true, $actor);
        $targets = collect([$member])->merge($admins);

        $this->dispatcher->dispatch('account_created', $targets, [
            'company_id' => $companyId,
            'member_id' => $member->id,
            'member_name' => $member->name,
        ], $actor, [
            'allow_self' => true,
            'dedupe_key' => "account_created:member:{$member->id}",
            'cooldown_minutes' => 60,
        ]);
    }

    public function notifyAccountDeactivated(Member $member, ?Model $actor = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $companyId = $this->authService->resolveCompanyId($member);
        $admins = $this->recipients->resolveAdmins(null, $companyId, true, $actor);
        $targets = collect([$member])->merge($admins);

        $this->dispatcher->dispatch('account_deactivated', $targets, [
            'company_id' => $companyId,
            'member_id' => $member->id,
            'member_name' => $member->name,
        ], $actor, [
            'allow_self' => true,
            'dedupe_key' => "account_deactivated:member:{$member->id}:" . now()->format('Y-m-d-H'),
            'cooldown_minutes' => 10,
        ]);
    }

    public function notifyNewLogin(Member $member, string $device = 'Mobile / Web'): void
    {
        if (! $this->isReady()) {
            return;
        }

        $companyId = $this->authService->resolveCompanyId($member);

        $this->dispatcher->dispatch('new_login', [$member], [
            'company_id' => $companyId,
            'member_id' => $member->id,
            'device' => $device,
        ], $member, [
            'allow_self' => true,
            'dedupe_key' => "new_login:member:{$member->id}:" . now()->format('Y-m-d-H-i'),
            'cooldown_minutes' => 2,
        ]);
    }

    public function notifyPasswordChanged(Member $member): void
    {
        if (! $this->isReady()) {
            return;
        }

        $companyId = $this->authService->resolveCompanyId($member);

        $this->dispatcher->dispatch('password_changed', [$member], [
            'company_id' => $companyId,
            'member_id' => $member->id,
        ], $member, [
            'allow_self' => true,
            'dedupe_key' => "password_changed:member:{$member->id}:" . now()->format('Y-m-d-H-i'),
            'cooldown_minutes' => 2,
        ]);
    }

    public function broadcastAppUpdate(NotificationAppVersion $version, ?Model $actor = null): int
    {
        if (! $this->isReady()) {
            return 0;
        }

        $activeMembers = Member::query()->where('status', Member::STATUS_ACTIVE)->get();
        if ($activeMembers->isEmpty()) {
            return 0;
        }

        $created = $this->dispatcher->dispatch('app_update_available', $activeMembers, [
            'version_name' => $version->version_name,
            'version_code' => $version->version_code,
            'platform' => $version->platform,
            'is_mandatory' => $version->is_mandatory,
            'release_notes' => $version->release_notes,
        ], $actor, [
            'allow_self' => true,
            'dedupe_key' => "app_update_available:{$version->id}",
            'cooldown_minutes' => 60,
        ]);

        return $created->count();
    }

    public function notifyDataSyncStatus(Member $member, string $status, int $count = 0, ?string $reason = null): void
    {
        if (! $this->isReady()) {
            return;
        }

        $eventKey = $status === 'failed' ? 'data_sync_failed' : 'data_sync_completed';

        $this->dispatcher->dispatch($eventKey, [$member], [
            'member_id' => $member->id,
            'count' => max(1, $count),
            'reason' => $reason ?? 'Sync error',
        ], $member, [
            'allow_self' => true,
            'dedupe_key' => "{$eventKey}:member:{$member->id}:" . now()->format('Y-m-d-H'),
            'cooldown_minutes' => $status === 'failed' ? 10 : 30,
        ]);
    }

    public function notifyConnectivityStatus(Member $member, string $status): void
    {
        if (! $this->isReady()) {
            return;
        }

        $eventKey = $status === 'lost' ? 'internet_connection_lost' : 'internet_connection_restored';

        $this->dispatcher->dispatch($eventKey, [$member], [
            'member_id' => $member->id,
        ], $member, [
            'allow_self' => true,
            'dedupe_key' => "{$eventKey}:member:{$member->id}:" . now()->format('Y-m-d-H'),
            'cooldown_minutes' => 15,
        ]);
    }

    private function isReady(): bool
    {
        return Schema::hasTable('notifications');
    }
}
