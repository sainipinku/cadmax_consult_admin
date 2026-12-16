<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectHandover;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\SurveySubmission;
use App\Services\Construction\ConstructionHandoverService;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Step7CategoryFNotificationsTest extends TestCase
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
            $table->string('status')->default('active');
            $table->timestamps();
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

        Schema::create('construction_project_handovers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('handover_code')->nullable();
            $table->date('planned_handover_date')->nullable();
            $table->timestamp('actual_handover_at')->nullable();
            $table->timestamp('closure_date')->nullable();
            $table->string('status')->default('draft');
            $table->string('client_signatory_name')->nullable();
            $table->string('client_signatory_role')->nullable();
            $table->text('signoff_notes')->nullable();
            $table->unsignedBigInteger('final_document_id')->nullable();
            $table->string('created_by_type')->nullable();
            $table->unsignedBigInteger('created_by_id')->nullable();
            $table->string('handed_over_by_type')->nullable();
            $table->unsignedBigInteger('handed_over_by_id')->nullable();
            $table->string('closed_by_type')->nullable();
            $table->unsignedBigInteger('closed_by_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_project_handover_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('handover_id');
            $table->string('title');
            $table->string('category')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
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
        ] as $migrationFile) {
            $migration = require database_path('migrations/' . $migrationFile);
            $migration->up();
        }
    }

    public function test_category_f_review_escalation_and_project_completion_notifications(): void
    {
        $company = Company::create(['name' => 'Review Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'Owner Admin', 'email' => 'owner@review.test']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $surveyorRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Surveyor', 'slug' => 'surveyor']);

        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup', 'status' => 1]);
        $surveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Surv', 'status' => 1]);

        $project = Project::create(['company_id' => $company->id, 'name' => 'Bridge Closure', 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $surveyor->id, 'role_id' => $surveyorRole->id, 'status' => 'active']);

        // 1. New submission for review -> work approved
        $sub = SurveySubmission::create([
            'project_id' => $project->id,
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now(),
            'status' => SurveySubmission::STATUS_SUBMITTED,
        ]);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'new_submission_for_review')->exists());

        $sub->update(['status' => SurveySubmission::STATUS_APPROVED]);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'work_approved')->exists());

        // 2. Approval overdue (> 48h) escalates to Supervisor AND Admin
        SurveySubmission::create([
            'project_id' => $project->id,
            'submitted_by_member_id' => $surveyor->id,
            'submitted_at' => now()->subHours(55),
            'status' => SurveySubmission::STATUS_SUBMITTED,
        ]);
        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll(now());
        $this->assertGreaterThan(0, $summary['approval_overdue']);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'approval_overdue')->exists());
        $this->assertTrue(Notification::where('model', 'superadmin')->where('listing_id', $sa->id)->where('event_key', 'approval_overdue')->exists());

        // 3. Project completion submitted & approved via handover service
        $handoverSvc = app(ConstructionHandoverService::class);
        $handover = $handoverSvc->createHandover($project, [
            'items' => [['title' => 'Final survey CAD delivered', 'status' => 'completed']],
        ], $surveyor);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'project_completion_submitted')->exists());

        $handoverSvc->completeHandover($handover, ['client_signatory_name' => 'Client Rep'], $supervisor);
        $handoverSvc->closeProject($handover->fresh(), [], $supervisor);
        $this->assertTrue(Notification::where('listing_id', $surveyor->id)->where('event_key', 'project_completion_approved')->exists());
    }
}
