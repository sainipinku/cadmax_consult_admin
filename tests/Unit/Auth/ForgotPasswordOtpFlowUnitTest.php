<?php

namespace Tests\Unit\Auth;

use App\Exceptions\WhatsAppSendException;
use App\Http\Controllers\Api\AuthController;
use App\Models\Member;
use App\Services\WhatsAppOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class ForgotPasswordOtpFlowUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep unit tests strictly isolated from any database connection.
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

    public function test_member_model_exposes_reset_otp_fields_and_hides_sensitive_otp_columns(): void
    {
        $member = new Member();

        $fillable = $member->getFillable();
        $casts = $member->getCasts();
        $hidden = $member->getHidden();

        $this->assertContains('reset_otp', $fillable);
        $this->assertContains('reset_otp_expires_at', $fillable);
        $this->assertContains('reset_otp_verified_at', $fillable);

        $this->assertSame('datetime', $casts['reset_otp_expires_at'] ?? null);
        $this->assertSame('datetime', $casts['reset_otp_verified_at'] ?? null);

        $this->assertContains('reset_otp', $hidden);
        $this->assertContains('otp', $hidden);
        $this->assertContains('reset_password_token', $hidden);
    }

    public function test_api_routes_and_controller_define_dynamic_whatsapp_forgot_password_otp_flow(): void
    {
        $routesCode = file_get_contents(base_path('routes/api.php'));
        $controllerCode = file_get_contents(app_path('Http/Controllers/Api/AuthController.php'));

        $this->assertStringContainsString("'/forgot-password'", $routesCode);
        $this->assertStringContainsString("'/forgot-password/resend-otp'", $routesCode);
        $this->assertStringContainsString("'/forgot-password/verify-otp'", $routesCode);
        $this->assertStringContainsString("'/reset-password'", $routesCode);

        $this->assertStringContainsString('function forgotPassword', $controllerCode);
        $this->assertStringContainsString('function resendResetOtp', $controllerCode);
        $this->assertStringContainsString('function verifyResetOtp', $controllerCode);
        $this->assertStringContainsString('function resetPassword', $controllerCode);

        $resetMethodPos = strpos($controllerCode, 'private function sendResetOtpResponse');
        $this->assertNotFalse($resetMethodPos);
        $resetMethodBody = substr($controllerCode, $resetMethodPos, 2200);

        $this->assertStringContainsString('WhatsAppOtpService', $resetMethodBody);
        $this->assertStringContainsString('addMinutes(5)', $resetMethodBody);
        $this->assertStringNotContainsString("'123456'", $resetMethodBody);
        $this->assertStringNotContainsString("\$payload['otp']", $resetMethodBody);
    }

    public function test_forgot_password_dispatch_clears_reset_otp_and_logs_without_secrets_on_whatsapp_failure(): void
    {
        $member = new class extends Member
        {
            protected $dateFormat = 'Y-m-d H:i:s';

            public function save(array $options = []): bool
            {
                return true;
            }
        };

        $member->exists = false;
        $member->forceFill([
            'id' => 77,
            'uuid' => '33333333-3333-3333-3333-333333333333',
            'name' => 'Reset Test Member',
            'phone' => '9876543210',
            'reset_otp' => '492817',
            'reset_otp_expires_at' => now()->addMinutes(5),
        ]);

        $service = Mockery::mock(WhatsAppOtpService::class);
        $service->shouldReceive('sendOtp')
            ->once()
            ->with('919876543210', '492817')
            ->andThrow(new WhatsAppSendException(
                131030,
                400,
                'TraceResetFail',
                '(#131030) Recipient phone number not in allowed list',
                null,
                'Recipient phone number not in allowed list',
                'Sandbox allowed list restriction.'
            ));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'auth.forgot_password.whatsapp_failed'
                    && ($context['member_id'] ?? null) === 77
                    && ($context['phone_masked'] ?? null) === '91******3210'
                    && ($context['meta_code'] ?? null) === 131030
                    && ($context['reason'] ?? null) === 'Sandbox allowed list restriction.'
                    && is_string($serialized)
                    && ! str_contains($serialized, '492817')
                    && ! str_contains($serialized, '9876543210');
            });

        $controller = new class extends AuthController
        {
            public function callForgotDispatch(
                Member $member,
                string $whatsappPhone,
                string $otp,
                WhatsAppOtpService $whatsAppOtpService
            ): ?JsonResponse {
                return $this->dispatchOtpViaWhatsApp(
                    $member,
                    $whatsappPhone,
                    $otp,
                    $whatsAppOtpService,
                    'auth.forgot_password',
                    [
                        'reset_otp' => null,
                        'reset_otp_expires_at' => null,
                    ]
                );
            }
        };

        $response = $controller->callForgotDispatch($member, '919876543210', '492817', $service);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(502, $response->getStatusCode());
        $this->assertSame([
            'success' => false,
            'message' => 'Unable to send OTP via WhatsApp right now. Please try again later.',
        ], $response->getData(true));
        $this->assertNull($member->reset_otp);
        $this->assertNull($member->reset_otp_expires_at);
    }

    public function test_reset_lookup_candidate_falls_back_to_phone_or_email_when_identifier_is_empty_or_placeholder(): void
    {
        $controller = new class extends AuthController
        {
            public function callExtractLookup(array $validated): string
            {
                return $this->extractResetLookupCandidate($validated);
            }
        };

        $this->assertSame('9680348264', $controller->callExtractLookup([
            'identifier' => 'number',
            'email' => null,
            'phone' => '9680348264',
        ]));

        $this->assertSame('9680348264', $controller->callExtractLookup([
            'identifier' => '   ',
            'email' => null,
            'phone' => '9680348264',
        ]));

        $this->assertSame('member@example.com', $controller->callExtractLookup([
            'identifier' => 'string',
            'email' => 'member@example.com',
            'phone' => null,
        ]));

        $this->assertSame('john_doe', $controller->callExtractLookup([
            'identifier' => 'john_doe',
            'email' => null,
            'phone' => null,
        ]));
    }
}
