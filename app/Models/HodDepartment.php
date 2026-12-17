<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HodDepartment extends Model
{
    protected $fillable = [
        'company_id',
        'super_admin_id',
        'member_id',
        'department',
        'designation',
        'permissions',
    ];

    protected $casts = [
        'permissions' => 'array',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
