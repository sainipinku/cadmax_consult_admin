<?php

namespace App\Jobs;

use App\Models\Member;
use App\Models\NotificationDispatchLog;
use App\Models\SuperAdmin;
use App\Services\FirebaseNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $recipientModel,
        public readonly int $recipientId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
        public readonly ?int $dispatchLogId = null,
        public readonly bool $rethrowOnRetry = true,
    ) {
    }

    public function handle(FirebaseNotificationService $firebase): void
    {
        $log = ($this->dispatchLogId && Schema::hasTable('notification_dispatch_logs'))
            ? NotificationDispatchLog::query()->find($this->dispatchLogId)
            : null;

        $recipient = $this->resolveRecipient();
        if (! $recipient) {
            $log?->update([
                'status' => NotificationDispatchLog::STATUS_SKIPPED,
                'error_message' => 'Recipient not found or inactive.',
            ]);
            return;
        }

        if ($log) {
            $log->increment('attempts');
        }

        try {
            $result = $firebase->sendToRecipient($recipient, $this->title, $this->body, $this->data);

            if (($result['sent'] ?? 0) > 0) {
                $log?->update([
                    'status' => NotificationDispatchLog::STATUS_SENT,
                    'sent_at' => now(),
                    'error_message' => null,
                ]);
                return;
            }

            if (($result['failed'] ?? 0) > 0) {
                $willRetry = $this->rethrowOnRetry && $this->attempts() < $this->tries;
                $log?->update([
                    'status' => $willRetry ? NotificationDispatchLog::STATUS_RETRYING : NotificationDispatchLog::STATUS_FAILED,
                    'failed_at' => $willRetry ? null : now(),
                    'error_message' => 'FCM returned failure for all device tokens.',
                ]);

                if ($willRetry) {
                    throw new \RuntimeException('FCM push failed; retrying.');
                }

                return;
            }

            // No active FCM tokens registered for this user; in-app record remains intact.
            $log?->update([
                'status' => NotificationDispatchLog::STATUS_SKIPPED,
                'error_message' => 'No active FCM device tokens registered.',
            ]);
        } catch (Throwable $e) {
            $willRetry = $this->rethrowOnRetry && $this->attempts() < $this->tries;
            $log?->update([
                'status' => $willRetry ? NotificationDispatchLog::STATUS_RETRYING : NotificationDispatchLog::STATUS_FAILED,
                'failed_at' => $willRetry ? null : now(),
                'error_message' => $e->getMessage(),
            ]);

            if ($willRetry) {
                throw $e;
            }

            Log::error('notifications.fcm_job_exhausted', [
                'recipient_model' => $this->recipientModel,
                'recipient_id' => $this->recipientId,
                'dispatch_log_id' => $this->dispatchLogId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveRecipient(): Member|SuperAdmin|null
    {
        if ($this->recipientModel === 'superadmin') {
            return SuperAdmin::query()->find($this->recipientId);
        }

        if ($this->recipientModel === 'member') {
            return Member::query()->find($this->recipientId);
        }

        return null;
    }
}
