<?php

namespace Tests\Unit\Notifications;

use App\Jobs\SendNotificationEmailJob;
use App\Jobs\SendPushNotificationJob;
use App\Models\Company;
use App\Models\Member;
use App\Models\Notification;
use App\Models\NotificationCooldown;
use App\Models\NotificationDispatchLog;
use App\Models\NotificationEvent;
use App\Models\Project;
use App\Models\ProjectNotificationSetting;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Services\Construction\TaskAssignmentNotificationService;
use App\Services\FirebaseNotificationService;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use App\Services\Notifications\NotificationDispatcherService;
use App\Services\Notifications\ProjectNotificationSettingService;
use App\Services\Notifications\SurveyNotificationCoordinator;
use App\Support\NotificationEventCatalog;
use Database\Seeders\NotificationEventSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class DynamicProjectNotificationSystemTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('cache.default', 'array');
        Cache::flush();
        NotificationEventCatalog::flushStaticCache();
        Queue::fake();

        $this->buildSchema();
        (new NotificationEventSeeder())->run();
    }

    private function buildSchema(): void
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->string('employee_id')->nullable();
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

        Schema::create('construction_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('survey');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('title');
            $table->string('status')->default('pending');
            $table->string('priority')->default('medium');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
            $table->softDeletes();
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

        Schema::create('construction_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('module');
            $table->string('action');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('employee_id')->nullable();
            $table->string('channel')->nullable();
            $table->string('reference_code')->nullable();
            $table->text('description')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        foreach ([
            '2026_12_15_000002_create_notification_rules_table.php',
            '2026_12_15_000003_create_member_notification_preferences_table.php',
            '2026_12_15_000004_create_notification_dispatch_logs_and_cooldowns_tables.php',
            '2026_12_17_000001_create_notification_events_and_project_settings_tables.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_seeder_populates_all_86_events_from_db_and_reseed_preserves_project_overrides(): void
    {
        $this->assertSame(86, NotificationEvent::count());

        $catalog = NotificationEventCatalog::all();
        $this->assertCount(86, $catalog);
        $this->assertSame('Assigned survey team', $catalog['project_assigned']['recipient_label']);
        $this->assertSame('High', $catalog['project_assigned']['phase1_priority']);
        $this->assertSame('Medium', $catalog['daily_route_available']['phase1_priority']);

        $company = Company::create(['name' => 'Seed Test Corp']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Survey Alpha']);

        // ProjectNotificationObserver::created initializes all 86 rows as checked (true)
        $this->assertSame(86, ProjectNotificationSetting::where('project_id', $project->id)->where('is_enabled', true)->count());

        $service = app(ProjectNotificationSettingService::class);
        $service->syncProjectSettings($project, ['task_started' => false]);

        // Re-run seeder: should NOT overwrite disabled override on project
        (new NotificationEventSeeder())->run();

        $this->assertFalse($service->isEnabledForProject($project->id, 'task_started'));
        $this->assertTrue($service->isEnabledForProject($project->id, 'task_assigned'));
    }

    public function test_unchecking_notification_blocks_dispatch_and_allows_other_projects_and_re_enabling(): void
    {
        $company = Company::create(['name' => 'Geo Corp']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Super Owner',
            'email' => 'owner@geocorp.test',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);
        $supervisor = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Site Supervisor',
            'email' => 'sup@geocorp.test',
            'status' => 1,
            'roles' => ['manager'],
        ]);
        $surveyor = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Field Surveyor',
            'email' => 'surv@geocorp.test',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);

        $roleSup = \App\Models\ConstructionRole::create([
            'company_id' => $company->id,
            'name' => 'Manager',
            'slug' => 'manager',
            'status' => 'active',
        ]);

        $projectA = Project::create(['company_id' => $company->id, 'name' => 'Project A']);
        $projectB = Project::create(['company_id' => $company->id, 'name' => 'Project B']);

        ProjectTeamMember::create([
            'project_id' => $projectA->id,
            'member_id' => $supervisor->id,
            'role_id' => $roleSup->id,
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $projectB->id,
            'member_id' => $supervisor->id,
            'role_id' => $roleSup->id,
            'status' => 'active',
        ]);

        $taskA = Task::create(['project_id' => $projectA->id, 'title' => 'Task A1', 'status' => 'pending']);
        $taskB = Task::create(['project_id' => $projectB->id, 'title' => 'Task B1', 'status' => 'pending']);

        // SuperAdmin unchecks 'task_started' and critical 'outside_assigned_location' ONLY on Project A
        $this->actingAs($sa, 'superadmin')
            ->putJson(route('super.construction.projects.notifications.update', $projectA), [
                'settings' => [
                    'task_started' => false,
                    'outside_assigned_location' => false,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('notificationSettingsData.enabled_count', 84)
            ->assertJsonPath('notificationSettingsData.disabled_count', 2);

        $coordinator = app(SurveyNotificationCoordinator::class);
        $dispatcher = app(NotificationDispatcherService::class);

        Queue::fake();

        // 1. Trigger task_started on Project A -> MUST BE BLOCKED (0 notifications, 0 task_started cooldowns, 0 jobs)
        $coordinator->notifyTaskStarted($taskA, $projectA, $surveyor);
        $this->assertSame(0, Notification::where('project_id', $projectA->id)->where('event_key', 'task_started')->count());
        $this->assertSame(0, NotificationCooldown::where('event_key', 'task_started')->count());
        Queue::assertNotPushed(SendPushNotificationJob::class);

        // 2. Trigger critical outside_assigned_location on Project A -> MUST ALSO BE BLOCKED
        $dispatcher->dispatch('outside_assigned_location', [$supervisor], [
            'project_id' => $projectA->id,
            'project_name' => $projectA->name,
            'company_id' => $company->id,
            'actor_name' => $surveyor->name,
        ], $surveyor);
        $this->assertSame(0, Notification::where('project_id', $projectA->id)->where('event_key', 'outside_assigned_location')->count());
        Queue::assertNotPushed(SendNotificationEmailJob::class);

        // 3. Trigger task_started on Project B -> MUST WORK (Project isolation)
        $coordinator->notifyTaskStarted($taskB, $projectB, $surveyor);
        $this->assertSame(1, Notification::where('project_id', $projectB->id)->where('event_key', 'task_started')->count());
        Queue::assertPushed(SendPushNotificationJob::class, 1);

        // 4. Re-check task_started on Project A -> immediately works again
        $this->actingAs($sa, 'superadmin')
            ->putJson(route('super.construction.projects.notifications.update', $projectA), [
                'settings' => [
                    'task_started' => true,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('notificationSettingsData.enabled_count', 85);

        $coordinator->notifyTaskStarted($taskA, $projectA, $surveyor);
        $this->assertSame(1, Notification::where('project_id', $projectA->id)->where('event_key', 'task_started')->count());
    }

    public function test_task_assignment_notification_service_respects_project_toggle(): void
    {
        $company = Company::create(['name' => 'Assign Corp']);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Assign Project']);
        $assignee = Member::create(['uuid' => (string) Str::uuid(), 'name' => 'Assignee Member', 'status' => 1]);
        $task = Task::create(['project_id' => $project->id, 'title' => 'Survey Boundary']);

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldNotReceive('sendToMember');

        $settingService = app(ProjectNotificationSettingService::class);
        $settingService->syncProjectSettings($project, ['task_assigned' => false]);

        $assignService = new TaskAssignmentNotificationService($firebase, $settingService);

        $result = $assignService->notifyTaskAssigned($assignee, [
            'task_id' => $task->id,
            'task_title' => $task->title,
            'project_id' => $project->id,
            'project_name' => $project->name,
        ]);

        $this->assertNull($result);
        $this->assertSame(0, Notification::where('event_key', 'task_assigned')->count());

        // Re-enable task_assigned -> now persists notification and sends push
        $settingService->syncProjectSettings($project, ['task_assigned' => true]);

        $firebaseActive = Mockery::mock(FirebaseNotificationService::class);
        $firebaseActive->shouldReceive('sendToMember')->once()->andReturn(['success' => true]);

        $assignService2 = new class($firebaseActive, $settingService) extends TaskAssignmentNotificationService {
            protected function dispatchPushCallback(callable $callback): void
            {
                $callback();
            }
        };
        $result2 = $assignService2->notifyTaskAssigned($assignee, [
            'task_id' => $task->id,
            'task_title' => $task->title,
            'project_id' => $project->id,
            'project_name' => $project->name,
        ]);

        $this->assertNotNull($result2);
        $this->assertSame(1, Notification::where('event_key', 'task_assigned')->count());
    }

    public function test_global_system_events_without_project_respect_master_is_active_flag(): void
    {
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Global User',
            'email' => 'global@test.com',
            'status' => 1,
        ]);

        $lifecycle = app(LifecycleAndSystemNotificationCoordinator::class);
        $lifecycle->notifyNewLogin($member, 'Android App');

        $this->assertSame(1, Notification::where('listing_id', $member->id)->where('event_key', 'new_login')->count());

        // Disable new_login globally in notification_events
        NotificationEvent::where('event_key', 'new_login')->update(['is_active' => false]);
        NotificationEvent::clearCatalogCache();

        $lifecycle->notifyNewLogin($member, 'iOS App');
        $this->assertSame(1, Notification::where('listing_id', $member->id)->where('event_key', 'new_login')->count());
    }

    public function test_old_notification_rules_sidebar_and_web_routes_are_removed(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('super.notification_settings.index'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('super.notification_settings.update_rules'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('super.notification_settings.broadcast_app_update'));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('super.construction.projects.notifications.update'));

        $this->assertFileDoesNotExist(app_path('Http/Controllers/SuperAdmin/NotificationSettingsController.php'));
        $this->assertFileDoesNotExist(resource_path('js/Pages/SuperAdmin/NotificationSettings/Index.jsx'));
    }
}
