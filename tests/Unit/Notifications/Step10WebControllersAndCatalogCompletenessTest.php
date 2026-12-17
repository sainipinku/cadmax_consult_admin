<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\Member;
use App\Models\Notification;
use App\Models\NotificationAppVersion;
use App\Models\NotificationRule;
use App\Models\Project;
use App\Models\SuperAdmin;
use App\Support\NotificationEventCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Step10WebControllersAndCatalogCompletenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Queue::fake();

        $this->buildSchema();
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

        Schema::create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->timestamps();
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

        foreach ([
            '2026_12_15_000002_create_notification_rules_table.php',
            '2026_12_15_000003_create_member_notification_preferences_table.php',
            '2026_12_15_000004_create_notification_dispatch_logs_and_cooldowns_tables.php',
            '2026_12_15_000005_add_notification_domain_support_tables.php',
            '2026_12_17_000001_create_notification_events_and_project_settings_tables.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }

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
    }

    public function test_catalog_every_event_has_valid_section_category_priority_and_copy(): void
    {
        $events = NotificationEventCatalog::all();
        $this->assertGreaterThanOrEqual(70, count($events));

        $validCategories = array_keys(NotificationEventCatalog::CATEGORIES);
        $validPriorities = [
            NotificationEventCatalog::PRIORITY_CRITICAL,
            NotificationEventCatalog::PRIORITY_IMPORTANT,
            NotificationEventCatalog::PRIORITY_NORMAL,
        ];

        foreach ($events as $key => $meta) {
            $this->assertSame($key, $meta['key']);
            $this->assertContains($meta['section'], ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J']);
            $this->assertContains($meta['category'], $validCategories);
            $this->assertContains($meta['priority'], $validPriorities);
            $this->assertNotEmpty($meta['title']);
            $this->assertNotEmpty($meta['body']);
        }
    }

    public function test_web_routes_for_member_preferences_and_superadmin_rules_work(): void
    {
        $company = Company::create(['name' => 'Web UI Corp']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Super Owner',
            'roles' => ['super_admin'],
            'status' => 1,
        ]);
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Web Surveyor',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Web Survey Project']);

        // Member Web preferences save
        $this->actingAs($member, 'member')
            ->putJson('/member/notifications/preferences', [
                'items' => [
                    ['event_key' => 'task_details_updated', 'push_enabled' => false],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        // Old SuperAdmin Notification Rules UI routes were removed
        $this->actingAs($sa, 'superadmin')
            ->get('/super/notification-settings')
            ->assertNotFound();

        // SuperAdmin Project Notifications Tab update endpoint
        (new \Database\Seeders\NotificationEventSeeder())->run();

        $this->actingAs($sa, 'superadmin')
            ->putJson(route('super.construction.projects.notifications.update', $project), [
                'settings' => [
                    'task_started' => false,
                    'project_assigned' => true,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('notificationSettingsData.disabled_count', 1);

        $this->assertDatabaseHas('project_notification_settings', [
            'project_id' => $project->id,
            'event_key' => 'task_started',
            'is_enabled' => 0,
        ]);

        // API App update broadcast continues working
        $this->actingAs($sa, 'sanctum')
            ->postJson('/api/construction/app-versions/broadcast', [
                'platform' => 'android',
                'version_code' => '300',
                'version_name' => '3.0.0',
            ])
            ->assertCreated()
            ->assertJsonPath('notified_users', 1);

        $this->assertSame(1, NotificationAppVersion::count());
        $this->assertTrue(
            Notification::where('listing_id', $member->id)->where('event_key', 'app_update_available')->exists()
        );
    }
}
