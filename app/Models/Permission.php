<?php

namespace App\Models;

use App\Models\ConstructionRole;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    protected $table = 'construction_permissions';

    protected $fillable = [
        'name',
        'slug',
        'module',
        'description',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            ConstructionRole::class,
            'construction_role_permissions',
            'permission_id',
            'role_id'
        )->withTimestamps();
    }

    protected function newBelongsToMany(
        \Illuminate\Database\Eloquent\Builder $query,
        \Illuminate\Database\Eloquent\Model $parent,
        $table,
        $foreignPivotKey,
        $relatedPivotKey,
        $parentKey,
        $relatedKey,
        $relationName = null
    ): BelongsToMany {
        if ($table === 'construction_role_permissions') {
            return new \App\Database\Relations\InvalidatingBelongsToMany(
                $query,
                $parent,
                $table,
                $foreignPivotKey,
                $relatedPivotKey,
                $parentKey,
                $relatedKey,
                $relationName
            );
        }

        return parent::newBelongsToMany($query, $parent, $table, $foreignPivotKey, $relatedPivotKey, $parentKey, $relatedKey, $relationName);
    }
}
