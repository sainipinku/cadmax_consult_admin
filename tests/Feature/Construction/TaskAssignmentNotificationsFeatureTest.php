<?php

namespace Tests\Feature\Construction;

use App\Models\Company;
use App\Models\ExecutionPlan;
use App\Models\ExecutionTask;
use App\Models\FcmToken;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Project;
use App\Models\ProjectTeamMember;
use App\Models\SuperAdmin;
use App\Models\Task;
use App\Services\Construction\ConstructionExecutionService;
use App\Services\Construction\SurveyorToDraftsmanAssignmentService;
use App\Services\Construction\TaskManagementService;
use App\Services\FirebaseNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class TaskAssignmentNotificationsFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function seedContext(): array
    {
        $suffix = Str::lower(Str::random(6));

        $company = Company::create([
            'name' => "Notif Co {$suffix}",
            'status' => 'active',
        ]);

        $superAdmin = SuperAdmin::create([
            'uuid' => (string) Str::uuid(),
            'company_id' => $company->id,
            'roles' => json_encode(['super_admin']),
            'name' => "SA {$suffix}",
            'email' => "sa-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'whatsapp_phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('password123'),
        ]);

        $member = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'name' => "Field Member {$suffix}",
            'username' => "field_{$suffix}",
            'slug' => "field-{$suffix}",
            'email' => "field-{$suffix}@example.com",
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => ['surveyor'],
        ]);

        FcmToken::create([
            'user_id' => $member->id,
            'guard' => 'member',
            'device_id' => 'dev-1',
            'token' => 'fcm-member-token-1',
        ]);

        $project = Project::create([
            'company_id' => $company->id,
            'project_code' => 'PRJ-' . strtoupper($suffix),
            'name' => "Highway {$suffix}",
            'status' => 'active',
        ]);

        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $member->id,
            'role' => 'surveyor',
            'status' => 'active',
        ]);

        $plan = ExecutionPlan::create([
            'project_id' => $project->id,
            'plan_code' => 'EP-' . strtoupper($suffix),
            'title' => 'Main Plan',
            'status' => 'approved',
        ]);

        return compact('company', 'superAdmin', 'member', 'project', 'plan');
    }

    public function test_replace_assignments_and_execution_assign_notify_only_new_assignees(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $member, 'project' => $project, 'plan' => $plan] = $this->seedContext();

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldReceive('sendToMember')
            ->twice()
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebase);

        // 1) TaskManagementService::replaceAssignments notifies once on add, not on keep
        $task = Task::create([
            'uuid' => (string) Str::uuid(),
            'task_code' => 'TSK-1001',
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'title' => 'Stakeout Alignment',
            'status' => 'pending',
            'priority' => 'high',
        ]);

        $taskService = app(TaskManagementService::class);
        $taskService->replaceAssignments($task, [['member_id' => $member->id, 'is_primary' => true]], $superAdmin);
        $taskService->replaceAssignments($task, [['member_id' => $member->id, 'is_primary' => true]], $superAdmin);

        $this->assertSame(1, Notification::where('model', 'member')->where('listing_id', $member->id)->count());

        // 2) ConstructionExecutionService::assignTask notifies once for new assignment, not on repeat update
        $execService = app(ConstructionExecutionService::class);
        $execTask = $execService->createTask($project, [
            'execution_plan_id' => $plan->id,
            'title' => 'Excavation Line',
            'priority' => 'medium',
            'assignee_member_ids' => [$member->id],
        ], $superAdmin);

        $execService->updateTask($execTask, [
            'title' => 'Excavation Line Revised',
            'priority' => 'high',
            'assignee_member_ids' => [$member->id],
        ], $superAdmin);

        $this->assertSame(2, Notification::where('model', 'member')->where('listing_id', $member->id)->count());
    }

    public function test_transfer_task_creates_single_notification_even_when_mirror_pair_exists(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $member, 'project' => $project, 'plan' => $plan] = $this->seedContext();

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldReceive('sendToMember')
            ->once()
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebase);

        $legacy = ExecutionTask::create([
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'task_code' => 'EXT-777',
            'title' => 'Topography Survey',
            'priority' => 'medium',
            'status' => 'planned',
        ]);

        Task::create([
            'id' => $legacy->id,
            'uuid' => (string) Str::uuid(),
            'task_code' => 'EXT-777',
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'title' => 'Topography Survey',
            'priority' => 'medium',
            'status' => 'pending',
        ]);

        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.transfer', [$project->id, $legacy->id]), [
                'member_id' => $member->id,
                'assignment_role' => 'surveyor',
            ])
            ->assertRedirect();

        $this->assertSame(1, Notification::where('model', 'member')->where('listing_id', $member->id)->count());
    }

    public function test_unassign_task_works_without_crash_and_reassigning_revoked_member_notifies_again(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $member, 'project' => $project, 'plan' => $plan] = $this->seedContext();

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldReceive('sendToMember')
            ->twice()
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebase);

        $legacy = ExecutionTask::create([
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'task_code' => 'EXT-888',
            'title' => 'Utility Marking',
            'priority' => 'medium',
            'status' => 'planned',
        ]);

        $unified = Task::create([
            'id' => $legacy->id,
            'uuid' => (string) Str::uuid(),
            'task_code' => 'EXT-888',
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'title' => 'Utility Marking',
            'priority' => 'medium',
            'status' => 'pending',
        ]);

        // 1. Assign via transferTask -> creates notification #1
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.transfer', [$project->id, $legacy->id]), [
                'member_id' => $member->id,
                'assignment_role' => 'surveyor',
            ])
            ->assertRedirect();

        // 2. Unassign -> succeeds cleanly without crashing or adding a notification
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.unassign', [$project->id, $legacy->id]), [
                'task_source' => 'execution',
                'legacy_task_id' => $legacy->id,
                'unified_task_id' => $unified->id,
            ])
            ->assertRedirect();

        $this->assertSame(1, Notification::where('model', 'member')->where('listing_id', $member->id)->count());

        // 3. Re-assign same member via replaceAssignments -> reactivates revoked row & sends notification #2
        app(\App\Services\Construction\TaskAssignmentNotificationService::class);
        $this->actingAs($superAdmin, 'superadmin')
            ->post(route('super.construction.projects.tasks-v2.assignments.replace', [$project->id, $unified->id]), [
                'assignments' => [
                    ['member_id' => $member->id, 'assignment_role' => 'executor', 'is_primary' => true],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(2, Notification::where('model', 'member')->where('listing_id', $member->id)->count());
    }

    public function test_member_web_notification_endpoints_isolate_member_guard_even_when_admin_logged_in(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $member] = $this->seedContext();

        $adminMember = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'name' => 'Admin Actor',
            'username' => 'admin_actor_' . Str::random(5),
            'slug' => 'admin-actor-' . Str::random(5),
            'email' => 'admin-actor-' . Str::random(5) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => [9],
        ]);

        $notif = Notification::create([
            'model' => 'member',
            'listing_id' => $member->id,
            'type' => 'task_assigned',
            'status' => 'unread',
            'data' => ['title' => 'Member Task Alert', 'project_id' => 1],
        ]);

        // Both admin and member guards authenticated simultaneously
        $this->actingAs($adminMember, 'admin')
            ->actingAs($member, 'member')
            ->getJson('/member/api/notifications/unread-count')
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 1]);

        $this->actingAs($adminMember, 'admin')
            ->actingAs($member, 'member')
            ->patchJson("/member/api/notifications/{$notif->uuid}/read")
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 0]);

        $this->actingAs($adminMember, 'admin')
            ->actingAs($member, 'member')
            ->patchJson("/member/api/notifications/{$notif->uuid}/unread")
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 1]);

        $this->actingAs($adminMember, 'admin')
            ->actingAs($member, 'member')
            ->deleteJson('/member/api/notifications/delete-all')
            ->assertOk()
            ->assertJson(['success' => true, 'unread' => 0]);
    }

    public function test_surveyor_to_draftsman_assignment_notifies_draftsman_once(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $surveyor, 'project' => $project, 'plan' => $plan] = $this->seedContext();

        $draftsman = Member::create([
            'uuid' => (string) Str::uuid(),
            'created_by' => $superAdmin->id,
            'name' => 'Draftsman Member',
            'username' => 'draftsman_' . Str::random(5),
            'slug' => 'draftsman-' . Str::random(5),
            'email' => 'draftsman-' . Str::random(5) . '@example.com',
            'phone' => (string) random_int(7000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'status' => Member::STATUS_ACTIVE,
            'roles' => ['draft_person'],
        ]);

        ProjectTeamMember::create([
            'project_id' => $project->id,
            'member_id' => $draftsman->id,
            'role' => 'draft_person',
            'status' => 'active',
        ]);

        $task = ExecutionTask::create([
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'task_code' => 'EXT-900',
            'title' => 'Road Profile Survey',
            'priority' => 'medium',
            'status' => 'completed',
            'supervisor_member_id' => $surveyor->id,
        ]);

        \App\Models\ExecutionTaskAssignee::create([
            'execution_task_id' => $task->id,
            'project_id' => $project->id,
            'member_id' => $surveyor->id,
            'assignment_role' => 'surveyor',
            'status' => 'active',
        ]);

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldReceive('sendToMember')
            ->once()
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebase);

        app(SurveyorToDraftsmanAssignmentService::class)->assign(
            $project,
            'execution',
            $task->id,
            $draftsman->id,
            now()->addDays(2)->toDateString(),
            $superAdmin
        );

        $this->assertSame(1, Notification::where('model', 'member')->where('listing_id', $draftsman->id)->count());
    }

    public function test_task_assignment_sends_push_even_when_token_is_stored_only_on_members_table(): void
    {
        ['superAdmin' => $superAdmin, 'member' => $member, 'project' => $project, 'plan' => $plan] = $this->seedContext();
        $member->notify_tokens()->delete();
        $member->forceFill(['fcm_token' => 'direct-member-column-fcm-token'])->save();

        $firebase = Mockery::mock(FirebaseNotificationService::class)->makePartial();
        $firebase->shouldReceive('sendToTokens')
            ->once()
            ->withArgs(function (array $tokens): bool {
                return in_array('direct-member-column-fcm-token', $tokens, true);
            })
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);
        $this->app->instance(FirebaseNotificationService::class, $firebase);

        $task = Task::create([
            'uuid' => (string) Str::uuid(),
            'task_code' => 'TSK-2002',
            'project_id' => $project->id,
            'execution_plan_id' => $plan->id,
            'title' => 'Column Token Push Test',
            'status' => 'pending',
            'priority' => 'high',
        ]);

        app(TaskManagementService::class)->replaceAssignments(
            $task,
            [['member_id' => $member->id, 'is_primary' => true]],
            $superAdmin
        );

        $this->assertSame(1, Notification::where('model', 'member')->where('listing_id', $member->id)->count());
    }
}
