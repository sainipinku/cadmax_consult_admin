<?php

namespace Tests\Unit\Notifications;

use App\Models\Company;
use App\Models\ConstructionRole;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Services\Notifications\ScheduledNotificationEvaluator;
use App\Services\Notifications\SurveyNotificationCoordinator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Step4CategoryABNotificationsTest extends TestCase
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

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority')->default('medium');
            $table->string('status')->default('pending');
            $table->datetime('start_date')->nullable();
            $table->datetime('end_date')->nullable();
            $table->timestamp('supervisor_approved_at')->nullable();
            $table->decimal('planned_qty', 10, 3)->nullable();
            $table->string('qty_unit')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('category')->nullable();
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

    public function test_category_a_and_b_events_fire_for_updates_reassignment_pause_resume_and_completion_confirmation(): void
    {
        $company = Company::create(['name' => 'CatAB Co']);
        $sa = SuperAdmin::create(['uuid' => (string) Str::uuid(), 'company_id' => $company->id, 'name' => 'SA']);
        $managerRole = ConstructionRole::create(['company_id' => $company->id, 'name' => 'Manager', 'slug' => 'manager']);
        $supervisor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Sup 1', 'status' => 1]);
        $oldSurveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'Old Surv', 'status' => 1]);
        $newSurveyor = Member::create(['uuid' => (string) Str::uuid(), 'created_by' => $sa->id, 'name' => 'New Surv', 'status' => 1]);

        $project = Project::create(['company_id' => $company->id, 'name' => 'Ring Road Survey', 'status' => 'active']);
        ProjectTeamMember::create(['project_id' => $project->id, 'member_id' => $supervisor->id, 'role_id' => $managerRole->id, 'status' => 'active']);

        $task = Task::create([
            'uuid' => (string) Str::uuid(),
            'project_id' => $project->id,
            'title' => 'Boundary Survey',
            'priority' => 'medium',
            'status' => 'pending',
        ]);
        $assignment = TaskAssignment::create([
            'uuid' => (string) Str::uuid(),
            'task_id' => $task->id,
            'project_id' => $project->id,
            'assigned_to' => $newSurveyor->id,
            'status' => 'pending_acceptance',
        ]);
        $assignment->forceFill(['created_at' => now()->subMinutes(90)])->save();

        // 1. Task details updated & deadline/priority changed & completion confirmed & cancelled via observer
        $task->update(['description' => 'Include north boundary pegs']);
        $this->assertTrue(Notification::where('listing_id', $newSurveyor->id)->where('event_key', 'task_details_updated')->exists());

        $task->update(['priority' => 'high']);
        $this->assertTrue(Notification::where('listing_id', $newSurveyor->id)->where('event_key', 'deadline_or_priority_changed')->exists());

        $task->update(['supervisor_approved_at' => now()]);
        $this->assertTrue(Notification::where('listing_id', $newSurveyor->id)->where('event_key', 'completion_confirmed')->exists());

        // 2. Reassignment notifies old assignee, new assignee, and supervisor
        app(SurveyNotificationCoordinator::class)->notifyTaskReassigned($task, [$oldSurveyor->id], [$newSurveyor->id], $sa);
        $this->assertTrue(Notification::where('listing_id', $oldSurveyor->id)->where('event_key', 'task_reassigned')->exists());
        $this->assertTrue(Notification::where('listing_id', $newSurveyor->id)->where('event_key', 'task_reassigned')->exists());
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'task_reassigned')->exists());

        // 3. Pause and Resume endpoints
        Sanctum::actingAs($newSurveyor);
        $this->postJson("/api/tasks/{$task->id}/pause", ['reason' => 'Heavy wind'])->assertOk();
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'task_paused')->exists());

        $this->postJson("/api/tasks/{$task->id}/resume")->assertOk();
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'task_resumed')->exists());

        // 4. Task cancelled
        $task->update(['status' => 'cancelled']);
        $this->assertTrue(Notification::where('listing_id', $newSurveyor->id)->where('event_key', 'task_cancelled')->exists());

        // 5. Assignment not accepted timeout
        $summary = app(ScheduledNotificationEvaluator::class)->evaluateAll(now());
        $this->assertGreaterThan(0, $summary['assignment_not_accepted']);
        $this->assertTrue(Notification::where('listing_id', $supervisor->id)->where('event_key', 'assignment_not_accepted')->exists());
    }
}
