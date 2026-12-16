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
        'project_id',
        'task_id',
        'sender_type',
        'sender_id',
        'type',
        'category',
        'priority',
        'event_key',
        'status',
        'viewed_at',
        'data',
    ];

    protected $casts = [
        'data' => 'array',
        'viewed_at' => 'datetime',
        'project_id' => 'integer',
        'task_id' => 'integer',
        'sender_id' => 'integer',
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
        $eventKey = $this->event_key ?? ($data['event_key'] ?? $this->type);
        $category = $this->category ?? ($data['category'] ?? 'task_project');
        $priority = $this->priority ?? ($data['priority'] ?? 'normal');
        $projectId = $this->project_id ?? (isset($data['project_id']) ? (int) $data['project_id'] : null);
        $taskId = $this->task_id ?? (isset($data['task_id']) ? (int) $data['task_id'] : null);

        $deepLink = $data['deep_link'] ?? array_filter([
            'target_type' => $data['target_type'] ?? ($taskId ? 'task' : ($projectId ? 'project' : null)),
            'target_id' => $data['target_id'] ?? ($taskId ?: $projectId),
            'project_id' => $projectId,
            'task_id' => $taskId,
            'action_url' => $data['action_url'] ?? null,
        ], static fn ($value): bool => $value !== null && $value !== '');

        return [
            'id' => $this->uuid ?? (string) $this->id,
            'uuid' => $this->uuid,
            'title' => $title,
            'message' => $data['message'] ?? $title,
            'type' => $this->type ?? 'general',
            'event_key' => $eventKey,
            'category' => $category,
            'priority' => $priority,
            'project_id' => $projectId,
            'task_id' => $taskId,
            'status' => $isRead ? 'read' : 'unread',
            'is_read' => $isRead,
            'viewed_at' => $this->viewed_at?->toISOString(),
            'deep_link' => $deepLink,
            'data' => $data,
            'time_ago' => $this->created_at ? $this->created_at->diffForHumans() : 'Just now',
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
