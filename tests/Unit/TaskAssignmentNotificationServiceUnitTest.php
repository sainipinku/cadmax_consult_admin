<?php

namespace Tests\Unit;

use App\Models\Member;
use App\Models\Notification;
use App\Services\Construction\TaskAssignmentNotificationService;
use App\Services\FirebaseNotificationService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class TaskAssignmentNotificationServiceUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'disabled_for_unit_test',
            'database.connections' => [],
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_notify_task_assigned_persists_notification_deduplicates_and_schedules_fcm_after_commit(): void
    {
        $member = new Member();
        $member->id = 19;
        $member->name = 'Rohan Surveyor';
        $member->status = Member::STATUS_ACTIVE;

        $actor = new Member();
        $actor->id = 1;
        $actor->name = 'Admin User';

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldReceive('sendToMember')
            ->once()
            ->withArgs(function (Member $target, string $title, string $body, array $data): bool {
                return (int) $target->id === 19
                    && str_contains($title, 'New Task Assigned')
                    && str_contains($body, 'Boundary Survey')
                    && ($data['type'] ?? null) === 'task_assigned'
                    && ($data['task_id'] ?? null) === 55
                    && ($data['project_id'] ?? null) === 12;
            })
            ->andReturn(['sent' => 1, 'failed' => 0, 'pruned' => 0]);

        $createdRecords = [];
        $service = new class($firebase, $createdRecords) extends TaskAssignmentNotificationService
        {
            /** @var array<int, array<string, mixed>> */
            private array $records;

            public function __construct(
                FirebaseNotificationService $firebase,
                array &$recordsRef
            ) {
                parent::__construct($firebase);
                $this->records = &$recordsRef;
            }

            protected function persistNotificationRecord(array $attributes): Notification
            {
                $this->records[] = $attributes;

                $notification = new Notification();
                $notification->forceFill(array_merge([
                    'id' => 700 + count($this->records),
                    'uuid' => '11111111-1111-1111-1111-11111111111' . count($this->records),
                ], $attributes));

                return $notification;
            }

            protected function runAfterCommit(callable $callback): void
            {
                $callback();
            }

            protected function dispatchPushCallback(callable $callback): void
            {
                $callback();
            }
        };

        $context = [
            'task_key' => 'project:12:code:TSK-0055',
            'task_id' => 55,
            'execution_task_id' => 55,
            'task_code' => 'TSK-0055',
            'task_title' => 'Boundary Survey',
            'project_id' => 12,
            'project_name' => 'Metro Phase 2',
            'assignment_role' => 'surveyor',
            'due_date' => '2026-12-10',
        ];

        $first = $service->notifyTaskAssigned($member, $context, $actor);
        // Second call in same cycle (mirror sync) must deduplicate
        $second = $service->notifyTaskAssigned($member, $context, $actor);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertCount(1, $createdRecords);
        $this->assertSame('member', $createdRecords[0]['model']);
        $this->assertSame(19, $createdRecords[0]['listing_id']);
        $this->assertSame('task_assigned', $createdRecords[0]['type']);
        $this->assertSame('unread', $createdRecords[0]['status']);
        $this->assertSame('Boundary Survey', $createdRecords[0]['data']['task_title']);
        $this->assertSame('Metro Phase 2', $createdRecords[0]['data']['project_name']);
        $this->assertSame('Admin User', $createdRecords[0]['data']['assigned_by_name']);
    }

    public function test_notify_task_assigned_skips_self_assignment(): void
    {
        $member = new Member();
        $member->id = 19;
        $member->name = 'Rohan Surveyor';
        $member->status = Member::STATUS_ACTIVE;

        $firebase = Mockery::mock(FirebaseNotificationService::class);
        $firebase->shouldNotReceive('sendToMember');

        $service = new TaskAssignmentNotificationService($firebase);

        $result = $service->notifyTaskAssigned($member, [
            'task_key' => 'task:99',
            'task_id' => 99,
            'task_title' => 'Self Task',
            'project_id' => 12,
        ], $member);

        $this->assertNull($result);
    }

    public function test_unassign_task_does_not_reference_transfer_notification_variables(): void
    {
        $controllerCode = file_get_contents(app_path('Http/Controllers/SuperAdmin/Construction/ProjectTaskController.php'));
        $this->assertIsString($controllerCode);

        $startPos = strpos($controllerCode, 'public function unassignTask(');
        $endPos = strpos($controllerCode, 'public function reviewSurvey(');
        $this->assertNotFalse($startPos);
        $this->assertNotFalse($endPos);

        $unassignMethod = substr($controllerCode, $startPos, $endPos - $startPos);

        $this->assertStringNotContainsString('$wasAlreadyActive', $unassignMethod);
        $this->assertStringNotContainsString('notifyTaskAssigned', $unassignMethod);
    }

    public function test_replace_assignments_reactivates_revoked_or_transferred_rows_for_notifications(): void
    {
        $serviceCode = file_get_contents(app_path('Services/Construction/TaskManagementService.php'));
        $this->assertIsString($serviceCode);

        $startPos = strpos($serviceCode, '$keep->each(function (TaskAssignment $assign)');
        $endPos = strpos($serviceCode, '$remove->each(function (TaskAssignment $assign)');
        $this->assertNotFalse($startPos);
        $this->assertNotFalse($endPos);

        $keepBlock = substr($serviceCode, $startPos, $endPos - $startPos);

        $this->assertStringContainsString('TaskAssignmentStatus::REVOKED', $keepBlock);
        $this->assertStringContainsString('is_transferred = false', $keepBlock);
        $this->assertStringContainsString('$addedAssignments[(int) $assign->assigned_to] = $assign', $keepBlock);
    }
}
