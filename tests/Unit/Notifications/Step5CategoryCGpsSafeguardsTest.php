<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Employee;
use App\Models\EmployeeLocation;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveyVisit;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step5CategoryCGpsSafeguardsTest extends TestCase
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
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('location_captured_at')->nullable();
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

        Schema::create('employee_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->float('accuracy')->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();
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

        Schema::create('job_posts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('title')->nullable();
            $table->string('company')->nullable();
            $table->string('status')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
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

        Schema::create('construction_survey_visits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('survey_plan_id')->nullable();
            $table->unsignedBigInteger('checked_in_by_member_id')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->integer('status')->default(10);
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
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_tracking_status_endpoints_and_gps_safeguards(): void
    {
        $company = Company::create(['name' => 'GPS Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Admin SA']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup GPS', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv GPS', 'status' => 1]);
        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $surveyor->id]);

        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Metro Corridor',
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'geofence_radius_meters' => 250,
            'status' => 'active',
        ]);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        SurveyVisit::create([
            'project_id' => $project->id,
            'checked_in_by_member_id' => $surveyor->id,
            'check_in_at' => now()->subHour(),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        // 1. Tracking started / stopped + location unavailable telemetry
        Sanctum::actingAs($surveyor);
        $this->postJson('/api/member/location/tracking', ['status' => 'started', 'project_id' => $project->id])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'tracking_started')->exists());

        $this->postJson('/api/member/location/tracking', ['status' => 'stopped', 'project_id' => $project->id])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'tracking_stopped')->exists());

        $this->postJson('/api/member/location/status', ['status' => 'permission_denied', 'project_id' => $project->id])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'location_unavailable')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'location_unavailable')->exists());

        // 2. Safeguard: Low accuracy (> 150m) outside coordinate must NOT trigger left_assigned_site or outside_assigned_location
        EmployeeLocation::recordIfValid($surveyor, 26.9125, 75.7874, 10, now()->subMinutes(5));
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'reached_assigned_site')->exists());

        EmployeeLocation::recordIfValid($surveyor, 26.9800, 75.8500, 800, now()->subMinutes(3));
        $this->assertFalse(Notification::where('listing_id', $supervisor->id)->where('event_key', 'left_assigned_site')->exists());

        // 3. Valid accurate exit + far distance + high speed -> triggers left_assigned_site, location_deviation, and unusual_movement
        EmployeeLocation::recordIfValid($surveyor, 26.9800, 75.8500, 10, now()->subMinutes(2));
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'left_assigned_site')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'location_deviation')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'unusual_movement')->exists());
    }

    public function test_no_movement_detected_fires_when_stationary_with_healthy_gps(): void
    {
        $company = Company::create(['name' => 'Static Check Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'SA']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv', 'status' => 1]);

        $project = Project::create(['company_id' => $company->id, 'name' => 'Static Site', 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        SurveyVisit::create([
            'project_id' => $project->id,
            'checked_in_by_member_id' => $surveyor->id,
            'check_in_at' => now()->subHours(2),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        // Stationary pings spanning 40 minutes (< 30m displacement) with recent ping (GPS healthy)
        EmployeeLocation::create(['member_id' => $surveyor->id, 'latitude' => 26.9124, 'longitude' => 75.7873, 'accuracy' => 10, 'captured_at' => now()->subMinutes(42)]);
        EmployeeLocation::create(['member_id' => $surveyor->id, 'latitude' => 26.91245, 'longitude' => 75.78732, 'accuracy' => 10, 'captured_at' => now()->subMinutes(2)]);
        $surveyor->forceFill(['location_captured_at' => now()->subMinutes(2)])->save();

        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll(now());
        $this->assertGreaterThan(0, $summary['no_movement_detected']);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'no_movement_detected')->exists());
    }

    public function test_critical_location_alerts_escalate_to_project_admin_and_super_admin_and_appear_in_admin_bell(): void
    {
        $company = Company::create(['name' => 'Critical Esc Co']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Project SuperAdmin',
            'email' => 'sa-gps@example.com',
            'status' => 1,
        ]);

        $projectAdminRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Project Admin', 'slug' => 'project_admin']);
        $draftRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Draft Person', 'slug' => 'draft_person']);
        $reviewerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Review Approver', 'slug' => 'review_approver']);

        $projectAdmin = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Project Admin Member', 'status' => 1]);
        $draftsman = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Draft Person Only', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Ram ji', 'status' => 1]);
        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $surveyor->id]);

        $projectA = Project::create([
            'company_id' => $company->id,
            'name' => 'Site A',
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'geofence_radius_meters' => 250,
            'status' => 'active',
        ]);
        $projectB = Project::create(['company_id' => $company->id, 'name' => 'Site B', 'status' => 'active']);

        ProjectTeamMember::create(['project_id' => $projectA->id, 'member_id' => $projectAdmin->id, 'role_id' => $projectAdminRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $projectA->id, 'member_id' => $draftsman->id, 'role_id' => $draftRole->id, 'status' => 'active']);

        // Draftsman holds review_approver ONLY on Project B (must NOT receive Project A's location alerts)
        MemberRoleAssignment::create([
            'member_id' => $draftsman->id,
            'role_id' => $reviewerRole->id,
            'project_id' => $projectB->id,
            'status' => 1,
        ]);

        SurveyVisit::create([
            'project_id' => $projectA->id,
            'checked_in_by_member_id' => $surveyor->id,
            'check_in_at' => now()->subHour(),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        // Surveyor pings far outside configured site boundary -> critical location alerts must reach BOTH Project Admin and SuperAdmin
        EmployeeLocation::recordIfValid($surveyor, 26.9800, 75.8500, 10, now()->subMinutes(2));

        $this->assertTrue(
            Notification::where('model', 'member')->where('listing_id', $projectAdmin->id)->where('event_key', 'outside_assigned_location')->exists(),
            'Project Admin must receive outside_assigned_location critical alert'
        );
        $this->assertTrue(
            Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'outside_assigned_location')->exists(),
            'Project SuperAdmin must receive outside_assigned_location critical alert'
        );
        $this->assertTrue(
            Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'location_deviation')->exists(),
            'Project SuperAdmin must receive location_deviation critical alert'
        );
        $this->assertFalse(
            Notification::where('model', 'member')->where('listing_id', $draftsman->id)->where('event_key', 'outside_assigned_location')->exists(),
            'Draft Person on Site A must not receive Site A supervisor alerts solely due to a role on Site B'
        );

        // Critical GPS signal lost also escalates to Project Admin and SuperAdmin
        $surveyor->forceFill(['location_captured_at' => now()->subMinutes(30)])->save();
        EmployeeLocation::query()->update(['captured_at' => now()->subMinutes(30)]);
        app(ScheduledNotificationEvaluator::class)->evaluateAll(now());

        $this->assertTrue(
            Notification::where('model', 'member')->where('listing_id', $projectAdmin->id)->where('event_key', 'gps_signal_lost')->exists(),
            'Project Admin must receive gps_signal_lost critical alert'
        );
        $this->assertTrue(
            Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'gps_signal_lost')->exists(),
            'Project SuperAdmin must receive gps_signal_lost critical alert'
        );

        // Admin authenticated on `admin` guard must see domain alerts stored under `model = member` via /admin/api/notifications/*
        $adminList = $this->actingAs($projectAdmin, 'admin')
            ->getJson('/admin/api/notifications/list?category=location_gps&priority=critical&per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_by_category.location_gps', 3);

        $initialAdminUnread = (int) $adminList->json('unread');
        $adminEventKeys = collect($adminList->json('data.data'))->pluck('event_key')->all();
        $this->assertEqualsCanonicalizing(
            ['outside_assigned_location', 'location_deviation', 'gps_signal_lost'],
            $adminEventKeys
        );

        // SuperAdmin authenticated on `superadmin` guard must also see critical location alerts via /super/notifications/api/list
        $superList = $this->actingAs($sa, 'superadmin')
            ->getJson('/super/notifications/api/list?category=location_gps&priority=critical&per_page=10')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('unread_by_category.location_gps', 3);

        $superEventKeys = collect($superList->json('data.data'))->pluck('event_key')->all();
        $this->assertEqualsCanonicalizing(
            ['outside_assigned_location', 'location_deviation', 'gps_signal_lost'],
            $superEventKeys
        );

        $outsideNotif = Notification::where('model', 'member')
            ->where('listing_id', $projectAdmin->id)
            ->where('event_key', 'outside_assigned_location')
            ->firstOrFail();

        $this->actingAs($projectAdmin, 'admin')
            ->patchJson("/admin/api/notifications/{$outsideNotif->uuid}/read")
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => $initialAdminUnread - 1]);
    }
}
