<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionDocument;
use App\Models\ConstructionRole;
use App\Models\DailyProgressReport;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveySubmission;
use App\Models\SurveyVisit;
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

class Step6CategoryDENotificationsTest extends TestCase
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

        Schema::create('construction_daily_progress_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('execution_task_id')->nullable();
            $table->date('report_date')->nullable();
            $table->unsignedBigInteger('submitted_by_member_id')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->text('summary')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('status')->default('submitted');
            $table->timestamps();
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
        });

        Schema::create('construction_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id');
            $table->date('attendance_date')->nullable();
            $table->timestamp('check_out_at')->nullable();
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
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_category_d_and_e_events_fire_across_observers_endpoints_and_cutoffs(): void
    {
        $company = Company::create(['name' => 'Survey Docs Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'SA']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup', 'status' => 1, 'roles' => ['manager']]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv', 'status' => 1, 'roles' => ['surveyor']]);

        $projectA = Project::create(['company_id' => $company->id, 'name' => 'Canal Survey', 'status' => 'active']);
        $projectB = Project::create(['company_id' => $company->id, 'name' => 'Idle Site', 'status' => 'active']);

        ProjectTeamMember::create(['project_id' => $projectA->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $projectA->id, 'member_id' => $surveyor->id, 'role_id' => $surveyorRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $projectB->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);

        $coord = app(SurveyNotificationCoordinator::class);

        // 1. Daily work started + multi-day work continued
        $coord->notifyDailyWorkStarted($projectA, $surveyor, 2);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'daily_work_started')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'multi_day_work_continued')->exists());

        // 2. DailyProgressReportObserver: created -> daily_update_submitted, updated -> approved/rejected/correction_requested/resubmitted
        $dpr = DailyProgressReport::create([
            'project_id' => $projectA->id,
            'report_date' => now('Asia/Kolkata')->subDay()->toDateString(),
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now()->subDay(),
            'status' => 'submitted',
        ]);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'daily_update_submitted')->exists());

        $dpr->update(['status' => 'correction_requested', 'review_notes' => 'Add chainage points']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'correction_requested')->exists());

        $dpr->update(['status' => 'resubmitted']);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'correction_resubmitted')->exists());

        $dpr->update(['status' => 'approved']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'daily_report_approved')->exists());

        $dpr2 = DailyProgressReport::create([
            'project_id' => $projectA->id,
            'report_date' => now('Asia/Kolkata')->subDays(2)->toDateString(),
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now()->subDays(2),
            'status' => 'submitted',
        ]);
        $dpr2->update(['status' => 'rejected']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'daily_report_rejected')->exists());

        // 3. Category E: document uploaded, upload failed, required photos missing, field docs, document reviewed/correction
        $doc = ConstructionDocument::create([
            'company_id' => $company->id,
            'project_id' => $projectA->id,
            'original_name' => 'topo-map.pdf',
            'file_name' => 'topo-map.pdf',
            'uploaded_by_type' => Member::class,
            'uploaded_by_id' => $surveyor->id,
        ]);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'new_document_uploaded')->exists());

        $coord->notifyRequiredPhotosMissing($surveyor, $projectA);
        $coord->notifyFieldDocumentationSubmitted($projectA, $surveyor);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'required_photos_missing')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'field_documentation_submitted')->exists());

        Sanctum::actingAs($surveyor);
        $this->postJson('/api/member/uploads/failure', [
            'project_id' => $projectA->id,
            'file_name' => 'site-photo-1.jpg',
            'reason' => 'Timeout',
        ])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'photo_document_upload_failed')->exists());

        Sanctum::actingAs($supervisor);
        $this->postJson("/api/construction/documents/{$doc->id}/review", [
            'decision' => 'correction_required',
            'notes' => 'Re-scan page 2',
        ])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'document_correction_required')->exists());

        $this->postJson("/api/construction/documents/{$doc->id}/review", [
            'decision' => 'reviewed',
        ])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'document_reviewed')->exists());

        // 4. Scheduled cutoff breaches: projectA has visit today without report -> daily_report_overdue; projectB has zero activity -> no_daily_work_record
        SurveyVisit::create([
            'project_id' => $projectA->id,
            'checked_in_by_member_id' => $surveyor->id,
            'check_in_at' => Carbon::now('Asia/Kolkata')->setTime(9, 30, 0)->setTimezone('UTC'),
            'status' => SurveyVisit::STATUS_IN_PROGRESS,
        ]);

        $afterCutoffUtc = Carbon::now('Asia/Kolkata')->setTime(19, 30, 0)->setTimezone('UTC');
        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll($afterCutoffUtc);

        $this->assertGreaterThan(0, $summary['daily_report_overdue']);
        $this->assertGreaterThan(0, $summary['no_daily_work_record']);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'daily_report_overdue')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'no_daily_work_record')->exists());
    }
}
