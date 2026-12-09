<?php

namespace Tests\Unit\Auth;

use App\Support\IndianPhoneNormalizer;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class WhatsAppWebhookUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep unit tests completely isolated from any database connection.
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

    public function test_indian_phone_normalizer_masks_phone_numbers_without_exposing_middle_digits(): void
    {
        $this->assertSame('91******4515', IndianPhoneNormalizer::mask('917733884515'));
        $this->assertSame('77****4515', IndianPhoneNormalizer::mask('7733884515'));
        $this->assertSame('1***56', IndianPhoneNormalizer::mask('123456'));
        $this->assertSame('****', IndianPhoneNormalizer::mask('1234'));
    }

    public function test_get_webhook_returns_plain_text_challenge_when_verify_token_and_mode_match(): void
    {
        Config::set('services.whatsapp.webhook_verify_token', 'tms_verify_token_abc123');

        $response = $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=tms_verify_token_abc123&hub.challenge=1158201444');

        $response->assertStatus(200);
        $this->assertSame('1158201444', $response->getContent());
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_get_webhook_rejects_mismatched_verify_token_invalid_mode_or_missing_challenge(): void
    {
        Config::set('services.whatsapp.webhook_verify_token', 'tms_verify_token_abc123');

        Log::shouldReceive('warning')
            ->times(3)
            ->withArgs(function (string $event, array $context): bool {
                $serialized = (string) json_encode($context);

                return $event === 'whatsapp.webhook.verify_failed'
                    && ! str_contains($serialized, 'tms_verify_token_abc123')
                    && ! str_contains($serialized, 'wrong_token');
            });

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong_token&hub.challenge=12345')
            ->assertStatus(403);

        $this->get('/api/webhooks/whatsapp?hub.mode=unsubscribe&hub.verify_token=tms_verify_token_abc123&hub.challenge=12345')
            ->assertStatus(403);

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=tms_verify_token_abc123')
            ->assertStatus(403);
    }

    public function test_get_webhook_rejects_unsafe_challenge_strings(): void
    {
        Config::set('services.whatsapp.webhook_verify_token', 'tms_verify_token_abc123');

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=tms_verify_token_abc123&hub.challenge=' . urlencode('<script>alert(1)</script>'))
            ->assertStatus(403);
    }

    public function test_get_webhook_fails_closed_when_verify_token_config_is_empty(): void
    {
        Config::set('services.whatsapp.webhook_verify_token', '');

        $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=anything&hub.challenge=12345')
            ->assertStatus(503);
    }

    public function test_post_webhook_fails_closed_without_app_secret_and_rejects_invalid_signature(): void
    {
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => []], JSON_THROW_ON_ERROR);

        Config::set('services.whatsapp.app_secret', '');
        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(503);

        Config::set('services.whatsapp.app_secret', 'meta-app-secret-xyz');
        Log::shouldReceive('warning')
            ->twice()
            ->withArgs(fn (string $event): bool => $event === 'whatsapp.webhook.invalid_signature');

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
        ], $payload)->assertStatus(401);
    }

    public function test_post_webhook_accepts_valid_signed_status_updates_and_masks_recipient_phone(): void
    {
        $appSecret = 'meta-app-secret-xyz';
        Config::set('services.whatsapp.app_secret', $appSecret);

        $payload = json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [
                [
                    'id' => '999888777666555',
                    'changes' => [
                        [
                            'field' => 'messages',
                            'value' => [
                                'metadata' => [
                                    'display_phone_number' => '918529007329',
                                    'phone_number_id' => '111222333444555',
                                ],
                                'statuses' => [
                                    [
                                        'id' => 'wamid.sent.1',
                                        'status' => 'delivered',
                                        'timestamp' => '1765189000',
                                        'recipient_id' => '917733884515',
                                    ],
                                    [
                                        'id' => 'wamid.failed.2',
                                        'status' => 'failed',
                                        'timestamp' => '1765189005',
                                        'recipient_id' => '919680348264',
                                        'errors' => [
                                            [
                                                'code' => 131026,
                                                'title' => 'Message undeliverable',
                                                'error_data' => [
                                                    'details' => 'Recipient phone number is not registered on WhatsApp.',
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $signature = 'sha256=' . hash_hmac('sha256', $payload, $appSecret);

        Log::shouldReceive('info')
            ->once()
            ->withArgs(function (string $event, array $context): bool {
                $serialized = (string) json_encode($context);

                return $event === 'whatsapp.webhook.status'
                    && ($context['message_id'] ?? null) === 'wamid.sent.1'
                    && ($context['status'] ?? null) === 'delivered'
                    && ($context['recipient_masked'] ?? null) === '91******4515'
                    && ! str_contains($serialized, '917733884515');
            });

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $event, array $context): bool {
                $serialized = (string) json_encode($context);

                return $event === 'whatsapp.webhook.status_failed'
                    && ($context['message_id'] ?? null) === 'wamid.failed.2'
                    && ($context['error_code'] ?? null) === 131026
                    && ($context['recipient_masked'] ?? null) === '91******8264'
                    && ! str_contains($serialized, '919680348264');
            });

        $response = $this->call('POST', '/api/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $payload);

        $response->assertStatus(200)
            ->assertJson(['received' => true]);
    }
}
