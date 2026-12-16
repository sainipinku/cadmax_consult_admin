<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class VehicleIssue extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'uuid',
        'company_id',
        'project_id',
        'vehicle_id',
        'reported_by_member_id',
        'issue_type',
        'severity',
        'title',
        'description',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'project_id' => 'integer',
        'vehicle_id' => 'integer',
        'reported_by_member_id' => 'integer',
        'resolved_at' => 'datetime',
    ];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'reported_by_member_id');
    }
}
