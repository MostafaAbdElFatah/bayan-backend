<?php

declare(strict_types=1);

namespace App\Features\Users\Resources;

use App\Features\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AdminUserResource extends JsonResource
{
    /**
     * Transform the user account and its effective Spatie authorization graph into an array.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     is_active: bool,
     *     is_anonymized: bool,
     *     email_verified_at: string|null,
     *     roles: list<string>,
     *     direct_permissions: list<string>,
     *     permissions: list<string>,
     *     created_at: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        /** @var list<string> $roles */
        $roles = $user->getRoleNames()
            ->map(static fn (mixed $name): string => (string) $name)
            ->sort()
            ->values()
            ->all();

        /** @var list<string> $directPermissions */
        $directPermissions = $user->getDirectPermissions()
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->sort()
            ->values()
            ->all();

        /** @var list<string> $effectivePermissions */
        $effectivePermissions = $user->getAllPermissions()
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->sort()
            ->values()
            ->all();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => $user->is_active,
            'is_anonymized' => $user->isAnonymized(),
            'email_verified_at' => $user->email_verified_at?->toIso8601ZuluString(),
            'roles' => $roles,
            'direct_permissions' => $directPermissions,
            'permissions' => $effectivePermissions,
            'created_at' => $user->created_at?->toIso8601ZuluString(),
        ];
    }
}
