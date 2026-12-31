<?php

declare(strict_types=1);

namespace App\Shared\Authorization\Concerns;

use App\Shared\Authorization\Contracts\AuthorizableUser;
use App\Shared\Enums\PermissionName;

trait ChecksUserPermissions
{
    private const string WEB_GUARD = 'web';

    /**
     * Determine whether the given visitor is an authenticated, active user.
     */
    protected function isActiveUser(?AuthorizableUser $user): bool
    {
        return $user !== null && $user->isActive();
    }

    /**
     * Check whether an active user holds a specific Spatie web-guard permission without throwing when unseeded.
     */
    protected function hasPermission(?AuthorizableUser $user, PermissionName $permission): bool
    {
        return $this->isActiveUser($user)
            && $user->checkPermissionTo($permission, self::WEB_GUARD);
    }

    /**
     * Check whether an active user holds at least one of the given Spatie web-guard permissions.
     *
     * @param  array<int, PermissionName>  $permissions
     */
    protected function hasAnyPermission(?AuthorizableUser $user, array $permissions): bool
    {
        if ($permissions === [] || ! $this->isActiveUser($user)) {
            return false;
        }

        foreach ($permissions as $permission) {
            if ($user->checkPermissionTo($permission, self::WEB_GUARD)) {
                return true;
            }
        }

        return false;
    }
}
