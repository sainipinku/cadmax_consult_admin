<?php

namespace Tests\Unit\Construction;

use App\Http\Controllers\Member\ConstructionController;
use App\Models\Member;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

class AdminSeniorSurveyTaskVisibilityUnitTest extends TestCase
{
    public function test_match_drafting_job_and_pending_cad_approval_never_cross_match_same_draftsman(): void
    {
        $nodeScript = <<<'JS'
import assert from "node:assert/strict";
import {
    matchDraftingJobForTask,
    isTaskAssignedPendingCadApproval,
} from "./resources/js/lib/taskMerge.js";

const project = {
    id: 13,
    drafting_jobs: [
        {
            id: 101,
            assigned_to_member_id: 50,
            assigned_to: { id: 50, name: "Abhishek Tiwari" },
            survey_submission_id: 201,
            survey_submission: { id: 201, task_id: 31, execution_task_id: 31 },
            status: "approved",
            drawing_revisions: [
                {
                    id: 301,
                    revision_no: 1,
                    drawing_no: "DWG-TSK-00031",
                    status: "approved",
                    approvals: [{ id: 401, drawing_revision_id: 301, decision: "approved" }],
                },
            ],
        },
        {
            id: 102,
            assigned_to_member_id: 50,
            assigned_to: { id: 50, name: "Abhishek Tiwari" },
            survey_submission_id: 202,
            survey_submission: { id: 202, task_id: 34, execution_task_id: 34 },
            status: "submitted",
            drawing_revisions: [
                {
                    id: 302,
                    revision_no: 1,
                    drawing_no: "DWG-TSK-00034",
                    status: "submitted",
                    approvals: [
                        {
                            id: 402,
                            drawing_revision_id: 302,
                            decision: "pending",
                            assigned_to_type: "App\\Models\\Member",
                            assigned_to_id: 77,
                            assigned_to: { id: 77, name: "vikas saini" },
                        },
                    ],
                },
            ],
        },
    ],
    drawing_approvals: [],
};

const task31 = {
    id: 31,
    task_code: "TSK-00031",
    status: "in_progress",
    assignees: [{ member_id: 50, assignment_role: "draft_person", status: "active" }],
};

const task33Unrelated = {
    id: 33,
    task_code: "TSK-00033",
    status: "completed",
    assignees: [{ member_id: 50, assignment_role: "draft_person", status: "active" }],
};

const task34Pending = {
    id: 34,
    task_code: "TSK-00034",
    status: "in_progress",
    assignees: [{ member_id: 50, assignment_role: "draft_person", status: "active" }],
};

const authVikas = {
    guard: "admin",
    user: { id: 77, name: "vikas saini" },
};

// 1. TSK-00031 matches ONLY job 101 (approved)
const match31 = matchDraftingJobForTask(task31, project);
assert.equal(match31?.id, 101);
const pending31 = isTaskAssignedPendingCadApproval(task31, project, [], authVikas);
assert.equal(pending31.isAssignedToCurrentUser, false);

// 2. TSK-00033 has no linked drafting job — must NOT cross-match job 101 or 102
const match33 = matchDraftingJobForTask(task33Unrelated, project);
assert.equal(match33, null);
const pending33 = isTaskAssignedPendingCadApproval(task33Unrelated, project, [], authVikas);
assert.equal(pending33.isAssignedToCurrentUser, false);

// 3. TSK-00034 matches ONLY job 102 (pending assigned to vikas saini)
const match34 = matchDraftingJobForTask(task34Pending, project);
assert.equal(match34?.id, 102);
const pending34 = isTaskAssignedPendingCadApproval(task34Pending, project, [], authVikas);
assert.equal(pending34.isAssignedToCurrentUser, true);
assert.equal(pending34.pendingApproval?.id, 402);

// 4. Priority 3 drawing_no match works even without survey_submission linkage
const projectDrawingNoOnly = {
    drafting_jobs: [
        {
            id: 501,
            assigned_to_member_id: 50,
            status: "submitted",
            drawing_revisions: [
                { id: 601, revision_no: 1, drawing_no: "DWG-TSK-00034", status: "submitted", approvals: [] },
            ],
        },
        {
            id: 502,
            assigned_to_member_id: 50,
            status: "approved",
            drawing_revisions: [
                { id: 602, revision_no: 1, drawing_no: "DWG-TSK-00099", status: "approved", approvals: [] },
            ],
        },
    ],
};
assert.equal(matchDraftingJobForTask(task34Pending, projectDrawingNoOnly)?.id, 501);

console.log("DRAFTING_JOB_MATCHER_ASSERTIONS_PASSED");
JS;

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open('node --input-type=module', $descriptors, $pipes, base_path());
        $this->assertIsResource($process);

        fwrite($pipes[0], $nodeScript);
        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, "Node matcher test failed: {$stderr}\n{$stdout}");
        $this->assertStringContainsString('DRAFTING_JOB_MATCHER_ASSERTIONS_PASSED', $stdout);
    }

    public function test_superadmin_and_admin_project_show_share_consistent_visibility_and_cad_approval_helpers(): void
    {
        $superShow = file_get_contents(resource_path('js/Pages/SuperAdmin/Construction/Projects/Show.jsx'));
        $adminShow = file_get_contents(resource_path('js/Pages/Admin/Construction/Projects/Show.jsx'));

        $this->assertStringContainsString('matchDraftingJobForTask', $superShow);
        $this->assertStringContainsString('isTaskAssignedPendingCadApproval', $superShow);
        $this->assertStringContainsString('hasConstructionPermission', $superShow);
        $this->assertStringContainsString('isAdminActiveRole', $superShow);
        $this->assertStringContainsString('const isEmployeeView = !isAdminUser &&', $superShow);
        $this->assertStringContainsString('seniorsurveymen', $superShow);
        $this->assertStringContainsString('Review CAD', $superShow);

        $this->assertStringContainsString('isTaskAssignedPendingCadApproval', $adminShow);
        $this->assertStringContainsString('hasConstructionPermission', $adminShow);
        $this->assertStringContainsString('Draft Person:', $adminShow);
        $this->assertStringContainsString('et-task-progress-fill', $adminShow);
    }

    public function test_member_controller_scopes_all_tasks_for_admin_and_senior_survey_men_and_includes_pending_approvals(): void
    {
        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->nullable();
            $table->string('slug')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_execution_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('supervisor_member_id')->nullable();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('construction_execution_task_assignees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('execution_task_id');
            $table->unsignedBigInteger('member_id');
            $table->string('assignment_role')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('assigned_supervisor_member_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('title');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('assigned_to');
            $table->string('assignment_role')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('construction_drafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('survey_submission_id')->nullable();
            $table->unsignedBigInteger('assigned_to_member_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_drawing_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('drafting_job_id');
            $table->timestamps();
        });

        Schema::create('construction_drawing_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('drawing_revision_id');
            $table->string('decision')->default('pending');
            $table->string('assigned_to_type')->nullable();
            $table->unsignedBigInteger('assigned_to_id')->nullable();
            $table->timestamps();
        });

        Schema::create('construction_survey_submissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('survey_visit_id')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->unsignedBigInteger('execution_task_id')->nullable();
            $table->timestamps();
        });

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'slug' => 'approver-1',
            'name' => 'Vikas Saini',
            'email' => 'vikas@example.com',
            'status' => 1,
        ]);

        $t1 = DB::table('construction_execution_tasks')->insertGetId(['project_id' => 1, 'title' => 'Unassigned Task']);
        $t2 = DB::table('construction_execution_tasks')->insertGetId(['project_id' => 1, 'title' => 'CAD Approval Task']);

        $ut1 = DB::table('tasks')->insertGetId(['project_id' => 1, 'title' => 'Unassigned Unified']);
        $ut2 = DB::table('tasks')->insertGetId(['project_id' => 1, 'title' => 'CAD Approval Unified']);

        $subId = DB::table('construction_survey_submissions')->insertGetId([
            'task_id' => $ut2,
            'execution_task_id' => $t2,
        ]);
        $jobId = DB::table('construction_drafting_jobs')->insertGetId([
            'project_id' => 1,
            'survey_submission_id' => $subId,
            'assigned_to_member_id' => 999,
        ]);
        $revId = DB::table('construction_drawing_revisions')->insertGetId(['drafting_job_id' => $jobId]);
        DB::table('construction_drawing_approvals')->insert([
            'drawing_revision_id' => $revId,
            'decision' => 'pending',
            'assigned_to_type' => Member::class,
            'assigned_to_id' => $member->id,
        ]);

        $controller = new ConstructionController();
        $scopeExec = new ReflectionMethod($controller, 'scopeExecutionTasksForRole');
        $scopeExec->setAccessible(true);
        $scopeUnified = new ReflectionMethod($controller, 'scopeUnifiedTasksForRole');
        $scopeUnified->setAccessible(true);

        // Admin and senior_survey_men see ALL tasks
        foreach (['admin', 'project_admin', 'senior_survey_men'] as $role) {
            $execIds = $scopeExec->invoke($controller, \App\Models\ExecutionTask::query(), $member, $role)->pluck('id')->all();
            $this->assertEqualsCanonicalizing([$t1, $t2], $execIds, "Exec tasks must be unscoped for {$role}");

            $uniIds = $scopeUnified->invoke($controller, \App\Models\Task::query(), $member, $role)->pluck('id')->all();
            $this->assertEqualsCanonicalizing([$ut1, $ut2], $uniIds, "Unified tasks must be unscoped for {$role}");
        }

        // Non-admin assigned CAD approver sees their pending approval task
        $approverExecIds = $scopeExec->invoke($controller, \App\Models\ExecutionTask::query(), $member, 'review_approver')->pluck('id')->all();
        $this->assertSame([$t2], $approverExecIds);

        $approverUniIds = $scopeUnified->invoke($controller, \App\Models\Task::query(), $member, 'review_approver')->pluck('id')->all();
        $this->assertSame([$ut2], $approverUniIds);
    }
}
