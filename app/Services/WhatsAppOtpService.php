<?php

namespace App\Services;

use App\Exceptions\WhatsAppSendException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Dispatches Authentication template OTP messages via Meta's WhatsApp Cloud API.
 */
class WhatsAppOtpService
{
    /**
     * Send a 6-digit OTP to an Indian WhatsApp recipient (91XXXXXXXXXX) and return Meta's message ID.
     *
     * @throws InvalidArgumentException When phone or OTP shape is invalid
     * @throws WhatsAppSendException When configuration is missing or Meta API rejects/fails
     */
    public function sendOtp(string $phone, string $code): string
    {
        if (! preg_match('/^91[6-9][0-9]{9}$/', $phone)) {
            throw new InvalidArgumentException('Recipient must follow 91[6-9]XXXXXXXXX format.');
        }

        if ($code === '' || strlen($code) > 15) {
            throw new InvalidArgumentException('OTP code must be between 1 and 15 characters.');
        }

        $config = config('services.whatsapp', []);
        $version = trim((string) ($config['version'] ?? 'v25.0'), '/');
        $phoneNumberId = trim((string) ($config['phone_number_id'] ?? ''));
        $token = trim((string) preg_replace('/^Bearer\s+/i', '', trim((string) ($config['token'] ?? ''))));
        $template = trim((string) ($config['otp_template'] ?? ''));
        $language = trim((string) ($config['otp_lang'] ?? 'en_US')) ?: 'en_US';

        $missingKeys = array_keys(array_filter([
            'version' => $version,
            'phone_number_id' => $phoneNumberId,
            'token' => $token,
            'otp_template' => $template,
        ], static fn (string $value): bool => $value === ''));

        if ($missingKeys !== []) {
            Log::error('whatsapp.otp.misconfigured', [
                'missing_keys' => $missingKeys,
            ]);

            throw new WhatsAppSendException(
                null,
                502,
                null,
                'WhatsApp Cloud API credentials or template are not configured.'
            );
        }

        $endpoint = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";
        $diagnostics = [
            'phone_number_id' => $phoneNumberId,
            'version' => $version,
            'token_length' => strlen($token),
            'token_hash' => substr(hash('sha256', $token), 0, 8),
        ];

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(10)
                ->post($endpoint, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phone,
                    'type' => 'template',
                    'template' => [
                        'name' => $template,
                        'language' => ['code' => $language],
                        'components' => [
                            [
                                'type' => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $code],
                                ],
                            ],
                            [
                                'type' => 'button',
                                'sub_type' => 'url',
                                'index' => '0',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $code],
                                ],
                            ],
                        ],
                    ],
                ]);
        } catch (ConnectionException $e) {
            $this->logSendFailure(0, null, $e->getMessage(), null, $diagnostics);

            throw new WhatsAppSendException(null, 502, null, 'Unable to reach WhatsApp Cloud API.', $e);
        }

        if ($response->failed()) {
            $metaCode = $response->json('error.code');
            $metaSubcode = $response->json('error.error_subcode');
            $metaType = $response->json('error.type');
            $metaMessage = $response->json('error.message');
            $fbTraceId = $response->json('error.fbtrace_id');

            $this->logSendFailure($response->status(), $metaCode, $metaMessage, $fbTraceId, array_merge($diagnostics, [
                'subcode' => $metaSubcode,
                'type' => $metaType,
            ]));

            throw new WhatsAppSendException(
                is_numeric($metaCode) ? (int) $metaCode : null,
                $response->status(),
                is_string($fbTraceId) ? $fbTraceId : null,
                is_string($metaMessage) && $metaMessage !== ''
                    ? $metaMessage
                    : 'WhatsApp Cloud API rejected OTP request.'
            );
        }

        $messageId = $response->json('messages.0.id');
        if (! is_string($messageId) || trim($messageId) === '') {
            Log::error('whatsapp.otp.missing_message_id', [
                'status' => $response->status(),
            ]);

            throw new WhatsAppSendException(null, $response->status(), null, 'Missing WhatsApp message ID in response.');
        }

        return $messageId;
    }

    /**
     * Log Meta delivery failures without ever recording OTP codes, raw tokens, or request payloads.
     *
     * @param array<string, mixed> $diagnostics
     */
    private function logSendFailure(
        int $status,
        mixed $code,
        mixed $message,
        mixed $trace,
        array $diagnostics = []
    ): void {
        Log::warning('whatsapp.otp.send_failed', array_merge([
            'status' => $status,
            'code' => $code,
            'message' => $message,
            'trace' => $trace,
        ], $diagnostics));
    }
}
