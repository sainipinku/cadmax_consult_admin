<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDispatchLog extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RETRYING = 'retrying';
    public const STATUS_SKIPPED = 'skipped';

    public const CHANNEL_IN_APP = 'in_app';
    public const CHANNEL_FCM = 'fcm';
    public const CHANNEL_EMAIL = 'email';

    protected $fillable = [
        'uuid',
        'notification_id',
        'event_key',
        'category',
        'priority',
        'recipient_model',
        'recipient_id',
        'channel',
        'status',
        'attempts',
        'dedupe_key',
        'project_id',
        'task_id',
        'payload',
        'error_message',
        'sent_at',
        'failed_at',
    ];

    protected $casts = [
        'notification_id' => 'integer',
        'recipient_id' => 'integer',
        'attempts' => 'integer',
        'project_id' => 'integer',
        'task_id' => 'integer',
        'payload' => 'array',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class);
    }
}
