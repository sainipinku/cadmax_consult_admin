<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step9CategoryIJNotificationsTest extends TestCase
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
            $table->string('password')->nullable();
            $table->integer('status')->default(1);
            $table->json('roles')->nullable();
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
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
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
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_category_i_and_j_events_fire_for_project_lifecycle_account_and_system(): void
    {
        $company = Company::create(['name' => 'Lifecycle Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Owner SA']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup', 'status' => 1]);
        $surveyor = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Surv',
            'password' => Hash::make('OldPass123'),
            'status' => 1,
        ]);

        // Account created observer
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'account_created')->exists());
        $this->assertTrue(Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'account_created')->exists());

        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Solar Plant Survey',
            'status' => 'draft',
            'start_date' => now()->addDay()->toDateString(),
        ]);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $surveyor->id, 'role_id' => $surveyorRole->id, 'status' => 'active']);

        // Project status changed, put on hold, resumed, completed
        $project->update(['status' => 'active']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_status_changed')->exists());

        $project->update(['status' => 'on_hold']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_put_on_hold')->exists());

        $project->update(['status' => 'active']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_resumed')->exists());

        // Starting soon + Inactive project check on an older active project
        $idleProject = Project::create(['company_id' => $company->id, 'name' => 'Dormant Site', 'status' => 'active']);
        $idleProject->forceFill(['updated_at' => now()->subDays(10)])->saveQuietly();
        ProjectTeamMember::create(['project_id' => $idleProject->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);

        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll(now());
        $this->assertGreaterThan(0, $summary['project_starting_soon']);
        $this->assertGreaterThan(0, $summary['project_inactive']);

        $project->update(['status' => 'completed']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_completed')->exists());
        $this->assertTrue(Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'project_completed')->exists());

        // Category J: login, password change, sync, connectivity, app update broadcast
        app(LifecycleAndSystemNotificationCoordinator::class)->notifyNewLogin($surveyor, 'Android 14');
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'new_login')->exists());

        Sanctum::actingAs($surveyor);
        $this->postJson('/api/profile/change-password', [
            'current_password' => 'OldPass123',
            'password' => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'password_changed')->exists());

        $this->postJson('/api/member/sync-status', ['status' => 'completed', 'count' => 4])->assertOk();
        $this->postJson('/api/member/sync-status', ['status' => 'failed', 'reason' => 'Timeout'])->assertOk();
        $this->postJson('/api/member/connectivity-status', ['status' => 'lost'])->assertOk();
        $this->postJson('/api/member/connectivity-status', ['status' => 'restored'])->assertOk();

        foreach (['data_sync_completed', 'data_sync_failed', 'internet_connection_lost', 'internet_connection_restored'] as $ev) {
            $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', $ev)->exists(), "Expected {$ev}");
        }

        // Admin broadcasts app update
        Sanctum::actingAs($sa);
        $this->postJson('/api/construction/app-versions/broadcast', [
            'platform' => 'android',
            'version_code' => '210',
            'version_name' => '2.1.0',
            'is_mandatory' => false,
        ])->assertCreated();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'app_update_available')->exists());

        // Account deactivated observer
        $surveyor->update(['status' => 0]);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'account_deactivated')->exists());
    }
}
