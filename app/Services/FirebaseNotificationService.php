<?php

namespace App\Services;

use App\Models\FcmToken;
use App\Models\Member;
use App\Models\SuperAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FcmNotification;
use Throwable;

/**
 * Dispatches Firebase Cloud Messaging push notifications and prunes stale registration tokens.
 */
class FirebaseNotificationService
{
    private const MULTICAST_CHUNK_SIZE = 500;

    /**
     * Send a push notification to every active mobile device registered to a member.
     *
     * @param  array<string, mixed>  $data
     * @return array{sent: int, failed: int, pruned: int}
     */
    public function sendToMember(Member $member, string $title, string $body, array $data = []): array
    {
        if ((int) $member->status !== Member::STATUS_ACTIVE) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0];
        }

        $tokens = $this->fetchMemberDeviceTokens($member);
        $directToken = $member->getAttributes()['fcm_token'] ?? null;
        if (is_string($directToken) && trim($directToken) !== '') {
            $tokens[] = trim($directToken);
        }

        return $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * Send a push notification to any supported recipient model (Member or SuperAdmin).
     *
     * @param  array<string, mixed>  $data
     * @return array{sent: int, failed: int, pruned: int}
     */
    public function sendToRecipient(Model $recipient, string $title, string $body, array $data = []): array
    {
        if ($recipient instanceof Member) {
            return $this->sendToMember($recipient, $title, $body, $data);
        }

        if ($recipient instanceof SuperAdmin) {
            return $this->sendToSuperAdmin($recipient, $title, $body, $data);
        }

        return ['sent' => 0, 'failed' => 0, 'pruned' => 0];
    }

    /**
     * Send a push notification to every active device registered to a SuperAdmin.
     *
     * @param  array<string, mixed>  $data
     * @return array{sent: int, failed: int, pruned: int}
     */
    public function sendToSuperAdmin(SuperAdmin $superAdmin, string $title, string $body, array $data = []): array
    {
        if (isset($superAdmin->status) && (int) $superAdmin->status === 0) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0];
        }

        $tokens = $superAdmin->notify_tokens()
            ->whereNotNull('token')
            ->pluck('token')
            ->all();

        return $this->sendToTokens($tokens, $title, $body, $data);
    }

    /**
     * @return array<int, string|null>
     */
    protected function fetchMemberDeviceTokens(Member $member): array
    {
        return $member->notify_tokens()
            ->whereNotNull('token')
            ->pluck('token')
            ->all();
    }

    /**
     * Send a multicast push notification to explicit FCM registration tokens.
     *
     * @param  array<int, string|null>  $tokens
     * @param  array<string, mixed>  $data
     * @return array{sent: int, failed: int, pruned: int}
     */
    public function sendToTokens(array $tokens, string $title, string $body, array $data = []): array
    {
        $cleanTokens = array_values(array_unique(array_filter(
            array_map(static fn ($token) => is_string($token) ? trim($token) : '', $tokens),
            static fn (string $token): bool => $token !== ''
        )));

        if ($cleanTokens === []) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0];
        }

        $messaging = $this->resolveMessaging();
        if (! $messaging) {
            return ['sent' => 0, 'failed' => count($cleanTokens), 'pruned' => 0];
        }

        $message = CloudMessage::new()
            ->withNotification(FcmNotification::create($title, $body))
            ->withData($this->stringifyData($data));

        $sent = 0;
        $failed = 0;
        $deadTokens = [];

        foreach (array_chunk($cleanTokens, self::MULTICAST_CHUNK_SIZE) as $chunk) {
            try {
                $report = $messaging->sendMulticast($message, $chunk);
                $sent += $report->successes()->count();
                $failed += $report->failures()->count();

                if ($report->hasFailures()) {
                    $errorMessages = array_slice(array_values(array_unique(array_filter(array_map(
                        static fn ($failure): ?string => $failure->error()?->getMessage(),
                        $report->failures()->getItems()
                    )))), 0, 5);

                    Log::warning('firebase.fcm.send_partial_failure', [
                        'failed_count' => $report->failures()->count(),
                        'errors' => $errorMessages,
                    ]);
                }

                $deadTokens = array_merge(
                    $deadTokens,
                    $report->unknownTokens(),
                    $report->invalidTokens()
                );
            } catch (Throwable $e) {
                $failed += count($chunk);
                Log::error('firebase.fcm.send_failed', [
                    'token_count' => count($chunk),
                    'exception' => $e::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $deadTokens = array_values(array_unique($deadTokens));
        $prunedCount = 0;

        if ($deadTokens !== []) {
            $this->pruneInvalidTokens($deadTokens);
            $prunedCount = count($deadTokens);
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'pruned' => $prunedCount,
        ];
    }

    protected function resolveMessaging(): ?Messaging
    {
        try {
            $credentials = config('firebase.projects.' . config('firebase.default', 'app') . '.credentials');
            if (is_string($credentials) && $credentials !== '' && ! str_starts_with($credentials, '{')) {
                $resolvedPath = str_starts_with($credentials, '/') || str_contains($credentials, ':\\')
                    ? $credentials
                    : base_path($credentials);

                if (! is_file($resolvedPath)) {
                    Log::warning('firebase.fcm.credentials_missing', [
                        'path' => $credentials,
                    ]);

                    return null;
                }
            }

            return app(Messaging::class);
        } catch (Throwable $e) {
            Log::error('firebase.fcm.client_init_failed', [
                'exception' => $e::class,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array<int, string>  $tokens
     */
    protected function pruneInvalidTokens(array $tokens): void
    {
        FcmToken::query()
            ->whereIn('token', $tokens)
            ->delete();

        if (Member::hasFcmTokenColumn()) {
            Member::query()
                ->whereIn('fcm_token', $tokens)
                ->update(['fcm_token' => null]);
        }
    }

    /**
     * FCM requires every data payload value to be a string.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function stringifyData(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }

            $stringKey = (string) $key;
            if (is_bool($value)) {
                $result[$stringKey] = $value ? '1' : '0';
            } elseif (is_scalar($value)) {
                $result[$stringKey] = (string) $value;
            } else {
                $encoded = json_encode($value);
                if (is_string($encoded)) {
                    $result[$stringKey] = $encoded;
                }
            }
        }

        return $result;
    }
}
