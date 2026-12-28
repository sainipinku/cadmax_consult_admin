<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionDocument;
use App\Models\ConstructionRole;
use App\Models\ConstructionVehicle;
use App\Models\Employee;
use App\Models\EmployeeLocation;
use App\Models\Member;
use App\Models\MemberRoleAssignment;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveyVisit;
use App\Models\Task;
use App\Models\VehicleAssignment;
use App\Services\Notifications\FleetAndTeamNotificationCoordinator;
use App\Services\Notifications\GpsEvaluationService;
use App\Services\Notifications\LifecycleAndSystemNotificationCoordinator;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use App\Services\Notifications\SurveyNotificationCoordinator;
use App\Support\NotificationEventCatalog;
use Database\Seeders\NotificationEventSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskOversightRecipientsNotificationTest extends TestCase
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
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('company_name')->nullable();
            $table->string('slug')->nullable();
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
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('project_code')->nullable();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
            $table->date('start_date')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('active');
            $table->string('current_stage')->default('survey');
            $table->string('client_review_status')->default('pending');
            $table->boolean('is_locked')->default(false);
            $table->integer('revision_iteration_count')->default(0);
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
            $table->integer('status')->default(10);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('documentable_type')->nullable();
            $table->unsignedBigInteger('documentable_id')->nullable();
            $table->string('folder')->nullable();
            $table->string('file_name')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('disk')->nullable();
            $table->string('path')->nullable();
            $table->integer('version_no')->default(1);
            $table->string('uploaded_by_type')->nullable();
            $table->unsignedBigInteger('uploaded_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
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

        Schema::create('construction_project_team_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('member_id');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->string('assignment_scope')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('title');
            $table->string('status')->default('pending');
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
            '2026_12_17_000001_create_notification_events_and_project_settings_tables.php',
            '2026_12_17_000002_create_company_notification_settings_table.php',
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTwoCompanyFixture(): array
    {
        $companyA = Company::create(['name' => 'Alpha Survey Co']);
        $saA = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyA->id,
            'name' => 'Alpha SuperAdmin',
            'email' => 'sa@alpha.test',
            'status' => 1,
        ]);

        $roleProjectAdminA = ConstructionRole::create([
            'company_id' => $companyA->id,
            'name' => 'Project Admin',
            'slug' => 'project_admin',
            'status' => 'active',
        ]);
        $roleManagerA = ConstructionRole::create([
            'company_id' => $companyA->id,
            'name' => 'Manager',
            'slug' => 'manager',
            'status' => 'active',
        ]);
        $roleSeniorA = ConstructionRole::create([
            'company_id' => $companyA->id,
            'name' => 'Senior Survey Men',
            'slug' => 'senior_survey_men',
            'status' => 'active',
        ]);
        $roleSurveyorA = ConstructionRole::create([
            'company_id' => $companyA->id,
            'name' => 'Surveyor',
            'slug' => 'surveyor',
            'status' => 'active',
        ]);

        $projectAdminA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'name' => 'Alpha Project Admin',
            'email' => 'padmin@alpha.test',
            'status' => 1,
        ]);
        $supervisorA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'name' => 'Alpha Supervisor',
            'email' => 'sup@alpha.test',
            'status' => 1,
        ]);
        $ssmA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'name' => 'Senior Survey A',
            'email' => 'ssm-a@alpha.test',
            'status' => 1,
        ]);
        $ssmB = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'name' => 'Senior Survey B',
            'email' => 'ssm-b@alpha.test',
            'status' => 1,
        ]);
        $employeeA = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saA->id,
            'name' => 'Field Surveyor A',
            'email' => 'emp@alpha.test',
            'status' => 1,
        ]);

        // Company-wide Senior Survey Men role assignments
        MemberRoleAssignment::create([
            'member_id' => $ssmA->id,
            'role_id' => $roleSeniorA->id,
            'project_id' => null,
            'status' => 1,
        ]);
        MemberRoleAssignment::create([
            'member_id' => $ssmB->id,
            'role_id' => $roleSeniorA->id,
            'project_id' => null,
            'status' => 1,
        ]);

        $projectA = Project::create([
            'company_id' => $companyA->id,
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $saA->id,
            'name' => 'Highway Survey Alpha',
        ]);
        $projectB = Project::create([
            'company_id' => $companyA->id,
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $saA->id,
            'name' => 'Bridge Survey Alpha',
        ]);

        // Project A team: projectAdminA, supervisorA, ssmA (via assignment_scope), employeeA
        ProjectTeamMember::create([
            'project_id' => $projectA->id,
            'member_id' => $projectAdminA->id,
            'role_id' => $roleProjectAdminA->id,
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $projectA->id,
            'member_id' => $supervisorA->id,
            'role_id' => $roleManagerA->id,
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $projectA->id,
            'member_id' => $ssmA->id,
            'role_id' => null,
            'assignment_scope' => 'senior_survey_men',
            'status' => 'active',
        ]);
        ProjectTeamMember::create([
            'project_id' => $projectA->id,
            'member_id' => $employeeA->id,
            'role_id' => $roleSurveyorA->id,
            'status' => 'active',
        ]);

        // Project B team: ssmB only
        ProjectTeamMember::create([
            'project_id' => $projectB->id,
            'member_id' => $ssmB->id,
            'role_id' => $roleSeniorA->id,
            'assignment_scope' => 'senior_survey_men',
            'status' => 'active',
        ]);

        $taskA = Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $projectA->id,
            'title' => 'Boundary Survey',
            'status' => 'pending',
        ]);

        // Second company for cross-company isolation
        $companyB = Company::create(['name' => 'Beta Survey Co']);
        $saB = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $companyB->id,
            'name' => 'Beta SuperAdmin',
            'email' => 'sa@beta.test',
            'status' => 1,
        ]);
        $roleAdminB = ConstructionRole::create([
            'company_id' => $companyB->id,
            'name' => 'Admin',
            'slug' => 'admin',
            'status' => 'active',
        ]);
        $roleSeniorB = ConstructionRole::create([
            'company_id' => $companyB->id,
            'name' => 'Senior Survey Men',
            'slug' => 'senior_survey_men',
            'status' => 'active',
        ]);
        $adminB = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saB->id,
            'name' => 'Beta Admin',
            'email' => 'admin@beta.test',
            'status' => 1,
        ]);
        $ssmOtherCompany = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $saB->id,
            'name' => 'Beta Senior Survey',
            'email' => 'ssm@beta.test',
            'status' => 1,
        ]);
        MemberRoleAssignment::create([
            'member_id' => $adminB->id,
            'role_id' => $roleAdminB->id,
            'project_id' => null,
            'status' => 1,
        ]);
        MemberRoleAssignment::create([
            'member_id' => $ssmOtherCompany->id,
            'role_id' => $roleSeniorB->id,
            'project_id' => null,
            'status' => 1,
        ]);

        return compact(
            'companyA', 'saA', 'projectAdminA', 'supervisorA', 'ssmA', 'ssmB', 'employeeA',
            'projectA', 'projectB', 'taskA',
            'companyB', 'saB', 'adminB', 'ssmOtherCompany',
            'roleSeniorA'
        );
    }

    public function test_task_started_team_reached_site_and_task_completed_notify_project_admin_super_admin_senior_survey_men_and_supervisor(): void
    {
        $f = $this->seedTwoCompanyFixture();
        $coordinator = app(SurveyNotificationCoordinator::class);

        $coordinator->notifyTaskStarted($f['taskA'], $f['projectA'], $f['employeeA']);
        $coordinator->notifyTeamReachedSite($f['projectA'], $f['employeeA']);
        $coordinator->notifyTaskCompletedOrIncomplete($f['taskA'], 'completed', null, $f['projectA'], $f['employeeA']);

        foreach (['task_started', 'team_reached_site', 'task_completed'] as $eventKey) {
            $rows = Notification::where('project_id', $f['projectA']->id)
                ->where('event_key', $eventKey)
                ->get();

            // Exactly 4 unique recipients: Project Admin, SuperAdmin, Senior Survey A, Supervisor
            $this->assertCount(4, $rows, "Expected 4 recipients for {$eventKey}, got {$rows->count()}.");

            $pairs = $rows->map(fn ($n) => "{$n->model}:{$n->listing_id}")->sort()->values()->all();
            $expected = collect([
                "member:{$f['projectAdminA']->id}",
                "superadmin:{$f['saA']->id}",
                "member:{$f['ssmA']->id}",
                "member:{$f['supervisorA']->id}",
            ])->sort()->values()->all();

            $this->assertSame($expected, $pairs, "Unexpected recipient set for {$eventKey}.");

            // Acting employee excluded
            $this->assertNotContains("member:{$f['employeeA']->id}", $pairs);

            // Unassigned Senior Survey Man (on Project B) excluded
            $this->assertNotContains("member:{$f['ssmB']->id}", $pairs);

            // Cross-company users excluded
            $this->assertNotContains("superadmin:{$f['saB']->id}", $pairs);
            $this->assertNotContains("member:{$f['adminB']->id}", $pairs);
            $this->assertNotContains("member:{$f['ssmOtherCompany']->id}", $pairs);
        }
    }

    public function test_sole_company_senior_survey_man_fallback_receives_notifications_without_explicit_project_row(): void
    {
        $company = Company::create(['name' => 'Solo SSM Corp']);
        $sa = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'name' => 'Solo SuperAdmin',
            'status' => 1,
        ]);
        $roleSenior = ConstructionRole::create([
            'company_id' => $company->id,
            'name' => 'Senior Survey Men',
            'slug' => 'senior_survey_men',
            'status' => 'active',
        ]);
        $soleSsm = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Sole Senior Survey',
            'status' => 1,
        ]);
        MemberRoleAssignment::create([
            'member_id' => $soleSsm->id,
            'role_id' => $roleSenior->id,
            'project_id' => null,
            'status' => 1,
        ]);
        $employee = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $sa->id,
            'name' => 'Field Employee',
            'status' => 1,
        ]);
        $project = Project::create([
            'company_id' => $company->id,
            'created_by_type' => SuperAdmin::class,
            'created_by_id' => $sa->id,
            'name' => 'Solo Project',
        ]);
        $task = Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $project->id,
            'title' => 'Contour Survey',
            'status' => 'pending',
        ]);

        $coordinator = app(SurveyNotificationCoordinator::class);
        $coordinator->notifyTaskStarted($task, $project, $employee);
        $coordinator->notifyTeamReachedSite($project, $employee);
        $coordinator->notifyTaskCompletedOrIncomplete($task, 'completed', null, $project, $employee);

        foreach (['task_started', 'team_reached_site', 'task_completed'] as $eventKey) {
            $pairs = Notification::where('project_id', $project->id)
                ->where('event_key', $eventKey)
                ->get()
                ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
                ->sort()
                ->values()
                ->all();

            $expected = collect([
                "member:{$soleSsm->id}",
                "superadmin:{$sa->id}",
            ])->sort()->values()->all();

            $this->assertSame($expected, $pairs, "Expected sole SSM + SuperAdmin for {$eventKey}.");
        }
    }

    public function test_task_incomplete_remains_scoped_to_supervisors_only(): void
    {
        $f = $this->seedTwoCompanyFixture();
        $coordinator = app(SurveyNotificationCoordinator::class);

        $coordinator->notifyTaskCompletedOrIncomplete($f['taskA'], 'incomplete', 'Heavy rain', $f['projectA'], $f['employeeA']);

        $pairs = Notification::where('project_id', $f['projectA']->id)
            ->where('event_key', 'task_incomplete')
            ->get()
            ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
            ->sort()
            ->values()
            ->all();

        $expected = collect([
            "member:{$f['projectAdminA']->id}",
            "member:{$f['supervisorA']->id}",
        ])->sort()->values()->all();

        $this->assertSame($expected, $pairs);
    }

    public function test_tracking_started_gps_and_daily_photo_document_events_notify_all_oversight_roles(): void
    {
        $f = $this->seedTwoCompanyFixture();

        // Configure geofence coordinates on Project A and create active visit for employeeA
        $f['projectA']->forceFill([
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'geofence_radius_meters' => 250,
        ])->save();

        Employee::create(['uuid' => (string) Str::uuid(), 'member_id' => $f['employeeA']->id]);
        SurveyVisit::create([
            'project_id' => $f['projectA']->id,
            'checked_in_by_member_id' => $f['employeeA']->id,
            'check_in_at' => now()->subMinutes(30),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        // 1. tracking_started via LocationTelemetryController
        Sanctum::actingAs($f['employeeA']);
        $this->postJson('/api/member/location/tracking', [
            'status' => 'started',
            'project_id' => $f['projectA']->id,
        ])->assertOk();

        // 2. reached_assigned_site & outside_assigned_location via GpsEvaluationService
        $gps = app(GpsEvaluationService::class);
        $insidePing = EmployeeLocation::create([
            'member_id' => $f['employeeA']->id,
            'latitude' => 26.9124,
            'longitude' => 75.7873,
            'accuracy' => 10,
            'captured_at' => now()->subMinute(),
        ]);
        $gps->evaluateLocationPing($f['employeeA'], $insidePing);

        $outsidePing = EmployeeLocation::create([
            'member_id' => $f['employeeA']->id,
            'latitude' => 26.9800,
            'longitude' => 75.8500,
            'accuracy' => 10,
            'captured_at' => now(),
        ]);
        $gps->evaluateLocationPing($f['employeeA'], $outsidePing);

        // 3. daily_work_started, new_site_photos_uploaded, new_document_uploaded, photo_document_upload_failed
        $coordinator = app(SurveyNotificationCoordinator::class);
        $coordinator->notifyDailyWorkStarted($f['projectA'], $f['employeeA'], 1);
        $coordinator->notifySitePhotosUploaded($f['projectA'], 3, $f['employeeA']);

        $document = ConstructionDocument::create([
            'company_id' => $f['companyA']->id,
            'project_id' => $f['projectA']->id,
            'original_name' => 'site-plan.pdf',
            'file_name' => 'site-plan.pdf',
            'uploaded_by_type' => Member::class,
            'uploaded_by_id' => $f['employeeA']->id,
        ]);
        $coordinator->notifyNewDocumentUploaded($document);
        $coordinator->notifyUploadFailed($f['employeeA'], $f['projectA'], 'Network timeout', 'photo.jpg');

        $expectedOversight = collect([
            "member:{$f['projectAdminA']->id}",
            "superadmin:{$f['saA']->id}",
            "member:{$f['ssmA']->id}",
            "member:{$f['supervisorA']->id}",
        ])->sort()->values()->all();

        foreach ([
            'tracking_started',
            'reached_assigned_site',
            'outside_assigned_location',
            'daily_work_started',
            'new_site_photos_uploaded',
            'new_document_uploaded',
        ] as $eventKey) {
            $pairs = Notification::where('project_id', $f['projectA']->id)
                ->where('event_key', $eventKey)
                ->get()
                ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
                ->sort()
                ->values()
                ->all();

            $this->assertSame($expectedOversight, $pairs, "Unexpected recipient set for {$eventKey}.");
            $this->assertNotContains("member:{$f['employeeA']->id}", $pairs);
            $this->assertNotContains("member:{$f['ssmB']->id}", $pairs);
            $this->assertNotContains("superadmin:{$f['saB']->id}", $pairs);
            $this->assertNotContains("member:{$f['adminB']->id}", $pairs);
            $this->assertNotContains("member:{$f['ssmOtherCompany']->id}", $pairs);
        }

        // photo_document_upload_failed notifies uploader + all 4 oversight recipients
        $expectedWithUploader = collect($expectedOversight)
            ->push("member:{$f['employeeA']->id}")
            ->sort()
            ->values()
            ->all();

        $uploadFailedPairs = Notification::where('project_id', $f['projectA']->id)
            ->where('event_key', 'photo_document_upload_failed')
            ->get()
            ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expectedWithUploader, $uploadFailedPairs);
        $this->assertNotContains("member:{$f['ssmB']->id}", $uploadFailedPairs);
        $this->assertNotContains("superadmin:{$f['saB']->id}", $uploadFailedPairs);
    }

    public function test_driver_trip_and_project_events_notify_all_oversight_roles(): void
    {
        $f = $this->seedTwoCompanyFixture();

        $driver = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $f['saA']->id,
            'name' => 'Alpha Driver',
            'email' => 'driver@alpha.test',
            'status' => 1,
        ]);

        $cv = ConstructionVehicle::create([
            'project_id' => $f['projectA']->id,
            'vehicle_code' => 'VHC-01',
            'registration_number' => 'RJ14AB1234',
        ]);
        $assignment = VehicleAssignment::create([
            'project_id' => $f['projectA']->id,
            'vehicle_id' => $cv->id,
            'driver_member_id' => $driver->id,
            'assigned_from' => now(),
            'status' => 'active',
        ]);

        $fleet = app(FleetAndTeamNotificationCoordinator::class);
        $fleet->notifyVehicleAndDriverAssigned($assignment, true, false, $f['employeeA']);
        $fleet->notifyTripStatus($f['projectA'], $driver, 'started');
        $fleet->notifyTripStatus($f['projectA'], $driver, 'completed');

        $f['projectA']->forceFill([
            'start_date' => now()->addDay()->toDateString(),
            'status' => 'draft',
        ])->save();

        app(ScheduledNotificationEvaluator::class)->evaluateAll(now());
        app(LifecycleAndSystemNotificationCoordinator::class)
            ->notifyProjectStatusLifecycle($f['projectA'], 'draft', 'active', $f['employeeA']);

        $expectedOversight = collect([
            "member:{$f['projectAdminA']->id}",
            "superadmin:{$f['saA']->id}",
            "member:{$f['ssmA']->id}",
            "member:{$f['supervisorA']->id}",
        ])->sort()->values()->all();

        // driver_assigned: Driver + all 4 oversight recipients
        $expectedDriverAssigned = collect($expectedOversight)
            ->push("member:{$driver->id}")
            ->sort()
            ->values()
            ->all();
        $driverAssignedPairs = Notification::where('project_id', $f['projectA']->id)
            ->where('event_key', 'driver_assigned')
            ->get()
            ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
            ->sort()
            ->values()
            ->all();
        $this->assertSame($expectedDriverAssigned, $driverAssignedPairs);
        $this->assertNotContains("member:{$f['ssmB']->id}", $driverAssignedPairs);
        $this->assertNotContains("superadmin:{$f['saB']->id}", $driverAssignedPairs);

        // trip_started & trip_completed: all 4 oversight recipients (driver actor excluded)
        foreach (['trip_started', 'trip_completed'] as $eventKey) {
            $pairs = Notification::where('project_id', $f['projectA']->id)
                ->where('event_key', $eventKey)
                ->get()
                ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
                ->sort()
                ->values()
                ->all();

            $this->assertSame($expectedOversight, $pairs, "Unexpected recipient set for {$eventKey}.");
            $this->assertNotContains("member:{$driver->id}", $pairs);
            $this->assertNotContains("member:{$f['ssmB']->id}", $pairs);
            $this->assertNotContains("superadmin:{$f['saB']->id}", $pairs);
        }

        // project_starting_soon: Assigned team (including employeeA) + all 4 oversight recipients
        $expectedWithTeam = collect($expectedOversight)
            ->push("member:{$f['employeeA']->id}")
            ->sort()
            ->values()
            ->all();
        $startingSoonPairs = Notification::where('project_id', $f['projectA']->id)
            ->where('event_key', 'project_starting_soon')
            ->get()
            ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
            ->sort()
            ->values()
            ->all();
        $this->assertSame($expectedWithTeam, $startingSoonPairs);
        $this->assertNotContains("member:{$f['ssmB']->id}", $startingSoonPairs);
        $this->assertNotContains("superadmin:{$f['saB']->id}", $startingSoonPairs);

        // project_status_changed: Relevant team (actor employeeA excluded) + all 4 oversight recipients
        $statusChangedPairs = Notification::where('project_id', $f['projectA']->id)
            ->where('event_key', 'project_status_changed')
            ->get()
            ->map(fn ($n) => "{$n->model}:{$n->listing_id}")
            ->sort()
            ->values()
            ->all();
        $this->assertSame($expectedOversight, $statusChangedPairs);
        $this->assertNotContains("member:{$f['ssmB']->id}", $statusChangedPairs);
        $this->assertNotContains("superadmin:{$f['saB']->id}", $statusChangedPairs);
    }

    public function test_seeder_updates_recipient_labels_for_all_oversight_events(): void
    {
        $catalog = NotificationEventCatalog::all();
        $expectedLabel = 'Project Admin, Super Admin, Senior Survey Men & Supervisor';

        foreach ([
            'task_started',
            'team_reached_site',
            'task_completed',
            'tracking_started',
            'reached_assigned_site',
            'outside_assigned_location',
            'daily_work_started',
            'new_site_photos_uploaded',
            'new_document_uploaded',
            'trip_started',
            'trip_completed',
        ] as $eventKey) {
            $this->assertSame($expectedLabel, $catalog[$eventKey]['recipient_label'], "Label mismatch for {$eventKey}.");
        }

        $this->assertSame(
            'Uploader, Project Admin, Super Admin, Senior Survey Men & Supervisor',
            $catalog['photo_document_upload_failed']['recipient_label']
        );
        $this->assertSame(
            'Driver, Project Admin, Super Admin, Senior Survey Men & Supervisor',
            $catalog['driver_assigned']['recipient_label']
        );
        $this->assertSame(
            'Assigned team, Project Admin, Super Admin, Senior Survey Men & Supervisor',
            $catalog['project_starting_soon']['recipient_label']
        );
        $this->assertSame(
            'Relevant team, Project Admin, Super Admin, Senior Survey Men & Supervisor',
            $catalog['project_status_changed']['recipient_label']
        );
    }
}
