<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'uuid',
        'model',
        'listing_id',
        'job_id',
        'type',
        'status',
        'viewed_at',
        'data',
    ];

    protected $casts = [
        'data' => 'array',
        'viewed_at' => 'datetime',
    ];

    public function uniqueIds()
    {
        return ['uuid'];
    }

    public function getRouteKeyName()
    {
        return 'uuid';
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_id');
    }

    /**
     * Format notification consistently for mobile API responses.
     *
     * @return array<string, mixed>
     */
    public function toMemberApiPayload(): array
    {
        $data = is_array($this->data) ? $this->data : [];
        $title = $data['title'] ?? ($this->type ? ucfirst(str_replace('_', ' ', $this->type)) : 'Notification');
        $isRead = $this->status === 'read' || $this->viewed_at !== null;

        return [
            'id' => $this->uuid ?? (string) $this->id,
            'uuid' => $this->uuid,
            'title' => $title,
            'message' => $data['message'] ?? $title,
            'type' => $this->type ?? 'general',
            'status' => $isRead ? 'read' : 'unread',
            'is_read' => $isRead,
            'viewed_at' => $this->viewed_at?->toISOString(),
            'data' => $data,
            'time_ago' => $this->created_at ? $this->created_at->diffForHumans() : 'Just now',
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
