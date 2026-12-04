<?php

namespace Tests\Unit\Auth;

use App\Exceptions\WhatsAppSendException;
use App\Http\Controllers\Api\AuthController;
use App\Models\Member;
use App\Services\WhatsAppOtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Mockery;
use Tests\TestCase;

class WhatsAppOtpLoggingUnitTest extends TestCase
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

    private function makeInMemoryMember(array $attributes = []): Member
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
        $member->forceFill(array_merge([
            'id' => 42,
            'uuid' => '22222222-2222-2222-2222-222222222222',
            'name' => 'OTP Test Member',
            'phone' => '7733884515',
            'otp' => '123456',
            'otp_expire' => now()->addMinutes(5),
        ], $attributes));

        return $member;
    }

    public function test_whatsapp_service_logs_error_when_config_is_missing(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'phone_number_id' => '',
            'token' => '',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'whatsapp.otp.misconfigured'
                    && ($context['missing_keys'] ?? null) === ['phone_number_id', 'token']
                    && is_string($serialized)
                    && ! str_contains($serialized, '654321');
            });

        $this->expectException(WhatsAppSendException::class);

        (new WhatsAppOtpService())->sendOtp('917733884515', '654321');
    }

    public function test_whatsapp_service_logs_error_when_meta_response_lacks_message_id(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake([
            '*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [],
            ], 200),
        ]);

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'whatsapp.otp.missing_message_id'
                    && ($context['status'] ?? null) === 200
                    && is_string($serialized)
                    && ! str_contains($serialized, '654321')
                    && ! str_contains($serialized, 'test-meta-token');
            });

        $this->expectException(WhatsAppSendException::class);

        (new WhatsAppOtpService())->sendOtp('917733884515', '654321');
    }

    public function test_auth_controller_logs_error_and_clears_otp_on_whatsapp_send_exception(): void
    {
        $member = $this->makeInMemoryMember();

        $service = Mockery::mock(WhatsAppOtpService::class);
        $service->shouldReceive('sendOtp')
            ->once()
            ->with('917733884515', '123456')
            ->andThrow(new WhatsAppSendException(
                131030,
                400,
                'TraceXYZ',
                '(#131030) Recipient phone number not in allowed list',
                null,
                'recipient not allowed',
                'Meta rejected the recipient number because it is not in the sandbox allowed list.'
            ));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'auth.send_otp.whatsapp_failed'
                    && ($context['member_id'] ?? null) === 42
                    && ($context['phone_masked'] ?? null) === '91******4515'
                    && ($context['http_status'] ?? null) === 400
                    && ($context['meta_code'] ?? null) === 131030
                    && ($context['fbtrace_id'] ?? null) === 'TraceXYZ'
                    && ($context['error'] ?? null) === '(#131030) Recipient phone number not in allowed list'
                    && ($context['error_details'] ?? null) === 'recipient not allowed'
                    && str_contains((string) ($context['reason'] ?? ''), 'allowed list')
                    && is_string($serialized)
                    && ! str_contains($serialized, '123456')
                    && ! str_contains($serialized, '7733884515');
            });

        $controller = new class extends AuthController
        {
            public function callDispatch(
                Member $member,
                string $whatsappPhone,
                string $otp,
                WhatsAppOtpService $whatsAppOtpService
            ): ?JsonResponse {
                return $this->dispatchOtpViaWhatsApp($member, $whatsappPhone, $otp, $whatsAppOtpService);
            }
        };

        $response = $controller->callDispatch($member, '917733884515', '123456', $service);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(502, $response->getStatusCode());
        $this->assertSame([
            'success' => false,
            'message' => 'Unable to send OTP via WhatsApp right now. Please try again later.',
        ], $response->getData(true));
        $this->assertNull($member->otp);
        $this->assertNull($member->otp_expire);
    }

    public function test_auth_controller_logs_error_and_clears_otp_on_unexpected_exception(): void
    {
        $member = $this->makeInMemoryMember();

        $service = Mockery::mock(WhatsAppOtpService::class);
        $service->shouldReceive('sendOtp')
            ->once()
            ->with('917733884515', '123456')
            ->andThrow(new InvalidArgumentException('Recipient must follow 91[6-9]XXXXXXXXX format.'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'auth.send_otp.unexpected_error'
                    && ($context['member_id'] ?? null) === 42
                    && ($context['phone_masked'] ?? null) === '91******4515'
                    && ($context['exception'] ?? null) === InvalidArgumentException::class
                    && ($context['error'] ?? null) === 'Recipient must follow 91[6-9]XXXXXXXXX format.'
                    && is_string($serialized)
                    && ! str_contains($serialized, '123456')
                    && ! str_contains($serialized, '7733884515');
            });

        $controller = new class extends AuthController
        {
            public function callDispatch(
                Member $member,
                string $whatsappPhone,
                string $otp,
                WhatsAppOtpService $whatsAppOtpService
            ): ?JsonResponse {
                return $this->dispatchOtpViaWhatsApp($member, $whatsappPhone, $otp, $whatsAppOtpService);
            }
        };

        $response = $controller->callDispatch($member, '917733884515', '123456', $service);

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(502, $response->getStatusCode());
        $this->assertNull($member->otp);
        $this->assertNull($member->otp_expire);
    }

    public function test_whatsapp_service_strips_accidental_bearer_prefix_from_token(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'phone_number_id' => '998877665544332',
            'token' => 'Bearer test-meta-token',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake([
            '*' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.clean123']],
            ], 200),
        ]);

        $messageId = (new WhatsAppOtpService())->sendOtp('917733884515', '654321');

        $this->assertSame('wamid.clean123', $messageId);
        Http::assertSent(function ($request): bool {
            return $request->hasHeader('Authorization', 'Bearer test-meta-token');
        });
    }

    public function test_whatsapp_service_logs_subcode_type_phone_id_and_hashed_token_on_meta_failure(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'phone_number_id' => '998877665544332',
            'token' => 'secret-token-xyz',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'message' => 'Authentication Error',
                    'type' => 'OAuthException',
                    'code' => 190,
                    'error_subcode' => 463,
                    'fbtrace_id' => 'Trace190',
                ],
            ], 401),
        ]);

        $expectedHash = substr(hash('sha256', 'secret-token-xyz'), 0, 8);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($expectedHash): bool {
                $serialized = json_encode($context);

                return $message === 'whatsapp.otp.send_failed'
                    && ($context['status'] ?? null) === 401
                    && ($context['code'] ?? null) === 190
                    && ($context['subcode'] ?? null) === 463
                    && ($context['type'] ?? null) === 'OAuthException'
                    && ($context['phone_number_id'] ?? null) === '998877665544332'
                    && ($context['version'] ?? null) === 'v25.0'
                    && ($context['token_length'] ?? null) === 16
                    && ($context['token_hash'] ?? null) === $expectedHash
                    && is_string($serialized)
                    && ! str_contains($serialized, 'secret-token-xyz')
                    && ! str_contains($serialized, '654321');
            });

        $this->expectException(WhatsAppSendException::class);

        (new WhatsAppOtpService())->sendOtp('917733884515', '654321');
    }
}
