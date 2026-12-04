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
        $wabaId = trim((string) ($config['waba_id'] ?? ''));
        $phoneNumberId = trim((string) ($config['phone_number_id'] ?? ''));
        $token = trim((string) preg_replace('/^Bearer\s+/i', '', trim((string) ($config['token'] ?? ''))));
        $template = trim((string) ($config['otp_template'] ?? ''));
        $language = trim((string) ($config['otp_lang'] ?? 'en_US')) ?: 'en_US';
        $includeButton = array_key_exists('otp_include_button', $config)
            ? filter_var($config['otp_include_button'], FILTER_VALIDATE_BOOL)
            : true;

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
                'WhatsApp Cloud API credentials or template are not configured.',
                null,
                null,
                'Missing required WhatsApp configuration key(s): ' . implode(', ', $missingKeys) . '.'
            );
        }

        $endpoint = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";
        $diagnostics = [
            'waba_id' => $wabaId !== '' ? $wabaId : null,
            'phone_number_id' => $phoneNumberId,
            'version' => $version,
            'template' => $template,
            'language' => $language,
            'include_button' => $includeButton,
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
                    'template' => $this->buildTemplatePayload($template, $language, $code, $includeButton),
                ]);
        } catch (ConnectionException $e) {
            $this->logSendFailure(0, null, $e->getMessage(), null, array_merge($diagnostics, [
                'error_details' => null,
                'reason' => 'Network/connection failure reaching graph.facebook.com.',
            ]));

            throw new WhatsAppSendException(
                null,
                502,
                null,
                'Unable to reach WhatsApp Cloud API.',
                $e,
                null,
                'Network/connection failure reaching graph.facebook.com.'
            );
        }

        if ($response->failed()) {
            $metaCode = $response->json('error.code');
            $metaSubcode = $response->json('error.error_subcode');
            $metaType = $response->json('error.type');
            $metaMessage = $response->json('error.message');
            $fbTraceId = $response->json('error.fbtrace_id');
            $errorDetails = $this->extractErrorDetails($response->json('error.error_data.details'));
            $numericCode = is_numeric($metaCode) ? (int) $metaCode : null;
            $reason = $this->explainMetaFailure(
                $response->status(),
                $numericCode,
                $template,
                $language,
                $phoneNumberId,
                $wabaId,
                $version
            );

            $this->logSendFailure($response->status(), $metaCode, $metaMessage, $fbTraceId, array_merge($diagnostics, [
                'subcode' => $metaSubcode,
                'type' => $metaType,
                'error_details' => $errorDetails,
                'reason' => $reason,
            ]));

            throw new WhatsAppSendException(
                $numericCode,
                $response->status(),
                is_string($fbTraceId) ? $fbTraceId : null,
                is_string($metaMessage) && $metaMessage !== ''
                    ? $metaMessage
                    : 'WhatsApp Cloud API rejected OTP request.',
                null,
                $errorDetails,
                $reason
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
     * Build Meta Cloud API authentication template payload (body + optional OTP URL button).
     *
     * @return array<string, mixed>
     */
    private function buildTemplatePayload(string $template, string $language, string $code, bool $includeButton): array
    {
        $components = [
            [
                'type' => 'body',
                'parameters' => [
                    ['type' => 'text', 'text' => $code],
                ],
            ],
        ];

        if ($includeButton) {
            $components[] = [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '0',
                'parameters' => [
                    ['type' => 'text', 'text' => $code],
                ],
            ];
        }

        return [
            'name' => $template,
            'language' => ['code' => $language],
            'components' => $components,
        ];
    }

    private function extractErrorDetails(mixed $details): ?string
    {
        if (is_string($details)) {
            $trimmed = trim($details);

            return $trimmed !== '' ? $trimmed : null;
        }

        if (is_array($details) && $details !== []) {
            $encoded = json_encode($details);

            return is_string($encoded) ? $encoded : null;
        }

        return null;
    }

    private function explainMetaFailure(
        int $httpStatus,
        ?int $metaCode,
        string $template,
        string $language,
        string $phoneNumberId,
        string $wabaId,
        string $version
    ): string {
        $wabaLabel = $wabaId !== '' ? $wabaId : 'unset';

        return match ($metaCode) {
            132001 => "Meta could not find an APPROVED template '{$template}' with language '{$language}' on Phone Number ID '{$phoneNumberId}' (WABA '{$wabaLabel}'). Verify WHATSAPP_OTP_TEMPLATE matches the exact Meta template name, WHATSAPP_OTP_LANG matches the exact translation code (e.g. 'en' vs 'en_US'), template status is APPROVED, and WHATSAPP_PHONE_NUMBER_ID belongs to the same WABA (not Test Messaging Account vs Live WABA).",
            132000 => "Template '{$template}' variable count mismatch in Meta Cloud API. Keep WHATSAPP_OTP_INCLUDE_BUTTON=true for Copy Code / One-Tap / Zero-Tap buttons, or set WHATSAPP_OTP_INCLUDE_BUTTON=false for body-only templates.",
            132012 => "Template '{$template}' component or parameter format did not match the approved Authentication template layout in Meta WhatsApp Manager.",
            190 => 'Meta rejected WHATSAPP_TOKEN (expired, revoked, regenerated, or missing whatsapp_business_messaging permission).',
            131030 => "Recipient number is not in the Meta sandbox allowed list for Phone Number ID '{$phoneNumberId}'.",
            131042, 131048, 131056 => "Meta blocked delivery due to business billing/payment eligibility or messaging limits on WABA '{$wabaLabel}'.",
            131026 => 'Recipient phone number is not registered on WhatsApp or cannot receive template messages.',
            default => match (true) {
                $httpStatus === 401 || $httpStatus === 403 => 'Meta authentication or app permission failure; verify WHATSAPP_TOKEN and WABA permissions.',
                $httpStatus === 404 => "Meta returned 404 for version '{$version}' / Phone Number ID '{$phoneNumberId}'. Check Phone Number ID, Graph API version, and template existence.",
                $httpStatus >= 500 => 'Meta WhatsApp Cloud API returned a server error; retry shortly.',
                default => 'Meta WhatsApp Cloud API rejected the OTP request; inspect meta_code and error_details.',
            },
        };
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
