<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\SuperAdmin;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step2NotificationApisTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');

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

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug');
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
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_member_can_filter_notifications_by_category_and_mark_category_read(): void
    {
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Field Surveyor',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);

        Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'project_id' => 5,
            'task_id' => 9,
            'type' => 'task_assigned',
            'category' => 'task_project',
            'priority' => 'important',
            'event_key' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'New Task Assigned', 'message' => 'Task 9', 'project_id' => 5, 'task_id' => 9],
        ]);

        Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'project_id' => 5,
            'type' => 'gps_signal_lost',
            'category' => 'location_gps',
            'priority' => 'critical',
            'event_key' => 'gps_signal_lost',
            'status' => 'unread',
            'data' => ['title' => 'GPS Update Unavailable', 'message' => 'No ping', 'project_id' => 5],
        ]);

        Sanctum::actingAs($member);

        $res = $this->getJson('/api/notifications?category=location_gps');
        $res->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonPath('unread_by_category.task_project', 1)
            ->assertJsonPath('unread_by_category.location_gps', 1)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.event_key', 'gps_signal_lost')
            ->assertJsonPath('data.data.0.priority', 'critical')
            ->assertJsonPath('data.data.0.deep_link.project_id', 5);

        $mark = $this->patchJson('/api/notifications/read-all', ['category' => 'location_gps']);
        $mark->assertOk()
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('unread_by_category.location_gps', 0)
            ->assertJsonPath('unread_by_category.task_project', 1);
    }

    public function test_preferences_endpoint_updates_normal_and_locks_critical(): void
    {
        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Field Surveyor',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);

        Sanctum::actingAs($member);

        $put = $this->putJson('/api/notifications/preferences', [
            'items' => [
                ['event_key' => 'task_details_updated', 'push_enabled' => false],
                ['event_key' => 'outside_assigned_location', 'push_enabled' => false],
            ],
        ]);

        $put->assertOk()
            ->assertJsonPath('skipped_policy_locked.0', 'outside_assigned_location');

        $get = $this->getJson('/api/notifications/preferences');
        $get->assertOk();
        $events = collect($get->json('data.events'))->keyBy('event_key');
        $this->assertFalse($events['task_details_updated']['push_enabled']);
        $this->assertTrue($events['outside_assigned_location']['push_enabled']);
        $this->assertTrue($events['outside_assigned_location']['policy_locked']);
    }

    public function test_admin_can_configure_notification_rules_while_surveyor_is_forbidden(): void
    {
        $company = Company::create(['name' => 'Survey Tech']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Company Admin SA',
            'roles' => ['super_admin'],
        ]);
        $project = Project::create(['company_id' => $company->id, 'name' => 'Jaipur Survey']);
        $surveyor = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Field Surveyor',
            'status' => 1,
            'roles' => ['surveyor'],
        ]);

        // Surveyor cannot update rules
        Sanctum::actingAs($surveyor);
        $this->putJson('/api/construction/notification-rules', [
            'geofence_radius_meters' => 500,
        ])->assertStatus(403);

        // SuperAdmin can update rules
        Sanctum::actingAs($sa);
        $this->putJson('/api/construction/notification-rules', [
            'project_id' => $project->id,
            'geofence_radius_meters' => 320,
            'daily_report_cutoff_time' => '18:00',
            'duplicate_cooldown_minutes' => 20,
        ])->assertOk()
            ->assertJsonPath('data.effective.geofence_radius_meters', 320)
            ->assertJsonPath('data.effective.daily_report_cutoff_time', '18:00')
            ->assertJsonPath('data.effective.duplicate_cooldown_minutes', 20);
    }
}
