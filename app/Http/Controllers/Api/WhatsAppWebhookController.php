<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\IndianPhoneNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Handles Meta WhatsApp Cloud API webhook verification and delivery status callbacks.
 */
class WhatsAppWebhookController extends Controller
{
    /**
     * Complete Meta's GET webhook verification challenge handshake.
     *
     * @tags Webhooks
     */
    public function verify(Request $request): Response|JsonResponse
    {
        $expectedToken = trim((string) config('services.whatsapp.webhook_verify_token', ''));
        if ($expectedToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'WhatsApp webhook verify token is not configured.',
            ], 503);
        }

        $mode = $this->queryHubParam($request, 'mode');
        $token = $this->queryHubParam($request, 'verify_token');
        $challenge = $this->queryHubParam($request, 'challenge');
        $hasValidChallenge = is_string($challenge) && preg_match('/^[A-Za-z0-9._~+\/=-]{1,255}$/', $challenge) === 1;

        if (
            $mode !== 'subscribe'
            || $token === null
            || ! $hasValidChallenge
            || ! hash_equals($expectedToken, $token)
        ) {
            Log::warning('whatsapp.webhook.verify_failed', [
                'mode' => $mode,
                'has_token' => $token !== null && $token !== '',
                'has_valid_challenge' => $hasValidChallenge,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook verification parameters.',
            ], 403);
        }

        return response($challenge, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Receive signed Meta WhatsApp Cloud API delivery/status webhook notifications.
     *
     * @tags Webhooks
     */
    public function handle(Request $request): JsonResponse
    {
        $appSecret = trim((string) config('services.whatsapp.app_secret', ''));
        if ($appSecret === '') {
            return response()->json([
                'success' => false,
                'message' => 'WhatsApp app secret is not configured for webhook signature verification.',
            ], 503);
        }

        $rawPayload = $request->getContent();
        $signatureHeader = (string) $request->header('X-Hub-Signature-256', '');

        if (! $this->hasValidSignature($rawPayload, $signatureHeader, $appSecret)) {
            Log::warning('whatsapp.webhook.invalid_signature', [
                'has_signature' => trim($signatureHeader) !== '',
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook signature.',
            ], 401);
        }

        $payload = json_decode($rawPayload, true);
        if (! is_array($payload)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid JSON webhook payload.',
            ], 400);
        }

        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return response()->json(['received' => true]);
        }

        foreach (($payload['entry'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $wabaId = isset($entry['id']) ? (string) $entry['id'] : null;

            foreach (($entry['changes'] ?? []) as $change) {
                if (! is_array($change) || ! is_array($change['value'] ?? null)) {
                    continue;
                }

                $this->processChangeValue($change['value'], $wabaId);
            }
        }

        return response()->json(['received' => true]);
    }

    private function queryHubParam(Request $request, string $name): ?string
    {
        $value = $request->query("hub_{$name}") ?? $request->query("hub.{$name}");

        return is_scalar($value) ? (string) $value : null;
    }

    private function hasValidSignature(string $rawPayload, string $signatureHeader, string $appSecret): bool
    {
        if (! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $rawPayload, $appSecret);

        return hash_equals($expectedSignature, $signatureHeader);
    }

    /**
     * @param array<string, mixed> $value
     */
    private function processChangeValue(array $value, ?string $wabaId): void
    {
        $metadata = is_array($value['metadata'] ?? null) ? $value['metadata'] : [];
        $phoneNumberId = isset($metadata['phone_number_id']) ? (string) $metadata['phone_number_id'] : null;

        foreach (($value['statuses'] ?? []) as $statusItem) {
            if (is_array($statusItem)) {
                $this->logStatusUpdate($statusItem, $wabaId, $phoneNumberId);
            }
        }

        foreach (($value['messages'] ?? []) as $messageItem) {
            if (is_array($messageItem)) {
                $this->logIncomingMessage($messageItem, $wabaId, $phoneNumberId);
            }
        }
    }

    /**
     * @param array<string, mixed> $statusItem
     */
    private function logStatusUpdate(array $statusItem, ?string $wabaId, ?string $phoneNumberId): void
    {
        $status = (string) ($statusItem['status'] ?? 'unknown');
        $recipient = (string) ($statusItem['recipient_id'] ?? '');
        $firstError = is_array($statusItem['errors'][0] ?? null) ? $statusItem['errors'][0] : null;

        $context = [
            'waba_id' => $wabaId,
            'phone_number_id' => $phoneNumberId,
            'message_id' => $statusItem['id'] ?? null,
            'status' => $status,
            'timestamp' => $statusItem['timestamp'] ?? null,
            'recipient_masked' => $recipient !== '' ? IndianPhoneNormalizer::mask($recipient) : null,
        ];

        if ($status === 'failed' || $firstError !== null) {
            $context['error_code'] = $firstError['code'] ?? null;
            $context['error_title'] = $firstError['title'] ?? null;
            $context['error_details'] = $firstError['error_data']['details'] ?? ($firstError['message'] ?? null);

            Log::warning('whatsapp.webhook.status_failed', $context);

            return;
        }

        Log::info('whatsapp.webhook.status', $context);
    }

    /**
     * @param array<string, mixed> $messageItem
     */
    private function logIncomingMessage(array $messageItem, ?string $wabaId, ?string $phoneNumberId): void
    {
        $from = (string) ($messageItem['from'] ?? '');

        Log::info('whatsapp.webhook.message_received', [
            'waba_id' => $wabaId,
            'phone_number_id' => $phoneNumberId,
            'message_id' => $messageItem['id'] ?? null,
            'type' => $messageItem['type'] ?? null,
            'from_masked' => $from !== '' ? IndianPhoneNormalizer::mask($from) : null,
        ]);
    }
}
