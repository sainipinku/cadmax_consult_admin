<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotificationAppVersion extends Model
{
    protected $fillable = [
        'platform',
        'version_code',
        'version_name',
        'is_mandatory',
        'release_notes',
        'broadcasted_at',
        'created_by_type',
        'created_by_id',
    ];

    protected $casts = [
        'is_mandatory' => 'boolean',
        'broadcasted_at' => 'datetime',
        'created_by_id' => 'integer',
    ];

    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }
}
