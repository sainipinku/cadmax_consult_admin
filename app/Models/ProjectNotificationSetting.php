<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Cache;

/**
 * Per-project toggle controlling whether a notification event fires for a given project.
 */
class ProjectNotificationSetting extends Model
{
    protected $fillable = [
        'project_id',
        'notification_event_id',
        'event_key',
        'is_enabled',
        'updated_by_type',
        'updated_by_id',
    ];

    protected $casts = [
        'project_id' => 'integer',
        'notification_event_id' => 'integer',
        'is_enabled' => 'boolean',
        'updated_by_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(static function (self $setting): void {
            self::forgetProjectCache((int) $setting->project_id);
        });

        static::deleted(static function (self $setting): void {
            self::forgetProjectCache((int) $setting->project_id);
        });
    }

    public static function cacheKey(int $projectId): string
    {
        return "project_notification_settings:{$projectId}";
    }

    public static function forgetProjectCache(int $projectId): void
    {
        Cache::forget(self::cacheKey($projectId));
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function notificationEvent(): BelongsTo
    {
        return $this->belongsTo(NotificationEvent::class, 'notification_event_id');
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo();
    }
}
