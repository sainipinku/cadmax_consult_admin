<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Employee;
use App\Models\EmployeeLocation;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\Construction\ConstructionTeamAssignmentService;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step3Phase1NotificationsTest extends TestCase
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
            $table->string('assignment_scope')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status')->default('active');
            $table->string('assigned_by_type')->nullable();
            $table->unsignedBigInteger('assigned_by_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('title');
            $table->string('status')->default('pending');
            $table->datetime('start_date')->nullable();
            $table->datetime('end_date')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_to');
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->string('status')->default('pending_acceptance');
            $table->timestamp('accepted_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_survey_visits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('survey_plan_id')->nullable();
            $table->unsignedBigInteger('checked_in_by_member_id')->nullable();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->integer('status')->default(10);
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

        Schema::create('construction_daily_progress_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->date('report_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_survey_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('survey_visit_id')->nullable();
            $table->unsignedBigInteger('submitted_by_member_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->integer('status')->default(20);
            $table->text('review_notes')->nullable();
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

    private function seedActorsAndProject(): array
    {
        $company = Company::create(['name' => 'Jaipur Survey Ltd']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Admin Owner',
            'email' => 'owner@survey.test',
        ]);

        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Supervisor Raj', 'email' => 'raj@survey.test', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Team 02', 'email' => 'team02@survey.test', 'status' => 1]);

        $project = Project::create([
            'company_id' => $company->id,
            'name' => 'Jaipur Highway Project',
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'geofence_radius_meters' => 250,
            'status' => 'active',
        ]);

        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);

        return compact('company', 'sa', 'managerRole', 'surveyorRole', 'supervisor', 'surveyor', 'project');
    }

    public function test_phase_1_project_assignment_accept_reject_and_completion_alerts(): void
    {
        $ctx = $this->seedActorsAndProject();
        $project = $ctx['project'];
        $surveyor = $ctx['surveyor'];
        $supervisor = $ctx['supervisor'];

        // #1 Project assigned
        app(ConstructionTeamAssignmentService::class)->assign($project, [
            'member_id' => $surveyor->id,
            'role_id' => $ctx['surveyorRole']->id,
            'status' => 'active',
        ], $ctx['sa']);

        $this->assertTrue(
            Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_assigned')->exists()
        );

        // #2 Task accept & reject endpoints
        $task = Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $project->id,
            'title' => 'Topographical Survey',
            'status' => 'pending',
        ]);
        TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $task->id,
            'project_id' => $project->id,
            'assigned_to' => $surveyor->id,
        ]);

        Sanctum::actingAs($surveyor);
        $this->postJson("/api/tasks/{$task->id}/accept")->assertOk();
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'assignment_accepted')->exists()
        );

        $this->postJson("/api/tasks/{$task->id}/reject", ['reason' => 'Equipment unavailable'])->assertOk();
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'assignment_rejected')->exists()
        );

        // #3, #8, #10, #11 Coordinator triggers
        $coord = app(SurveyNotificationCoordinator::class);
        $coord->notifyTaskStarted($task, $project, $surveyor);
        $coord->notifyTaskCompletedOrIncomplete($task, 'incomplete', 'Rain obstruction', $project, $surveyor);
        $coord->notifyDailyWorkSubmitted($project, $surveyor);
        $coord->notifySitePhotosUploaded($project, 3, $surveyor);

        foreach (['task_started', 'task_incomplete', 'daily_update_submitted', 'new_site_photos_uploaded'] as $eventKey) {
            $this->assertTrue(
                Notification::where('listing_id', $supervisor->id)->where('event_key', $eventKey)->exists(),
                "Expected {$eventKey} notification to exist."
            );
        }
    }

    public function test_phase_1_gps_geofence_signal_loss_and_restoration_with_safeguards(): void
    {
        $ctx = $this->seedActorsAndProject();
        $project = $ctx['project'];
        $surveyor = $ctx['surveyor'];
        $supervisor = $ctx['supervisor'];

        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $surveyor->id, 'role_id' => $ctx['surveyorRole']->id, 'status' => 'active']);
        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $surveyor->id]);

        $visit = SurveyVisit::create([
            'project_id' => $project->id,
            'checked_in_by_member_id' => $surveyor->id,
            'check_in_at' => now()->subMinutes(40),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        // #4 Inside geofence -> reached_assigned_site
        EmployeeLocation::recordIfValid($surveyor, 26.9125, 75.7874, 10, now());
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'reached_assigned_site')->exists()
        );

        // #5 Outside geofence (~5km away) -> outside_assigned_location
        EmployeeLocation::recordIfValid($surveyor, 26.9600, 75.8200, 15, now());
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'outside_assigned_location')->exists()
        );

        // #6 Signal lost after 25 minutes without ping
        $surveyor->forceFill(['location_captured_at' => now()->subMinutes(25)])->save();
        EmployeeLocation::query()->update(['captured_at' => now()->subMinutes(25)]);

        $evaluator = app(ScheduledNotificationEvaluator::class);
        $summary = $evaluator->evaluateAll(now());
        $this->assertGreaterThan(0, $summary['gps_signal_lost']);
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'gps_signal_lost')->exists()
        );

        // Signal restored when fresh ping arrives
        EmployeeLocation::recordIfValid($surveyor, 26.9125, 75.7874, 10, now());
        $this->assertTrue(
            Notification::where('listing_id', $supervisor->id)->where('event_key', 'gps_signal_restored')->exists()
        );
        $this->assertTrue(
            Notification::where('listing_id', $surveyor->id)->where('event_key', 'gps_signal_restored')->exists()
        );

        unset($visit);
    }

    public function test_phase_1_scheduled_deadlines_cutoffs_approvals_and_route_summary(): void
    {
        $ctx = $this->seedActorsAndProject();
        $project = $ctx['project'];
        $surveyor = $ctx['surveyor'];
        $supervisor = $ctx['supervisor'];

        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $surveyor->id, 'role_id' => $ctx['surveyorRole']->id, 'status' => 'active']);
        EmployeeLocation::create([
            'member_id' => $surveyor->id,
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'captured_at' => Carbon::now('Asia/Kolkata')->setTime(14, 0, 0)->setTimezone('UTC'),
        ]);

        // #7 Not started + Overdue task
        Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $project->id,
            'title' => 'Morning Survey',
            'status' => 'pending',
            'start_date' => Carbon::now('Asia/Kolkata')->toDateString(),
            'end_date' => Carbon::now('Asia/Kolkata')->subDay()->toDateString(),
        ]);

        // #12 Approval pending + work_rejected observer
        $submission = SurveySubmission::create([
            'project_id' => $project->id,
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now()->subHours(30),
            'status' => SurveySubmission::STATUS_SUBMITTED,
        ]);
        // Reject another submission -> work_rejected to surveyor
        $rejectedSub = SurveySubmission::create([
            'project_id' => $project->id,
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now()->subHours(2),
            'status' => SurveySubmission::STATUS_SUBMITTED,
        ]);
        $rejectedSub->update(['status' => SurveySubmission::STATUS_REJECTED, 'review_notes' => 'Blurry coordinates']);
        $this->assertTrue(
            Notification::where('listing_id', $surveyor->id)->where('event_key', 'work_rejected')->exists()
        );

        // #13 & #15 Project deadline approaching + overdue
        $project->update(['expected_end_date' => Carbon::now('Asia/Kolkata')->addDays(2)->toDateString()]);
        $overdueProject = Project::create([
            'company_id' => $ctx['company']->id,
            'name' => 'Late Bridge Survey',
            'status' => 'active',
            'expected_end_date' => Carbon::now('Asia/Kolkata')->subDays(2)->toDateString(),
        ]);
        ProjectTeamMember::create(['project_id' => $overdueProject->id, 'member_id' => $supervisor->id, 'role_id' => $ctx['managerRole']->id, 'status' => 'active']);

        // Run evaluator at 18:30 IST (within daily report cutoff window & after 18:00 route summary)
        $nowIst = Carbon::now('Asia/Kolkata')->setTime(18, 30, 0);
        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll($nowIst->copy()->setTimezone('UTC'));

        $this->assertGreaterThan(0, $summary['task_not_started']);
        $this->assertGreaterThan(0, $summary['task_delayed_overdue']);
        $this->assertGreaterThan(0, $summary['approval_pending']);
        $this->assertGreaterThan(0, $summary['project_deadline_approaching']);
        $this->assertGreaterThan(0, $summary['project_overdue']);
        $this->assertGreaterThan(0, $summary['daily_route_available']);
        // Note: project had SurveySubmission today? Only from subHours(30) & subHours(2); subHours(2) IS today so let's also assert daily_report_pending on overdueProject!
        $this->assertGreaterThan(0, $summary['daily_report_pending']);
        unset($submission);
    }
}
