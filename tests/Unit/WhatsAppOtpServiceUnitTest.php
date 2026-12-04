<?php

namespace Tests\Unit;

use App\Exceptions\WhatsAppSendException;
use App\Services\WhatsAppOtpService;
use App\Support\IndianPhoneNormalizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WhatsAppOtpServiceUnitTest extends TestCase
{
    public function test_services_config_maps_whatsapp_environment_keys(): void
    {
        $servicesCode = file_get_contents(config_path('services.php'));

        $this->assertIsString($servicesCode);
        $this->assertStringContainsString("'whatsapp' =>", $servicesCode);
        $this->assertStringContainsString('WHATSAPP_API_VERSION', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_BUSINESS_ACCOUNT_ID', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_PHONE_NUMBER_ID', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_TOKEN', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_APP_ID', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_APP_SECRET', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_OTP_TEMPLATE', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_OTP_LANG', $servicesCode);
        $this->assertStringContainsString('WHATSAPP_OTP_INCLUDE_BUTTON', $servicesCode);
        $this->assertSame('en', config('services.whatsapp.otp_lang'));
        $this->assertTrue((bool) config('services.whatsapp.otp_include_button', true));

        $envExample = file_get_contents(base_path('.env.example'));
        $this->assertIsString($envExample);
        foreach ([
            'WHATSAPP_API_VERSION',
            'WHATSAPP_BUSINESS_ACCOUNT_ID',
            'WHATSAPP_PHONE_NUMBER_ID',
            'WHATSAPP_TOKEN',
            'WHATSAPP_OTP_TEMPLATE',
            'WHATSAPP_OTP_LANG=en',
            'WHATSAPP_OTP_INCLUDE_BUTTON',
            'WHATSAPP_APP_ID',
            'WHATSAPP_APP_SECRET',
        ] as $envKey) {
            $this->assertStringContainsString($envKey, $envExample);
        }
    }

    public function test_indian_phone_normalizer_accepts_valid_indian_formats_and_rejects_others(): void
    {
        $tenDigit = IndianPhoneNormalizer::tryNormalize('9876543210');
        $this->assertSame('919876543210', $tenDigit['whatsapp']);
        $this->assertSame('9876543210', $tenDigit['local']);
        $this->assertContains('9876543210', $tenDigit['candidates']);
        $this->assertContains('919876543210', $tenDigit['candidates']);
        $this->assertContains('+919876543210', $tenDigit['candidates']);

        $withPlus = IndianPhoneNormalizer::tryNormalize('+91 98765-43210');
        $this->assertSame('919876543210', $withPlus['whatsapp']);
        $this->assertSame('9876543210', $withPlus['local']);

        $withPrefix = IndianPhoneNormalizer::tryNormalize('916000012345');
        $this->assertSame('916000012345', $withPrefix['whatsapp']);
        $this->assertSame('6000012345', $withPrefix['local']);

        $this->assertNull(IndianPhoneNormalizer::tryNormalize('5876543210'));
        $this->assertNull(IndianPhoneNormalizer::tryNormalize('12345'));
        $this->assertNull(IndianPhoneNormalizer::tryNormalize('+14155552671'));
        $this->assertNull(IndianPhoneNormalizer::tryNormalize('abc9876543210'));
        $this->assertNull(IndianPhoneNormalizer::tryNormalize('09876543210'));
    }

    public function test_send_otp_dispatches_exact_meta_cloud_authentication_template_payload(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '123456789012345',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'app_id' => '112233445566778',
            'app_secret' => 'test-app-secret',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake([
            'https://graph.facebook.com/v25.0/998877665544332/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'contacts' => [['input' => '919876543210', 'wa_id' => '919876543210']],
                'messages' => [['id' => 'wamid.HBgMOTE5ODc2NTQzMjEwFQIAERgSNjM=', 'message_status' => 'accepted']],
            ], 200),
        ]);

        $service = new WhatsAppOtpService();
        $messageId = $service->sendOtp('919876543210', '482916');

        $this->assertSame('wamid.HBgMOTE5ODc2NTQzMjEwFQIAERgSNjM=', $messageId);

        Http::assertSentCount(1);
        Http::assertSent(function (ClientRequest $request) {
            return $request->url() === 'https://graph.facebook.com/v25.0/998877665544332/messages'
                && $request->hasHeader('Authorization', 'Bearer test-meta-token')
                && $request['messaging_product'] === 'whatsapp'
                && $request['recipient_type'] === 'individual'
                && $request['to'] === '919876543210'
                && $request['type'] === 'template'
                && $request['template']['name'] === 'track_my_survey_otp'
                && $request['template']['language']['code'] === 'en_US'
                && $request['template']['components'][0] === [
                    'type' => 'body',
                    'parameters' => [['type' => 'text', 'text' => '482916']],
                ]
                && $request['template']['components'][1] === [
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => '0',
                    'parameters' => [['type' => 'text', 'text' => '482916']],
                ];
        });
    }

    public function test_send_otp_logs_error_without_otp_and_throws_whatsapp_send_exception_on_meta_failure(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '123456789012345',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'app_id' => '112233445566778',
            'app_secret' => 'test-app-secret',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'message' => '(#131030) Recipient phone number not in allowed list',
                    'type' => 'OAuthException',
                    'code' => 131030,
                    'fbtrace_id' => 'AbCdEf123456',
                ],
            ], 400),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);
                return $message === 'whatsapp.otp.send_failed'
                    && ($context['code'] ?? null) === 131030
                    && ($context['trace'] ?? null) === 'AbCdEf123456'
                    && is_string($serialized)
                    && ! str_contains($serialized, '739104');
            });

        $this->expectException(WhatsAppSendException::class);

        try {
            (new WhatsAppOtpService())->sendOtp('919876543210', '739104');
        } catch (WhatsAppSendException $e) {
            $this->assertSame(131030, $e->metaCode());
            $this->assertSame('AbCdEf123456', $e->fbTraceId());
            $this->assertStringNotContainsString('739104', $e->getMessage());
            throw $e;
        }
    }

    public function test_send_otp_throws_whatsapp_send_exception_when_credentials_missing_or_connection_fails(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '',
            'phone_number_id' => '',
            'token' => '',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        try {
            (new WhatsAppOtpService())->sendOtp('919876543210', '654321');
            $this->fail('Expected WhatsAppSendException when configuration is incomplete.');
        } catch (WhatsAppSendException $e) {
            $this->assertStringContainsString('configured', strtolower($e->getMessage()));
        }

        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '123456789012345',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
        ]);

        Http::fake(function () {
            throw new ConnectionException('Meta API timed out');
        });

        Log::shouldReceive('warning')->once();

        $this->expectException(WhatsAppSendException::class);
        (new WhatsAppOtpService())->sendOtp('919876543210', '654321');
    }

    public function test_send_otp_omits_button_component_when_disabled(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '123456789012345',
            'phone_number_id' => '998877665544332',
            'token' => 'test-meta-token',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en',
            'otp_include_button' => false,
        ]);

        Http::fake([
            'https://graph.facebook.com/v25.0/998877665544332/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.bodyonly']],
            ], 200),
        ]);

        $messageId = (new WhatsAppOtpService())->sendOtp('919876543210', '482916');

        $this->assertSame('wamid.bodyonly', $messageId);
        Http::assertSent(function (ClientRequest $request) {
            $components = $request['template']['components'] ?? [];

            return $request['template']['language']['code'] === 'en'
                && count($components) === 1
                && $components[0] === [
                    'type' => 'body',
                    'parameters' => [['type' => 'text', 'text' => '482916']],
                ];
        });
    }

    public function test_send_otp_logs_template_language_waba_error_details_and_reason_for_meta_132001(): void
    {
        Config::set('services.whatsapp', [
            'version' => 'v25.0',
            'waba_id' => '2221507915459812',
            'phone_number_id' => '1464759756723795',
            'token' => 'test-meta-token-secret',
            'otp_template' => 'track_my_survey_otp',
            'otp_lang' => 'en_US',
            'otp_include_button' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'message' => '(#132001) Template name does not exist in the translation',
                    'type' => 'OAuthException',
                    'code' => 132001,
                    'error_data' => [
                        'messaging_product' => 'whatsapp',
                        'details' => 'template name (track_my_survey_otp) does not exist in en_US',
                    ],
                    'fbtrace_id' => 'Trace132001',
                ],
            ], 404),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = json_encode($context);

                return $message === 'whatsapp.otp.send_failed'
                    && ($context['status'] ?? null) === 404
                    && ($context['code'] ?? null) === 132001
                    && ($context['template'] ?? null) === 'track_my_survey_otp'
                    && ($context['language'] ?? null) === 'en_US'
                    && ($context['waba_id'] ?? null) === '2221507915459812'
                    && ($context['phone_number_id'] ?? null) === '1464759756723795'
                    && ($context['error_details'] ?? null) === 'template name (track_my_survey_otp) does not exist in en_US'
                    && str_contains((string) ($context['reason'] ?? ''), 'WHATSAPP_OTP_LANG')
                    && str_contains((string) ($context['reason'] ?? ''), 'track_my_survey_otp')
                    && is_string($serialized)
                    && ! str_contains($serialized, '654321')
                    && ! str_contains($serialized, 'test-meta-token-secret');
            });

        try {
            (new WhatsAppOtpService())->sendOtp('919876543210', '654321');
            $this->fail('Expected WhatsAppSendException for Meta 132001.');
        } catch (WhatsAppSendException $e) {
            $this->assertSame(132001, $e->metaCode());
            $this->assertSame('template name (track_my_survey_otp) does not exist in en_US', $e->errorDetails());
            $this->assertStringContainsString('WHATSAPP_OTP_LANG', (string) $e->reason());
        }
    }
}
