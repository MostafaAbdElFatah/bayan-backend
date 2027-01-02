<?php

declare(strict_types=1);

namespace App\Features\Users\Policies;

use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;

final class UserPolicy
{
    use ChecksUserPermissions;

    /**
     * Determine whether the user can list user accounts (`users.manage`).
     */
    public function viewAny(User $actor): bool
    {
        return $this->hasPermission($actor, PermissionName::UsersManage);
    }

    /**
     * Determine whether the actor can update active status or trigger anonymization on the target user.
     *
     * Non-`super-admin` accounts are strictly prohibited from mutating `super-admin` accounts (`FR-018`, `FR-021`).
     */
    public function updateStatus(User $actor, User $target): bool
    {
        if (! $this->hasPermission($actor, PermissionName::UsersManage)) {
            return false;
        }

        if ($target->hasRole(RoleName::SuperAdmin->value) && ! $this->isActiveSuperAdmin($actor)) {
            return false;
        }

        return true;
    }

    /**
     * Determine whether the actor can synchronize roles and optional direct permissions on the target user.
     *
     * - `users.manage` permits non-`super-admin` role assignments on non-`super-admin` accounts.
     * - `roles.manage` is required to mutate direct permissions.
     * - Active `super-admin` status is required to target a `super-admin` user or grant/revoke the `super-admin` role.
     *
     * @param  list<string>|null  $requestedRoles
     * @param  list<string>|null  $requestedDirectPermissions
     */
    public function syncAuthorization(
        User $actor,
        User $target,
        ?array $requestedRoles = null,
        ?array $requestedDirectPermissions = null,
    ): bool {
        if (! $this->hasAnyPermission($actor, [PermissionName::UsersManage, PermissionName::RolesManage])) {
            return false;
        }

        $actorIsSuperAdmin = $this->isActiveSuperAdmin($actor);

        if ($target->hasRole(RoleName::SuperAdmin->value) && ! $actorIsSuperAdmin) {
            return false;
        }

        if ($requestedRoles !== null && ! $actorIsSuperAdmin) {
            if (in_array(RoleName::SuperAdmin->value, $requestedRoles, true)) {
                return false;
            }

            $targetHasAdminRole = $target->hasRole(RoleName::Admin->value);
            $requestsAdminRole = in_array(RoleName::Admin->value, $requestedRoles, true);

            if ($targetHasAdminRole !== $requestsAdminRole) {
                return false;
            }
        }

        if ($requestedDirectPermissions !== null && ! $actorIsSuperAdmin) {
            if (! $this->hasPermission($actor, PermissionName::RolesManage)) {
                /** @var list<string> $currentDirect */
                $currentDirect = $target->getDirectPermissions()
                    ->pluck('name')
                    ->map(static fn (mixed $name): string => (string) $name)
                    ->sort()
                    ->values()
                    ->all();

                $normalizedRequested = array_values(array_unique($requestedDirectPermissions));
                sort($normalizedRequested);

                if ($normalizedRequested !== $currentDirect) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Check whether the actor is an active `super-admin`.
     */
    private function isActiveSuperAdmin(User $actor): bool
    {
        return $this->isActiveUser($actor) && $actor->hasRole(RoleName::SuperAdmin->value);
    }
}
