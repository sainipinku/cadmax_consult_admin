<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MemberNotificationPreference extends Model
{
    protected $fillable = [
        'recipient_model',
        'recipient_id',
        'category',
        'event_key',
        'push_enabled',
        'email_enabled',
        'in_app_enabled',
    ];

    protected $casts = [
        'recipient_id' => 'integer',
        'push_enabled' => 'boolean',
        'email_enabled' => 'boolean',
        'in_app_enabled' => 'boolean',
    ];
}
