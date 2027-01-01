<?php

declare(strict_types=1);

namespace App\Features\Auth\Actions;

use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class DeleteCustomRole
{
    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Delete a custom Spatie Role and flush cached permissions, protecting the 5 `RoleName` system roles (`409`).
     *
     * @throws SystemRoleProtectedException
     */
    public function handle(User $actor, Role $role): void
    {
        Gate::forUser($actor)->authorize('delete', $role);

        DB::transaction(function () use ($role): void {
            /** @var Role $lockedRole */
            $lockedRole = Role::query()
                ->whereKey($role->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (RoleName::tryFrom((string) $lockedRole->name) !== null) {
                throw new SystemRoleProtectedException((string) $lockedRole->name);
            }

            $lockedRole->syncPermissions([]);
            DB::table('model_has_roles')->where('role_id', $lockedRole->id)->delete();
            $lockedRole->delete();

            $this->permissionRegistrar->forgetCachedPermissions();
        });
    }
}
