<?php

namespace Tests\Unit\Auth;

use App\Http\Controllers\Api\AuthController;
use App\Models\Member;
use App\Services\FcmTokenService;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class MobileLoginFcmFlowUnitTest extends TestCase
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

    public function test_login_accepts_mobile_app_payload_with_phone_and_normalizes_indian_mobile(): void
    {
        $authCode = file_get_contents(app_path('Http/Controllers/Api/AuthController.php'));
        $this->assertIsString($authCode);

        $loginStart = strpos($authCode, 'public function login(');
        $sendOtpStart = strpos($authCode, 'public function sendOtp(');
        $this->assertNotFalse($loginStart);
        $this->assertNotFalse($sendOtpStart);

        $loginBody = substr($authCode, $loginStart, $sendOtpStart - $loginStart);
        $this->assertStringContainsString("'phone' =>", $loginBody);
        $this->assertStringContainsString('findMemberByLookupValue(', $loginBody);

        $lookupStart = strpos($authCode, 'private function findMemberByLookupValue(');
        $this->assertNotFalse($lookupStart);
        $lookupBody = substr($authCode, $lookupStart, 600);
        $this->assertStringContainsString('IndianPhoneNormalizer::tryNormalize', $lookupBody);

        $controller = new class extends AuthController
        {
            public function callLookupCandidate(array $validated): string
            {
                return $this->extractMemberLookupCandidate($validated);
            }
        };

        $this->assertSame('9680348264', $controller->callLookupCandidate([
            'identifier' => '9680348264',
            'phone' => '9680348264',
        ]));

        $this->assertSame('9680348264', $controller->callLookupCandidate([
            'identifier' => 'number',
            'phone' => '9680348264',
        ]));
    }

    public function test_logout_without_fcm_params_clears_tokens_when_no_active_sanctum_sessions_remain(): void
    {
        $tokenQuery = Mockery::mock();
        $tokenQuery->shouldReceive('exists')->once()->andReturn(false);

        $sanctumToken = new class
        {
            public string $name = 'Mobile App';

            public function delete(): bool
            {
                return true;
            }
        };

        $member = new class extends Member
        {
            public ?object $mockTokenQuery = null;
            public ?object $mockAccessToken = null;

            public function currentAccessToken()
            {
                return $this->mockAccessToken;
            }

            public function tokens()
            {
                return $this->mockTokenQuery;
            }
        };
        $member->mockTokenQuery = $tokenQuery;
        $member->mockAccessToken = $sanctumToken;
        $member->id = 55;

        $fcmTokens = Mockery::mock(FcmTokenService::class);
        $fcmTokens->shouldReceive('removeForMember')
            ->once()
            ->with($member, null, null, true)
            ->andReturn(1);

        $request = Request::create('/api/auth/logout', 'POST');
        $request->setUserResolver(static fn () => $member);

        $controller = new class extends AuthController
        {
            protected function recordLogoutActivity(Member $member, string $tokenName, Request $request): void
            {
            }
        };

        $response = $controller->logout($request, $fcmTokens);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['success']);
    }
}
