<?php

declare(strict_types=1);

namespace App\Shared\Authorization\Concerns;

use Illuminate\Database\Eloquent\Model;

trait ChecksResourceAvailability
{
    /**
     * Determine whether the resource uses Laravel SoftDeletes and is currently soft-deleted.
     */
    protected function isSoftDeleted(Model $resource): bool
    {
        return $resource::isSoftDeletable()
            && method_exists($resource, 'trashed')
            && $resource->trashed() === true;
    }

    /**
     * Determine whether the resource exists and is available (not null and not soft-deleted) for authorization.
     *
     * @phpstan-assert-if-true !null $resource
     */
    protected function isResourceAvailable(?Model $resource): bool
    {
        return $resource !== null && ! $this->isSoftDeleted($resource);
    }
}
