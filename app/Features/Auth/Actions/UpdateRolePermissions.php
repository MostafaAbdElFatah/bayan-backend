<?php

declare(strict_types=1);

namespace App\Features\Auth\Actions;

use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class UpdateRolePermissions
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Update a custom Spatie Role's name and/or permissions, protecting the 5 `RoleName` system roles (`409`).
     *
     * @param  list<string>|null  $permissionNames
     *
     * @throws SystemRoleProtectedException
     */
    public function handle(
        User $actor,
        Role $role,
        ?array $permissionNames = null,
        ?string $newName = null,
    ): Role {
        Gate::forUser($actor)->authorize('update', $role);

        $canonicalPermissions = $permissionNames !== null
            ? $this->resolveCanonicalPermissionNames($permissionNames)
            : null;

        return DB::transaction(function () use ($role, $canonicalPermissions, $newName): Role {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()
                ->whereKey($role->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (RoleName::tryFrom((string) $lockedRole->name) !== null) {
                throw new SystemRoleProtectedException((string) $lockedRole->name);
            }

            if ($newName !== null) {
                $normalizedNewName = strtolower(trim($newName));

                if (RoleName::tryFrom($normalizedNewName) !== null) {
                    throw new SystemRoleProtectedException($normalizedNewName);
                }

                if ($normalizedNewName !== $lockedRole->name) {
                    $lockedRole->name = $normalizedNewName;
                    $lockedRole->save();
                }
            }

            if ($canonicalPermissions !== null) {
                foreach ($canonicalPermissions as $permissionName) {
                    Permission::findOrCreate($permissionName, 'web');
                }

                $lockedRole->syncPermissions($canonicalPermissions);
            }

            $this->permissionRegistrar->forgetCachedPermissions();

            $usersCount = DB::table('model_has_roles')
                ->where('role_id', $lockedRole->id)
                ->where('model_type', 'user')
                ->count();
            $lockedRole->setAttribute('users_count', $usersCount);

            return $lockedRole->load('permissions');
        });
    }

    /**
     * @param  list<string>  $permissionNames
     * @return list<string>
     */
    private function resolveCanonicalPermissionNames(array $permissionNames): array
    {
        $resolved = [];

        foreach ($permissionNames as $permissionName) {
            $enumCase = PermissionName::from($permissionName);
            $resolved[$enumCase->value] = $enumCase->value;
        }

        return array_values($resolved);
    }
}
