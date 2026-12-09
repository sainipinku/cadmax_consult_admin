<?php

namespace App\Database\Relations;

use App\Services\Construction\ConstructionAuthorizationService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InvalidatingBelongsToMany extends BelongsToMany
{
    protected function invalidateRoleCaches(): void
    {
        ReferenceCatalogCache::forgetConstructionRoles();
        ConstructionAuthorizationService::clearInMemoryCaches();
    }

    public function attach($id, array $attributes = [], $touch = true)
    {
        parent::attach($id, $attributes, $touch);
        $this->invalidateRoleCaches();
    }

    public function detach($ids = null, $touch = true)
    {
        $result = parent::detach($ids, $touch);
        $this->invalidateRoleCaches();

        return $result;
    }

    public function sync($ids, $detaching = true)
    {
        $result = parent::sync($ids, $detaching);
        $this->invalidateRoleCaches();

        return $result;
    }

    public function toggle($ids, $touch = true)
    {
        $result = parent::toggle($ids, $touch);
        $this->invalidateRoleCaches();

        return $result;
    }

    public function updateExistingPivot($id, array $attributes, $touch = true)
    {
        $result = parent::updateExistingPivot($id, $attributes, $touch);
        $this->invalidateRoleCaches();

        return $result;
    }
}
