<?php

namespace Tests\Unit\Notifications;

use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\ConstructionVehicle;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Services\Construction\ConstructionTeamAssignmentService;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step8CategoryGHNotificationsTest extends TestCase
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
            $table->date('assigned_from')->nullable();
            $table->date('assigned_to')->nullable();
            $table->string('assignment_scope')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('vehicle_id')->nullable();
            $table->string('vehicle_number')->nullable();
            $table->string('vehicle_name')->nullable();
            $table->date('insurance_end_date')->nullable();
            $table->date('puc_expiry_date')->nullable();
            $table->integer('insurance_status')->default(1);
            $table->integer('puc_status')->default(1);
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('vehicle_images', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vehicle_id');
            $table->string('image_path')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('construction_vehicles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('vehicle_code')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('driver_member_id')->nullable();
            $table->timestamp('assigned_from')->nullable();
            $table->timestamp('assigned_to')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('construction_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->date('attendance_date')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->timestamps();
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

    public function test_category_g_and_h_events_fire_for_fleet_team_attendance_and_schedules(): void
    {
        $company = Company::create(['name' => 'Fleet & Team Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Admin Owner']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv', 'status' => 1]);
        $driver = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Driver', 'status' => 1]);

        $project = Project::create(['company_id' => $company->id, 'name' => 'Highway Fleet', 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);

        // Category H: Team member added & removed + composition changed
        $teamService = app(ConstructionTeamAssignmentService::class);
        $ptm = $teamService->assign($project, ['member_id' => $surveyor->id, 'role_id' => $surveyorRole->id, 'status' => 'active'], $sa);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'team_member_added')->exists());
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'team_composition_changed')->exists());

        // Category G: Driver & Vehicle assignment observer
        $cv = ConstructionVehicle::create(['project_id' => $project->id, 'vehicle_code' => 'VHC-01', 'registration_number' => 'RJ14AB1234']);
        VehicleAssignment::create([
            'project_id' => $project->id,
            'vehicle_id' => $cv->id,
            'driver_member_id' => $driver->id,
            'assigned_from' => now()->subHours(4),
            'assigned_to' => now()->subHour(), // delayed > 30m grace
            'status' => 'active',
        ]);
        $this->assertTrue(Notification::where('listing_id', $driver->id)->where('event_key', 'driver_assigned')->exists());
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'vehicle_assigned_or_changed')->exists());

        // Telemetry endpoints: trip status, driver unavailability, vehicle issue, leave unavailability
        $vehicle = Vehicle::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'vehicle_number' => 'RJ14AB1234',
            'insurance_end_date' => now()->addDays(5)->toDateString(),
        ]);

        Sanctum::actingAs($driver);
        $this->postJson('/api/member/driver-duty/trip-status', ['status' => 'started', 'project_id' => $project->id])->assertOk();
        $this->postJson('/api/member/driver-duty/trip-status', ['status' => 'completed', 'project_id' => $project->id])->assertOk();
        $this->postJson('/api/member/driver-duty/unavailability', ['project_id' => $project->id, 'reason' => 'Sick'])->assertOk();
        $this->postJson("/api/member/vehicles/{$vehicle->id}/issues", ['project_id' => $project->id, 'title' => 'Brake issue', 'description' => 'Brake pad worn'])->assertCreated();

        Sanctum::actingAs($surveyor);
        $this->postJson('/api/member/leave-unavailability', ['project_id' => $project->id, 'dates' => '2026-12-18', 'reason' => 'Personal'])->assertOk();

        foreach (['trip_started', 'trip_completed', 'driver_unavailable', 'vehicle_issue_reported', 'leave_unavailability_submitted'] as $ev) {
            $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', $ev)->exists(), "Expected {$ev}");
        }

        // Field duty started / completed via AttendanceRecordObserver
        $att = AttendanceRecord::create([
            'project_id' => $project->id,
            'member_id' => $surveyor->id,
            'attendance_date' => Carbon::now('Asia/Kolkata')->toDateString(),
            'check_in_at' => now(),
        ]);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'field_duty_started')->exists());

        $att->update(['check_out_at' => now()->addMinutes(5)]);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'field_duty_completed')->exists());

        // Remove team member -> team_member_removed
        $teamService->remove($project, $ptm, $sa);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'team_member_removed')->exists());

        // Scheduled checks: trip_delayed, vehicle_document_expiring, attendance_not_recorded
        $afterCutoffUtc = Carbon::now('Asia/Kolkata')->setTime(11, 30, 0)->setTimezone('UTC');
        VehicleAssignment::query()->update(['assigned_to' => $afterCutoffUtc->copy()->subHours(2)]);
        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll($afterCutoffUtc);

        $this->assertGreaterThan(0, $summary['trip_delayed']);
        $this->assertGreaterThan(0, $summary['vehicle_document_expiring']);
        $this->assertTrue(Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'vehicle_document_expiring')->exists());
    }
}
