<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationCooldown extends Model
{
    protected $fillable = [
        'dedupe_key',
        'event_key',
        'recipient_model',
        'recipient_id',
        'last_triggered_at',
        'cooldown_until',
        'resolved_at',
        'trigger_count',
    ];

    protected $casts = [
        'recipient_id' => 'integer',
        'last_triggered_at' => 'datetime',
        'cooldown_until' => 'datetime',
        'resolved_at' => 'datetime',
        'trigger_count' => 'integer',
    ];
}
