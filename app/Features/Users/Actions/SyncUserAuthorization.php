<?php

declare(strict_types=1);

namespace App\Features\Users\Actions;

use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class SyncUserAuthorization
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Synchronize Spatie roles and optional direct permissions on a user account inside a row-locked transaction.
     *
     * Blocks non-`super-admin` privilege escalation (`403`), prevents stripping `super-admin` from the last
     * active `super-admin` (`409 LAST_SUPER_ADMIN_PROTECTED`), and flushes `PermissionRegistrar`.
     *
     * @param  list<string>  $roleNames
     * @param  list<string>|null  $directPermissionNames
     *
     * @throws AuthorizationException
     * @throws LastSuperAdminProtectedException
     */
    public function handle(
        User $actor,
        User $targetUser,
        array $roleNames,
        ?array $directPermissionNames = null,
    ): User {
        Gate::forUser($actor)->authorize(
            'syncAuthorization',
            [$targetUser, $roleNames, $directPermissionNames],
        );

        $actorIsSuperAdmin = $actor->isActive() && $actor->hasRole(RoleName::SuperAdmin->value);
        $requestsAdminRole = in_array(RoleName::Admin->value, $roleNames, true);

        if (
            ! $actorIsSuperAdmin
            && (
                $targetUser->hasRole(RoleName::SuperAdmin->value)
                || in_array(RoleName::SuperAdmin->value, $roleNames, true)
                || $targetUser->hasRole(RoleName::Admin->value) !== $requestsAdminRole
            )
        ) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($targetUser, $roleNames, $directPermissionNames, $actorIsSuperAdmin, $requestsAdminRole): User {
            $superAdminRoleExists = Role::query()
                ->where('name', RoleName::SuperAdmin->value)
                ->where('guard_name', 'web')
                ->exists();

            /** @var Collection<int, User> $lockedUsers */
            $lockedUsers = User::query()
                ->where(static function (Builder $query) use ($targetUser, $superAdminRoleExists): void {
                    $query->whereKey($targetUser->id);

                    if ($superAdminRoleExists) {
                        $query->orWhere(static function (Builder $superAdminQuery): void {
                            $superAdminQuery
                                ->where('is_active', true)
                                ->role(RoleName::SuperAdmin->value, 'web');
                        });
                    }
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lockedTarget = $lockedUsers->firstWhere('id', $targetUser->id);

            if (! $lockedTarget instanceof User) {
                throw (new ModelNotFoundException)->setModel(User::class, [$targetUser->id]);
            }

            if (
                ! $actorIsSuperAdmin
                && (
                    $lockedTarget->hasRole(RoleName::SuperAdmin->value)
                    || $lockedTarget->hasRole(RoleName::Admin->value) !== $requestsAdminRole
                )
            ) {
                throw new AuthorizationException;
            }

            $retainsSuperAdmin = in_array(RoleName::SuperAdmin->value, $roleNames, true);

            if ($superAdminRoleExists && ! $retainsSuperAdmin && $lockedTarget->isActive()) {
                /** @var list<int> $activeSuperAdminIds */
                $activeSuperAdminIds = User::query()
                    ->where('is_active', true)
                    ->role(RoleName::SuperAdmin->value, 'web')
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                if (in_array($lockedTarget->id, $activeSuperAdminIds, true) && count($activeSuperAdminIds) <= 1) {
                    throw new LastSuperAdminProtectedException($lockedTarget->id);
                }
            }

            $lockedTarget->syncRoles($roleNames);

            if ($directPermissionNames !== null) {
                $lockedTarget->syncPermissions($directPermissionNames);
            }

            $this->permissionRegistrar->forgetCachedPermissions();

            return $lockedTarget->load(['roles.permissions', 'permissions']);
        });
    }
}
