<?php

namespace Tests\Unit;

use App\Models\Member;
use App\Services\FirebaseNotificationService;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\MessageTarget;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Kreait\Firebase\Messaging\SendReport;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FirebaseNotificationServiceUnitTest extends TestCase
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

    public function test_send_to_tokens_builds_stringified_payload_and_prunes_dead_tokens(): void
    {
        $messaging = Mockery::mock(Messaging::class);

        $successReport = SendReport::success(
            MessageTarget::with(MessageTarget::TOKEN, 'token-valid-1'),
            ['name' => 'projects/test/messages/1']
        );
        $unknownReport = SendReport::failure(
            MessageTarget::with(MessageTarget::TOKEN, 'token-unknown-2'),
            new \Kreait\Firebase\Exception\Messaging\NotFound('Requested entity was not found.')
        );
        $invalidReport = SendReport::failure(
            MessageTarget::with(MessageTarget::TOKEN, 'token-invalid-3'),
            new \Kreait\Firebase\Exception\Messaging\InvalidMessage('Invalid registration token.')
        );

        $multicastReport = MulticastSendReport::withItems([
            $successReport,
            $unknownReport,
            $invalidReport,
        ]);

        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->withArgs(function (CloudMessage $message, array $tokens): bool {
                $serialized = $message->jsonSerialize();

                return $tokens === ['token-valid-1', 'token-unknown-2', 'token-invalid-3']
                    && ($serialized['notification']['title'] ?? null) === 'New Task Assigned'
                    && ($serialized['notification']['body'] ?? null) === 'Survey Plot A'
                    && ($serialized['data']['task_id'] ?? null) === '15'
                    && ($serialized['data']['project_id'] ?? null) === '7'
                    && ($serialized['data']['type'] ?? null) === 'task_assigned';
            })
            ->andReturn($multicastReport);

        $prunedTokens = [];
        $service = new class($messaging, $prunedTokens) extends FirebaseNotificationService
        {
            /** @var array<int, string> */
            private array $capturedPruned;

            public function __construct(
                private readonly Messaging $mockMessaging,
                array &$prunedRef
            ) {
                $this->capturedPruned = &$prunedRef;
            }

            protected function resolveMessaging(): ?Messaging
            {
                return $this->mockMessaging;
            }

            protected function pruneInvalidTokens(array $tokens): void
            {
                $this->capturedPruned = $tokens;
            }
        };

        $result = $service->sendToTokens(
            ['token-valid-1', 'token-valid-1', 'token-unknown-2', '', 'token-invalid-3'],
            'New Task Assigned',
            'Survey Plot A',
            [
                'type' => 'task_assigned',
                'task_id' => 15,
                'project_id' => 7,
                'nullable' => null,
            ]
        );

        $this->assertSame(1, $result['sent']);
        $this->assertSame(2, $result['failed']);
        $this->assertSame(['token-unknown-2', 'token-invalid-3'], $prunedTokens);
    }

    public function test_send_to_tokens_returns_zero_when_token_list_is_empty(): void
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldNotReceive('sendMulticast');

        $service = new class($messaging) extends FirebaseNotificationService
        {
            public function __construct(private readonly Messaging $mockMessaging)
            {
            }

            protected function resolveMessaging(): ?Messaging
            {
                return $this->mockMessaging;
            }
        };

        $result = $service->sendToTokens(['', '   '], 'Title', 'Body');

        $this->assertSame(['sent' => 0, 'failed' => 0, 'pruned' => 0], $result);
    }

    public function test_send_to_tokens_logs_error_and_does_not_throw_when_firebase_fails(): void
    {
        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->andThrow(new RuntimeException('Firebase connection failed'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'firebase.fcm.send_failed'
                    && ($context['error'] ?? null) === 'Firebase connection failed'
                    && is_string($serialized)
                    && ! str_contains($serialized, 'secret-fcm-token');
            });

        $service = new class($messaging) extends FirebaseNotificationService
        {
            public function __construct(private readonly Messaging $mockMessaging)
            {
            }

            protected function resolveMessaging(): ?Messaging
            {
                return $this->mockMessaging;
            }
        };

        $result = $service->sendToTokens(['secret-fcm-token'], 'Title', 'Body');

        $this->assertSame(['sent' => 0, 'failed' => 1, 'pruned' => 0], $result);
    }

    public function test_send_to_tokens_logs_partial_fcm_report_failures_without_leaking_tokens(): void
    {
        $messaging = Mockery::mock(Messaging::class);
        $mismatchReport = SendReport::failure(
            MessageTarget::with(MessageTarget::TOKEN, 'secret-device-token-abc'),
            new \Kreait\Firebase\Exception\Messaging\InvalidMessage('SenderId mismatch')
        );

        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->andReturn(MulticastSendReport::withItems([$mismatchReport]));

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'firebase.fcm.send_partial_failure'
                    && ($context['failed_count'] ?? null) === 1
                    && in_array('SenderId mismatch', $context['errors'] ?? [], true)
                    && is_string($serialized)
                    && ! str_contains($serialized, 'secret-device-token-abc');
            });

        $service = new class($messaging) extends FirebaseNotificationService
        {
            public function __construct(private readonly Messaging $mockMessaging)
            {
            }

            protected function resolveMessaging(): ?Messaging
            {
                return $this->mockMessaging;
            }

            protected function pruneInvalidTokens(array $tokens): void
            {
            }
        };

        $result = $service->sendToTokens(['secret-device-token-abc'], 'New Task Assigned', 'Task A');

        $this->assertSame(['sent' => 0, 'failed' => 1, 'pruned' => 0], $result);
    }

    public function test_send_to_member_skips_when_member_is_inactive(): void
    {
        $member = new Member();
        $member->status = Member::STATUS_PENDING;

        $service = Mockery::mock(FirebaseNotificationService::class)->makePartial();
        $service->shouldNotReceive('sendToTokens');

        $result = $service->sendToMember($member, 'Title', 'Body');

        $this->assertSame(['sent' => 0, 'failed' => 0, 'pruned' => 0], $result);
    }

    public function test_send_to_member_combines_fcm_tokens_relation_and_members_column_fcm_token(): void
    {
        $member = new Member();
        $member->forceFill([
            'id' => 12,
            'status' => Member::STATUS_ACTIVE,
            'fcm_token' => 'member-table-token',
        ]);

        $messaging = Mockery::mock(Messaging::class);
        $messaging->shouldReceive('sendMulticast')
            ->once()
            ->withArgs(function (CloudMessage $message, array $tokens): bool {
                return $tokens === ['table-device-token', 'member-table-token'];
            })
            ->andReturn(MulticastSendReport::withItems([
                SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'table-device-token'), ['name' => 'ok1']),
                SendReport::success(MessageTarget::with(MessageTarget::TOKEN, 'member-table-token'), ['name' => 'ok2']),
            ]));

        $service = new class($messaging) extends FirebaseNotificationService
        {
            public function __construct(private readonly Messaging $mockMessaging)
            {
            }

            protected function resolveMessaging(): ?Messaging
            {
                return $this->mockMessaging;
            }

            protected function fetchMemberDeviceTokens(Member $member): array
            {
                return ['table-device-token'];
            }
        };

        $result = $service->sendToMember($member, 'New Task Assigned', 'Task X');

        $this->assertSame(['sent' => 2, 'failed' => 0, 'pruned' => 0], $result);
    }
}
