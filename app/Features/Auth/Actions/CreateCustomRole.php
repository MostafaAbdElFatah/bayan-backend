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

final class CreateCustomRole
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Create a custom Spatie Role mapped to code-defined `PermissionName` capabilities.
     *
     * @param  list<string>  $permissionNames
     *
     * @throws SystemRoleProtectedException
     */
    public function handle(User $actor, string $name, array $permissionNames): Role
    {
        Gate::forUser($actor)->authorize('create', Role::class);

        $normalizedName = strtolower(trim($name));

        if (RoleName::tryFrom($normalizedName) !== null) {
            throw new SystemRoleProtectedException($normalizedName);
        }

        $canonicalPermissions = $this->resolveCanonicalPermissionNames($permissionNames);

        return DB::transaction(function () use ($normalizedName, $canonicalPermissions): Role {
            foreach ($canonicalPermissions as $permissionName) {
                Permission::findOrCreate($permissionName, 'web');
            }

            /** @var Role $role */
            $role = Role::query()->create([
                'name' => $normalizedName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($canonicalPermissions);
            $this->permissionRegistrar->forgetCachedPermissions();
            $role->setAttribute('users_count', 0);

            return $role->load('permissions');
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
