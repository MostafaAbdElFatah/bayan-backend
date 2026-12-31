<?php

declare(strict_types=1);

namespace App\Shared\Authorization\Contracts;

use BackedEnum;
use Illuminate\Contracts\Auth\Authenticatable;

interface AuthorizableUser extends Authenticatable
{
    /**
     * Determine whether the user account is currently active.
     */
    public function isActive(): bool;

    /**
     * Check whether the user holds the given permission on the specified guard without throwing when unseeded.
     */
    public function checkPermissionTo(BackedEnum|int|string $permission, ?string $guardName = null): bool;
}
