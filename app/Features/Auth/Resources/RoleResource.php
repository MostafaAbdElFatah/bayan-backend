<?php

declare(strict_types=1);

namespace App\Features\Auth\Resources;

use App\Shared\Enums\RoleName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/**
 * @mixin Role
 */
final class RoleResource extends JsonResource
{
    /**
     * Transform the Spatie Role into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     guard_name: string,
     *     is_system: bool,
     *     permissions: list<string>,
     *     users_count?: int,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;

        /** @var list<string> $permissions */
        $permissions = $role->relationLoaded('permissions')
            ? $role->permissions
                ->pluck('name')
                ->map(static fn (mixed $name): string => (string) $name)
                ->sort()
                ->values()
                ->all()
            : [];

        $payload = [
            'id' => (int) $role->id,
            'name' => (string) $role->name,
            'guard_name' => (string) $role->guard_name,
            'is_system' => RoleName::tryFrom((string) $role->name) !== null,
            'permissions' => $permissions,
        ];

        $usersCount = $role->getAttribute('users_count');

        if (is_int($usersCount) || is_numeric($usersCount)) {
            $payload['users_count'] = (int) $usersCount;
        }

        return $payload;
    }
}
