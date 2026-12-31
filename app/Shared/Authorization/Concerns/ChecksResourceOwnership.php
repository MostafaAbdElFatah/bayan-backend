<?php

declare(strict_types=1);

namespace App\Shared\Authorization\Concerns;

use App\Shared\Authorization\Contracts\AuthorizableUser;
use App\Shared\Authorization\Contracts\OwnedResource;

trait ChecksResourceOwnership
{
    /**
     * Determine whether the given resource is owned by the specified user.
     */
    protected function isOwnedBy(OwnedResource $resource, ?AuthorizableUser $user): bool
    {
        if ($user === null) {
            return false;
        }

        $ownerId = $resource->getOwnerId();
        $userId = $user->getAuthIdentifier();

        return $ownerId !== null
            && is_int($userId)
            && $ownerId === $userId;
    }
}
