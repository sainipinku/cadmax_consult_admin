<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Cache;

/**
 * SuperAdmin / Company-wide default notification toggles applied across all projects
 * under that SuperAdmin / company (unless explicitly overridden at project level).
 */
class CompanyNotificationSetting extends Model
{
    protected $fillable = [
        'scope_key',
        'company_id',
        'notification_event_id',
        'event_key',
        'is_enabled',
        'updated_by_type',
        'updated_by_id',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'notification_event_id' => 'integer',
        'is_enabled' => 'boolean',
        'updated_by_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(static function (self $setting): void {
            self::forgetScopeCache((string) $setting->scope_key);
        });

        static::deleted(static function (self $setting): void {
            self::forgetScopeCache((string) $setting->scope_key);
        });
    }

    public static function scopeKeyFor(?int $companyId): string
    {
        return ($companyId !== null && $companyId > 0)
            ? "company:{$companyId}"
            : 'global';
    }

    public static function cacheKey(string $scopeKey): string
    {
        return "company_notification_settings:{$scopeKey}";
    }

    public static function forgetScopeCache(string $scopeKey): void
    {
        Cache::forget(self::cacheKey($scopeKey));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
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
