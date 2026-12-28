<?php

namespace Tests\Unit\Notifications;

use App\Jobs\SendNotificationEmailJob;
use App\Jobs\SendPushNotificationJob;
use App\Models\Company;
use App\Models\CompanyNotificationSetting;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Notification;
use App\Models\NotificationCooldown;
use App\Models\NotificationDispatchLog;
use App\Models\NotificationEvent;
use App\Models\Permission;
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
use Database\Seeders\NotificationPermissionSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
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
            $table->string('legal_name')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('super_admins', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->boolean('is_project_owner')->default(false);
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
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->boolean('is_project_owner')->default(false);
            $table->string('slug')->nullable();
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
            $table->text('description')->nullable();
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
            $table->string('module')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->string('surface')->default('both');
            $table->timestamps();
        });

        Schema::create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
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
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('assigned_supervisor_member_id')->nullable();
            $table->string('title');
            $table->string('status')->default('pending');
            $table->string('priority')->default('medium');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_survey_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_survey_plan_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('survey_plan_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_drawing_approvals', function (Blueprint $table) {
            $table->id();
            $table->string('assigned_to_type')->nullable();
            $table->unsignedBigInteger('assigned_to_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('driver_member_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_equipment_allocations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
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
            '2026_12_17_000002_create_company_notification_settings_table.php',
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

        // New projects cleanly inherit checked (true) defaults without pre-inserting 86 shadow rows
        $this->assertSame(0, ProjectNotificationSetting::where('project_id', $project->id)->count());

        $service = app(ProjectNotificationSettingService::class);
        $matrix = $service->getProjectMatrix($project);
        $this->assertSame(86, $matrix['enabled_count']);
        $this->assertTrue($service->isEnabledForProject($project->id, 'task_started'));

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

        // 3. Trigger task_started on Project B -> MUST WORK (Project isolation) and notify both Supervisor and SuperAdmin
        $coordinator->notifyTaskStarted($taskB, $projectB, $surveyor);
        $this->assertSame(2, Notification::where('project_id', $projectB->id)->where('event_key', 'task_started')->count());
        $this->assertTrue(
            Notification::where('project_id', $projectB->id)
                ->where('event_key', 'task_started')
                ->where('model', 'member')
                ->where('listing_id', $supervisor->id)
                ->exists()
        );
        $this->assertTrue(
            Notification::where('project_id', $projectB->id)
                ->where('event_key', 'task_started')
                ->where('model', 'superadmin')
                ->where('listing_id', $sa->id)
                ->exists()
        );
        Queue::assertPushed(SendPushNotificationJob::class, 2);

        // 4. Re-check task_started on Project A -> immediately works again for both Supervisor and SuperAdmin
        $this->actingAs($sa, 'superadmin')
            ->putJson(route('super.construction.projects.notifications.update', $projectA), [
                'settings' => [
                    'task_started' => true,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('notificationSettingsData.enabled_count', 85);

        $coordinator->notifyTaskStarted($taskA, $projectA, $surveyor);
        $this->assertSame(2, Notification::where('project_id', $projectA->id)->where('event_key', 'task_started')->count());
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

    public function test_superadmin_all_projects_toggle_applies_to_all_existing_and_future_projects_with_tenant_isolation(): void
    {
        $companyA = Company::create(['name' => 'Tenant Alpha']);
        $companyB = Company::create(['name' => 'Tenant Beta']);

        $saA = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyA->id,
            'name' => 'Alpha SuperAdmin',
            'email' => 'alpha@test.local',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);

        $saB = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyB->id,
            'name' => 'Beta SuperAdmin',
            'email' => 'beta@test.local',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);

        $supervisorA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'company_id' => $companyA->id,
            'name' => 'Alpha Supervisor',
            'email' => 'sup-a@test.local',
            'status' => 1,
            'roles' => ['manager'],
        ]);
        $surveyorA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'company_id' => $companyA->id,
            'name' => 'Alpha Surveyor',
            'email' => 'surv-a@test.local',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);

        $projectA1 = Project::create(['company_id' => $companyA->id, 'name' => 'Alpha Site 1']);
        $projectA2 = Project::create(['company_id' => $companyA->id, 'name' => 'Alpha Site 2']);
        $projectB1 = Project::create(['company_id' => $companyB->id, 'name' => 'Beta Site 1']);

        $roleMgr = ConstructionRole::create([
            'company_id' => $companyA->id,
            'name' => 'Manager',
            'slug' => 'manager',
            'status' => 'active',
        ]);

        foreach ([$projectA1, $projectA2] as $proj) {
            ProjectTeamMember::create([
                'project_id' => $proj->id,
                'member_id' => $supervisorA->id,
                'role_id' => $roleMgr->id,
                'status' => 'active',
            ]);
        }

        $taskA1 = Task::create(['project_id' => $projectA1->id, 'title' => 'A1 Task', 'status' => 'pending']);
        $taskA2 = Task::create(['project_id' => $projectA2->id, 'title' => 'A2 Task', 'status' => 'pending']);

        // SuperAdmin visits outer sidebar Notification Controls page -> defaults to all_projects (86 enabled)
        $inertiaVersion = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '';
        $this->actingAs($saA, 'superadmin')
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $inertiaVersion,
            ])
            ->get(route('super.notifications.settings.index'))
            ->assertOk()
            ->assertJsonPath('component', 'SuperAdmin/Notifications/Settings')
            ->assertJsonPath('props.scopeType', 'all_projects')
            ->assertJsonPath('props.notificationSettingsData.enabled_count', 86);

        // 1. Alpha SuperAdmin unchecks task_started at All-Projects level
        $this->actingAs($saA, 'superadmin')
            ->putJson(route('super.notifications.settings.update'), [
                'scope_type' => 'all_projects',
                'settings' => [
                    'task_started' => false,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('notificationSettingsData.enabled_count', 85)
            ->assertJsonPath('notificationSettingsData.disabled_count', 1);

        $this->assertDatabaseHas('company_notification_settings', [
            'scope_key' => CompanyNotificationSetting::scopeKeyFor($companyA->id),
            'event_key' => 'task_started',
            'is_enabled' => 0,
        ]);

        $settingService = app(ProjectNotificationSettingService::class);
        $this->assertFalse($settingService->isEnabledForProject($projectA1->id, 'task_started'));
        $this->assertFalse($settingService->isEnabledForProject($projectA2->id, 'task_started'));
        // Tenant isolation: Beta SuperAdmin's project remains enabled
        $this->assertTrue($settingService->isEnabledForProject($projectB1->id, 'task_started'));

        // Dispatch on both existing Alpha projects must be suppressed
        $coordinator = app(SurveyNotificationCoordinator::class);
        $coordinator->notifyTaskStarted($taskA1, $projectA1, $surveyorA);
        $coordinator->notifyTaskStarted($taskA2, $projectA2, $surveyorA);
        $this->assertSame(0, Notification::where('event_key', 'task_started')->count());

        // 2. Brand-new Alpha project inherits SuperAdmin All-Projects disabled setting automatically
        $projectA3 = Project::create(['company_id' => $companyA->id, 'name' => 'Alpha Site 3']);
        $this->assertFalse($settingService->isEnabledForProject($projectA3->id, 'task_started'));

        // 3. Re-enable task_started only as an override on Project A2
        $this->actingAs($saA, 'superadmin')
            ->putJson(route('super.notifications.settings.update'), [
                'scope_type' => 'project',
                'project_id' => $projectA2->id,
                'settings' => [
                    'task_started' => true,
                ],
            ])
            ->assertOk();

        $this->assertFalse($settingService->isEnabledForProject($projectA1->id, 'task_started'));
        $this->assertTrue($settingService->isEnabledForProject($projectA2->id, 'task_started'));
        $this->assertFalse($settingService->isEnabledForProject($projectA3->id, 'task_started'));

        // 4. Re-enabling at SuperAdmin All-Projects level propagates to all Alpha projects including A1 & A3
        $this->actingAs($saA, 'superadmin')
            ->putJson(route('super.notifications.settings.update'), [
                'scope_type' => 'all_projects',
                'settings' => [
                    'task_started' => true,
                ],
            ])
            ->assertOk();

        $this->assertTrue($settingService->isEnabledForProject($projectA1->id, 'task_started'));
        $this->assertTrue($settingService->isEnabledForProject($projectA2->id, 'task_started'));
        $this->assertTrue($settingService->isEnabledForProject($projectA3->id, 'task_started'));
        $this->assertTrue($settingService->isEnabledForProject($projectB1->id, 'task_started'));
    }

    public function test_notification_permission_seeder_and_rbac_enforcement(): void
    {
        (new NotificationPermissionSeeder())->run();

        $viewPerm = Permission::where('slug', 'notification.view')->first();
        $managePerm = Permission::where('slug', 'notification.manage')->first();

        $this->assertNotNull($viewPerm);
        $this->assertNotNull($managePerm);
        $this->assertSame('Overview', $viewPerm->module);
        $this->assertSame('Overview', $managePerm->module);

        $company = Company::create(['name' => 'RBAC Corp']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'RBAC SuperAdmin',
            'email' => 'rbac-sa@test.local',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);

        $customRole = ConstructionRole::create([
            'company_id' => $company->id,
            'name' => 'Operations Manager',
            'slug' => 'ops_manager',
            'status' => 'active',
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'company_id' => $company->id,
            'name' => 'Ops Member',
            'email' => 'ops@test.local',
            'status' => 1,
            'roles' => ['ops_manager'],
        ]);

        MemberRoleAssignment::create([
            'member_id' => $member->id,
            'role_id' => $customRole->id,
            'project_id' => null,
            'status' => 1,
        ]);

        // Without notification.view or notification.manage -> both GET and PUT return 403
        $this->actingAs($member, 'admin')
            ->getJson(route('admin.notifications.settings.index'))
            ->assertStatus(403);

        $this->actingAs($member, 'admin')
            ->putJson(route('admin.notifications.settings.update'), [
                'scope_type' => 'all_projects',
                'settings' => ['task_started' => false],
            ])
            ->assertStatus(403);

        // Grant ONLY notification.view -> GET succeeds, PUT still blocked with 403
        DB::table('construction_role_permissions')->insert([
            'role_id' => $customRole->id,
            'permission_id' => $viewPerm->id,
            'surface' => 'both',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \App\Services\Construction\ConstructionAuthorizationService::clearInMemoryCaches();
        \App\Services\Performance\ReferenceCatalogCache::forgetConstructionRoles();
        Cache::flush();

        $inertiaVersion = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '';
        $this->actingAs($member, 'admin')
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $inertiaVersion,
            ])
            ->get(route('admin.notifications.settings.index'))
            ->assertStatus(200)
            ->assertJsonPath('component', 'SuperAdmin/Notifications/Settings')
            ->assertJsonPath('props.canManage', false);

        $this->actingAs($member, 'admin')
            ->putJson(route('admin.notifications.settings.update'), [
                'scope_type' => 'all_projects',
                'settings' => ['task_started' => false],
            ])
            ->assertStatus(403);

        // Grant notification.manage -> PUT now succeeds and saves company-wide default
        DB::table('construction_role_permissions')->insert([
            'role_id' => $customRole->id,
            'permission_id' => $managePerm->id,
            'surface' => 'both',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \App\Services\Construction\ConstructionAuthorizationService::clearInMemoryCaches();
        \App\Services\Performance\ReferenceCatalogCache::forgetConstructionRoles();
        Cache::flush();

        $this->actingAs($member, 'admin')
            ->putJson(route('admin.notifications.settings.update'), [
                'scope_type' => 'all_projects',
                'settings' => ['task_started' => false],
            ])
            ->assertOk()
            ->assertJsonPath('notificationSettingsData.disabled_count', 1);

        $this->assertFalse(
            app(ProjectNotificationSettingService::class)->isEnabledForProject(null, 'task_started', $company->id)
        );
    }

    public function test_old_notification_rules_sidebar_and_web_routes_are_removed(): void
    {
        $this->assertFalse(Route::has('super.notification_settings.index'));
        $this->assertFalse(Route::has('super.notification_settings.update_rules'));
        $this->assertFalse(Route::has('super.notification_settings.broadcast_app_update'));
        $this->assertTrue(Route::has('super.construction.projects.notifications.update'));
        $this->assertTrue(Route::has('admin.construction.projects.notifications.update'));
        $this->assertTrue(Route::has('super.notifications.settings.index'));
        $this->assertTrue(Route::has('super.notifications.settings.update'));
        $this->assertTrue(Route::has('admin.notifications.settings.index'));
        $this->assertTrue(Route::has('admin.notifications.settings.update'));

        $this->assertFileDoesNotExist(app_path('Http/Controllers/SuperAdmin/NotificationSettingsController.php'));
        $this->assertFileDoesNotExist(resource_path('js/Pages/SuperAdmin/NotificationSettings/Index.jsx'));
        $this->assertFileExists(resource_path('js/Pages/SuperAdmin/Notifications/Settings.jsx'));
    }
}
