<?php

namespace App\Models;

use App\Support\NotificationEventCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

/**
 * Dynamic master catalog entry for a Track My Survey notification event.
 */
class NotificationEvent extends Model
{
    protected $fillable = [
        'event_key',
        'section_code',
        'section_name',
        'category',
        'label',
        'recipient_label',
        'trigger_description',
        'priority',
        'phase',
        'phase1_priority',
        'policy_locked',
        'default_push',
        'default_in_app',
        'default_email',
        'target_type',
        'title_template',
        'body_template',
        'is_project_configurable',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'phase' => 'integer',
        'policy_locked' => 'boolean',
        'default_push' => 'boolean',
        'default_in_app' => 'boolean',
        'default_email' => 'boolean',
        'is_project_configurable' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(static function (): void {
            self::clearCatalogCache();
        });

        static::deleted(static function (): void {
            self::clearCatalogCache();
        });
    }

    public static function clearCatalogCache(): void
    {
        Cache::forget(NotificationEventCatalog::CACHE_KEY);
        NotificationEventCatalog::flushStaticCache();
    }

    public function projectSettings(): HasMany
    {
        return $this->hasMany(ProjectNotificationSetting::class, 'notification_event_id');
    }

    /**
     * Convert DB row into canonical NotificationEventCatalog metadata shape.
     *
     * @return array<string, mixed>
     */
    public function toCatalogEntry(): array
    {
        return [
            'id' => (int) $this->id,
            'key' => $this->event_key,
            'event_key' => $this->event_key,
            'label' => $this->label,
            'section' => $this->section_code,
            'section_code' => $this->section_code,
            'section_name' => $this->section_name,
            'category' => $this->category,
            'recipient_label' => $this->recipient_label,
            'trigger_description' => $this->trigger_description,
            'priority' => $this->priority,
            'phase' => (int) $this->phase,
            'phase1_priority' => $this->phase1_priority,
            'policy_locked' => (bool) $this->policy_locked,
            'default_push' => (bool) $this->default_push,
            'default_in_app' => (bool) $this->default_in_app,
            'default_email' => (bool) $this->default_email,
            'target_type' => $this->target_type,
            'title' => $this->title_template,
            'body' => $this->body_template,
            'is_project_configurable' => (bool) $this->is_project_configurable,
            'is_active' => (bool) $this->is_active,
            'sort_order' => (int) $this->sort_order,
        ];
    }
}
