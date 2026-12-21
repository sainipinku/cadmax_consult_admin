<?php

namespace Tests\Unit\Notifications;

use App\Jobs\SendPushNotificationJob;
use App\Mail\SurveyAlertMail;
use App\Models\Company;
use App\Models\CompanyNotificationSetting;
use App\Models\ConstructionRole;
use App\Models\ExecutionTask;
use App\Models\ExecutionTaskAssignee;
use App\Models\FcmToken;
use App\Models\Member;
use App\Models\Notification;
use App\Models\NotificationDispatchLog;
use App\Models\NotificationEvent;
use App\Models\Project;
use App\Models\ProjectNotificationSetting;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\Construction\ConstructionTeamAssignmentService;
use App\Services\FirebaseNotificationService;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\ProjectNotificationSettingService;
use App\Services\Notifications\SurveyNotificationCoordinator;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ImmediateDeliveryAndResilienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('cache.default', 'array');
        Config::set('notifications.dispatch_mode', 'after_response');
        NotificationEventCatalog::flushStaticCache();
        Cache::flush();

        $this->buildBaseSchema();
    }

    private function buildBaseSchema(): void
    {
        Schema::create('construction_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->json('roles')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('fcm_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('guard')->default('member');
            $table->string('device_id')->nullable();
            $table->text('token');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_system_role')->default(true);
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_member_role_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('survey');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->date('assigned_from')->nullable();
            $table->date('assigned_to')->nullable();
            $table->string('assignment_scope', 500)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_execution_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('title');
            $table->string('plan_code')->nullable();
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('execution_plan_id')->nullable();
            $table->unsignedBigInteger('parent_task_id')->nullable();
            $table->string('task_code')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->string('priority')->default('medium');
            $table->decimal('planned_quantity', 12, 2)->nullable();
            $table->decimal('completed_quantity', 12, 2)->nullable();
            $table->string('unit')->nullable();
            $table->decimal('progress_percent', 5, 2)->default(0);
            $table->boolean('requires_daily_update')->default(false);
            $table->boolean('requires_gps_verification')->default(false);
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('execution_task_id');
            $table->unsignedBigInteger('member_id');
            $table->string('assignment_role')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('task_code')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('pending');
            $table->decimal('planned_qty', 12, 2)->nullable();
            $table->string('qty_unit')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('category')->nullable();
            $table->timestamp('supervisor_approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to');
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('channel')->nullable();
            $table->string('module')->nullable();
            $table->string('action')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->text('description')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('model');
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->string('sender_type')->nullable();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('type');
            $table->string('category', 64)->nullable();
            $table->string('priority', 24)->default('normal');
            $table->string('event_key', 100)->nullable();
            $table->string('status')->default('unread');
            $table->timestamp('viewed_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function runOptionalNotificationMigrations(): void
    {
        foreach ([
            '2026_12_15_000002_create_notification_rules_table.php',
            '2026_12_15_000003_create_member_notification_preferences_table.php',
            '2026_12_15_000004_create_notification_dispatch_logs_and_cooldowns_tables.php',
            '2026_12_17_000001_create_notification_events_and_project_settings_tables.php',
            '2026_12_17_000002_create_company_notification_settings_table.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_project_assigned_delivers_in_app_and_fcm_immediately_in_after_response_mode_without_queue_worker(): void
    {
        $this->runOptionalNotificationMigrations();

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Showroom']);
        $member = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Ram ji', 'email' => 'ram@example.com', 'status' => 1]);
        $actor = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'GoRun Admin', 'status' => 1]);

        FcmToken::create([
            'user_id' => $member->id,
            'guard' => 'member',
            'device_id' => 'dev-1',
            'token' => 'fcm-token-ram',
        ]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')
            ->once()
            ->withArgs(static fn ($recipient, $title, $body, $data) => $recipient instanceof Member
                && (int) $recipient->id === (int) $member->id
                && $title === 'New Project Assigned'
                && ($data['event_key'] ?? null) === 'project_assigned')
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        app(SurveyNotificationCoordinator::class)->notifyProjectAssigned($project, $member, $actor);

        // Execute afterResponse terminating callbacks as Laravel does after sending the HTTP response
        $this->app->terminate();

        $notification = Notification::query()
            ->where('model', 'member')
            ->where('listing_id', $member->id)
            ->where('event_key', 'project_assigned')
            ->first();
        $this->assertNotNull($notification);
        $this->assertSame($project->id, $notification->project_id);

        $fcmLog = NotificationDispatchLog::query()
            ->where('event_key', 'project_assigned')
            ->where('channel', NotificationDispatchLog::CHANNEL_FCM)
            ->first();
        $this->assertNotNull($fcmLog);
        $this->assertSame(NotificationDispatchLog::STATUS_SENT, $fcmLog->status);
    }

    public function test_email_delivery_works_in_after_response_mode_without_queue_worker(): void
    {
        $this->runOptionalNotificationMigrations();
        Mail::fake();

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Highway Site']);
        $supervisor = Member::withoutEvents(static fn () => Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Supervisor', 'email' => 'sup@example.com', 'status' => 1]));

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->once()->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        app(NotificationDispatcherService::class)->dispatch(
            'gps_signal_lost',
            [$supervisor],
            ['project_id' => $project->id, 'project_name' => $project->name, 'company_id' => $company->id, 'actor_name' => 'Ram ji', 'minutes' => 15],
            null,
            ['dedupe_key' => 'gps_test:1', 'until_resolved' => true]
        );

        $this->app->terminate();

        Mail::assertSent(SurveyAlertMail::class, static fn (SurveyAlertMail $mail) => $mail->hasTo('sup@example.com'));

        $emailLog = NotificationDispatchLog::query()
            ->where('event_key', 'gps_signal_lost')
            ->where('channel', NotificationDispatchLog::CHANNEL_EMAIL)
            ->first();
        $this->assertNotNull($emailLog);
        $this->assertSame(NotificationDispatchLog::STATUS_SENT, $emailLog->status);
    }

    public function test_gracefully_delivers_when_auxiliary_notification_tables_are_missing(): void
    {
        // Only core `notifications` table exists; cooldowns, logs, rules, preferences do NOT exist!
        $this->assertFalse(Schema::hasTable('notification_cooldowns'));
        $this->assertFalse(Schema::hasTable('notification_dispatch_logs'));
        $this->assertFalse(Schema::hasTable('notification_rules'));
        $this->assertFalse(Schema::hasTable('member_notification_preferences'));

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Minimal DB Site']);
        $member = Member::withoutEvents(static fn () => Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Surveyor', 'email' => 'surv@example.com', 'status' => 1]));
        $actor = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Admin', 'status' => 1]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->once()->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        app(SurveyNotificationCoordinator::class)->notifyProjectAssigned($project, $member, $actor);
        $this->app->terminate();

        $this->assertSame(
            1,
            Notification::query()->where('event_key', 'project_assigned')->where('listing_id', $member->id)->count()
        );
    }

    public function test_superadmin_toggle_blocks_and_reenables_in_app_and_fcm_in_after_response_mode(): void
    {
        $this->runOptionalNotificationMigrations();

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Toggle Project']);
        $member = Member::withoutEvents(static fn () => Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Ram', 'email' => 'ram@example.com', 'status' => 1]));
        $actor = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'GoRun', 'status' => 1]);

        $settingService = app(ProjectNotificationSettingService::class);
        $settingService->syncCompanySettings($company->id, ['project_assigned' => false], $actor);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->once()->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        // Disabled -> blocked completely (0 notifications, 0 FCM calls)
        app(SurveyNotificationCoordinator::class)->notifyProjectAssigned($project, $member, $actor);
        $this->app->terminate();
        $this->assertSame(0, Notification::query()->where('event_key', 'project_assigned')->count());

        // Re-enable -> works immediately (1 notification, 1 FCM call)
        $settingService->syncCompanySettings($company->id, ['project_assigned' => true], $actor);
        app(SurveyNotificationCoordinator::class)->notifyProjectAssigned($project, $member, $actor);
        $this->app->terminate();
        $this->assertSame(1, Notification::query()->where('event_key', 'project_assigned')->count());
    }

    public function test_fcm_failure_in_after_response_mode_logs_failed_without_throwing_while_queue_mode_rethrows(): void
    {
        $this->runOptionalNotificationMigrations();

        $member = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'User', 'email' => 'u@example.com', 'status' => 1]);
        $log = NotificationDispatchLog::create([
            'uuid' => (string) Str::uuid(),
            'event_key' => 'project_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'recipient_model' => 'member',
            'recipient_id' => $member->id,
            'channel' => NotificationDispatchLog::CHANNEL_FCM,
            'status' => NotificationDispatchLog::STATUS_QUEUED,
        ]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->twice()->andReturn(['sent' => 0, 'failed' => 1, 'pruned' => 0]);

        // Inline / after_response mode: rethrowOnRetry = false -> marks FAILED without exception
        $inlineJob = new SendPushNotificationJob('member', $member->id, 'Title', 'Body', [], $log->id, rethrowOnRetry: false);
        $inlineJob->handle($firebaseMock);
        $this->assertSame(NotificationDispatchLog::STATUS_FAILED, $log->fresh()->status);

        // Queue mode: rethrowOnRetry = true -> marks RETRYING and throws for queue worker
        $log->update(['status' => NotificationDispatchLog::STATUS_QUEUED, 'attempts' => 0]);
        $queueJob = new SendPushNotificationJob('member', $member->id, 'Title', 'Body', [], $log->id, rethrowOnRetry: true);

        $threw = false;
        try {
            $queueJob->handle($firebaseMock);
        } catch (\RuntimeException) {
            $threw = true;
        }
        $this->assertTrue($threw);
        $this->assertSame(NotificationDispatchLog::STATUS_RETRYING, $log->fresh()->status);
    }

    public function test_team_assignment_update_fires_project_assigned_on_reactivation_or_member_swap(): void
    {
        $this->runOptionalNotificationMigrations();

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Showroom']);
        $role = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);
        $oldMember = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Old Member', 'email' => 'old@example.com', 'status' => 1]);
        $newMember = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'New Member', 'email' => 'new@example.com', 'status' => 1]);
        $actor = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Admin', 'status' => 1]);

        $teamMember = ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $oldMember->id,
            'role_id' => $role->id,
            'status' => 'inactive',
        ]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        $service = app(ConstructionTeamAssignmentService::class);

        // 1. Reactivate old member (inactive -> active)
        $service->update($project, $teamMember, [
            'member_id' => $oldMember->id,
            'role_id' => $role->id,
            'status' => 'active',
        ], $actor);

        $this->assertSame(
            1,
            Notification::query()->where('event_key', 'project_assigned')->where('listing_id', $oldMember->id)->count()
        );

        // 2. Swap to new member while active
        $service->update($project, $teamMember->fresh(), [
            'member_id' => $newMember->id,
            'role_id' => $role->id,
            'status' => 'active',
        ], $actor);

        $this->assertSame(
            1,
            Notification::query()->where('event_key', 'project_assigned')->where('listing_id', $newMember->id)->count()
        );
    }

    public function test_execution_task_observer_fires_events_and_deduplicates_with_mirrored_task(): void
    {
        $this->runOptionalNotificationMigrations();

        $company = Company::create(['name' => 'GoRun']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Mirror Project']);
        $assignee = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Surveyor A', 'email' => 'sa@example.com', 'status' => 1]);

        $firebaseMock = Mockery::mock(FirebaseNotificationService::class);
        $firebaseMock->shouldReceive('sendToRecipient')->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebaseMock);

        $execTask = ExecutionTask::create([
            'project_id' => $project->id,
            'task_code' => 'TSK-100',
            'title' => 'Initial Survey',
            'priority' => 'medium',
            'status' => 'pending',
        ]);
        ExecutionTaskAssignee::create([
            'project_id' => $project->id,
            'execution_task_id' => $execTask->id,
            'member_id' => $assignee->id,
            'status' => 'active',
        ]);

        // 1. Details updated on ExecutionTask
        $execTask->update(['title' => 'Updated Survey Scope']);
        $this->assertSame(1, Notification::query()->where('event_key', 'task_details_updated')->where('listing_id', $assignee->id)->count());

        // Mirrored update on unified Task with same task_code -> deduplicated!
        $unifiedTask = Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $project->id,
            'task_code' => 'TSK-100',
            'title' => 'Initial Survey',
            'priority' => 'medium',
            'status' => 'pending',
        ]);
        TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $unifiedTask->id,
            'project_id' => $project->id,
            'assigned_to' => $assignee->id,
            'status' => 'active',
        ]);
        $unifiedTask->update(['title' => 'Updated Survey Scope']);
        $this->assertSame(1, Notification::query()->where('event_key', 'task_details_updated')->where('listing_id', $assignee->id)->count());

        // 2. Deadline / priority changed on ExecutionTask
        $execTask->update(['planned_end_date' => '2026-12-30', 'priority' => 'high']);
        $this->assertSame(1, Notification::query()->where('event_key', 'deadline_or_priority_changed')->where('listing_id', $assignee->id)->count());

        // 3. Cancelled on ExecutionTask
        $execTask->update(['status' => 'cancelled']);
        $this->assertSame(1, Notification::query()->where('event_key', 'task_cancelled')->where('listing_id', $assignee->id)->count());
    }

    public function test_notifications_doctor_command_runs_cleanly(): void
    {
        $this->runOptionalNotificationMigrations();
        Config::set('firebase.default', 'app');
        Config::set('firebase.projects.app.credentials', json_encode(['project_id' => 'test-project']));

        $exitCode = Artisan::call('notifications:doctor');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('table:notifications', $output);
        $this->assertStringContainsString('config:dispatch_mode', $output);
        $this->assertStringContainsString('after_response', $output);
        $this->assertStringContainsString('firebase:credentials', $output);
    }
}
