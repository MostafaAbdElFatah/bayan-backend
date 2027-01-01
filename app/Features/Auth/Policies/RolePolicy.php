<?php

declare(strict_types=1);

namespace App\Features\Auth\Policies;

use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Auth\Access\Response;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class RolePolicy
{
    use ChecksUserPermissions;

    /**
     * Determine whether the actor can view roles and the 19-permission catalog (`roles.manage`).
     */
    public function viewAny(User $actor): bool
    {
        return $this->hasPermission($actor, PermissionName::RolesManage);
    }

    /**
     * Determine whether the actor can create a custom Spatie role (`roles.manage`).
     */
    public function create(User $actor): bool
    {
        return $this->hasPermission($actor, PermissionName::RolesManage);
    }

    /**
     * Determine whether the actor can update a custom role (`roles.manage`), protecting the 5 baseline system roles (`409`).
     */
    public function update(User $actor, Role $role): Response
    {
        if (! $this->hasPermission($actor, PermissionName::RolesManage)) {
            return Response::deny();
        }

        if ($this->isSystemRole($role)) {
            return $this->systemRoleConflictResponse($role);
        }

        return Response::allow();
    }

    /**
     * Determine whether the actor can delete a custom role (`roles.manage`), protecting the 5 baseline system roles (`409`).
     */
    public function delete(User $actor, Role $role): Response
    {
        if (! $this->hasPermission($actor, PermissionName::RolesManage)) {
            return Response::deny();
        }

        if ($this->isSystemRole($role)) {
            return $this->systemRoleConflictResponse($role);
        }

        return Response::allow();
    }

    /**
     * Determine whether a Spatie Role belongs to the 5 protected `RoleName` baseline roles.
     */
    public static function isSystemRole(Role $role): bool
    {
        return RoleName::tryFrom($role->name) !== null;
    }

    /**
     * Build a 409 Conflict denial response whose authorize() hook surfaces SystemRoleProtectedException.
     */
    private function systemRoleConflictResponse(Role $role): Response
    {
        $exception = new SystemRoleProtectedException($role->name);

        return (new class($role->name, $exception->getMessage(), SystemRoleProtectedException::ERROR_CODE) extends Response
        {
            public function __construct(
                private readonly string $roleName,
                string $message,
                string $code,
            ) {
                parent::__construct(false, $message, $code);
            }

            public function authorize(): Response
            {
                throw new SystemRoleProtectedException($this->roleName);
            }
        })->withStatus(HttpResponse::HTTP_CONFLICT);
    }
}
