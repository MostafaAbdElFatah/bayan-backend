<?php

declare(strict_types=1);

namespace App\Features\Users\Services;

use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role;

final class UserGovernanceQueryService
{
    /**
     * Paginate users with eager-loaded Spatie roles and permissions for administrative management.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateUsers(
        int $perPage,
        ?string $search = null,
        ?string $roleFilter = null,
        ?bool $isActiveFilter = null,
    ): LengthAwarePaginator {
        $query = User::query()
            ->withTrashed()
            ->with(['roles.permissions', 'permissions'])
            ->orderBy('id');

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.strtolower(trim($search)).'%';
            $query->where(static function (Builder $subQuery) use ($needle): void {
                $subQuery
                    ->whereRaw('LOWER(name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$needle]);
            });
        }

        if ($roleFilter !== null && trim($roleFilter) !== '') {
            $normalizedRole = trim($roleFilter);
            $query->whereHas(
                'roles',
                static fn (Builder $roleQuery): Builder => $roleQuery
                    ->where('name', $normalizedRole)
                    ->where('guard_name', 'web'),
            );
        }

        if ($isActiveFilter !== null) {
            $query->where('is_active', $isActiveFilter);
        }

        return $query->paginate($perPage);
    }

    /**
     * List assignable Spatie roles on the `web` guard, marking system roles and whether they grant `roles.manage`.
     *
     * @return list<array{id: int, name: string, is_system: bool, grants_roles_manage: bool}>
     */
    public function listAssignableRoles(): array
    {
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->with('permissions:id,name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $items = [];

        foreach ($roles as $role) {
            $name = (string) $role->name;
            $grantsRolesManage = $name === RoleName::SuperAdmin->value
                || $role->permissions->contains('name', PermissionName::RolesManage->value);

            $items[] = [
                'id' => (int) $role->id,
                'name' => $name,
                'is_system' => RoleName::tryFrom($name) !== null,
                'grants_roles_manage' => $grantsRolesManage,
            ];
        }

        return $items;
    }

    /**
     * List the 19 code-defined `PermissionName` capabilities for direct-permission assignment UIs.
     *
     * @return list<array{name: string, domain: string, label: string}>
     */
    public function listPermissionCatalog(): array
    {
        $catalog = [];

        foreach (PermissionName::cases() as $permission) {
            $parts = explode('.', $permission->value, 2);
            $catalog[] = [
                'name' => $permission->value,
                'domain' => $parts[0],
                'label' => $permission->label(),
            ];
        }

        return $catalog;
    }
}
