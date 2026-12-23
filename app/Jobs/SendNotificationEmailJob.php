<?php

namespace App\Jobs;

use App\Mail\SurveyAlertMail;
use App\Models\NotificationDispatchLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendNotificationEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $email,
        public readonly string $title,
        public readonly string $body,
        public readonly string $priority = 'important',
        public readonly string $categoryLabel = 'Task & Project',
        public readonly ?string $actionUrl = null,
        public readonly array $metadata = [],
        public readonly ?int $dispatchLogId = null,
        public readonly bool $rethrowOnRetry = true,
    ) {
    }

    public function handle(): void
    {
        $log = ($this->dispatchLogId && Schema::hasTable('notification_dispatch_logs'))
            ? NotificationDispatchLog::query()->find($this->dispatchLogId)
            : null;

        if (trim($this->email) === '') {
            $log?->update([
                'status' => NotificationDispatchLog::STATUS_SKIPPED,
                'error_message' => 'Recipient has no email address.',
            ]);
            return;
        }

        if ($log) {
            $log->increment('attempts');
        }

        try {
            Mail::to($this->email)->send(new SurveyAlertMail(
                alertTitle: $this->title,
                alertBody: $this->body,
                priority: $this->priority,
                categoryLabel: $this->categoryLabel,
                actionUrl: $this->actionUrl,
                alertMetadata: $this->metadata,
            ));

            $log?->update([
                'status' => NotificationDispatchLog::STATUS_SENT,
                'sent_at' => now(),
                'error_message' => null,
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

            Log::error('notifications.email_job_exhausted', [
                'email' => $this->email,
                'dispatch_log_id' => $this->dispatchLogId,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
