<?php

declare(strict_types=1);

namespace App\Shared\Data;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;

/**
 * Resolve the explicitly approved authenticated user payload shared with Inertia views.
 *
 * @phpstan-type SharedUserPayload array{
 *     id: int|string|null,
 *     name: string,
 *     email: string,
 *     email_verified_at: string|null,
 *     is_active: bool,
 *     roles: list<string>,
 *     permissions: list<string>,
 *     unread_notifications_count: int,
 * }
 */
final class UserSharedDataResolver
{
    /**
     * Build the safe shared frontend payload for the authenticated user.
     *
     * @return SharedUserPayload|null
     */
    public function resolve(?Authenticatable $user): ?array
    {
        if (! $user instanceof Model) {
            return null;
        }

        return [
            'id' => $this->resolveIdentifier($user),
            'name' => $this->resolveStringAttribute($user, 'name'),
            'email' => $this->resolveStringAttribute($user, 'email'),
            'email_verified_at' => $this->resolveTimestampAttribute($user, 'email_verified_at'),
            'is_active' => (bool) ($user->getAttribute('is_active') ?? false),
            'roles' => $this->resolveRoles($user),
            'permissions' => $this->resolvePermissions($user),
            'unread_notifications_count' => $this->resolveUnreadNotificationsCount($user),
        ];
    }

    /**
     * Resolve the model primary key as an integer, string, or null when unpersisted.
     */
    private function resolveIdentifier(Model $user): int|string|null
    {
        $key = $user->getKey();

        if (is_int($key) || is_string($key)) {
            return $key;
        }

        return null;
    }

    /**
     * Resolve a scalar string attribute safely, defaulting to an empty string when absent.
     */
    private function resolveStringAttribute(Model $user, string $attribute): string
    {
        $value = $user->getAttribute($attribute);

        if (is_scalar($value)) {
            return (string) $value;
        }

        return '';
    }

    /**
     * Format a nullable datetime attribute into an ISO-8601 JSON timestamp string.
     */
    private function resolveTimestampAttribute(Model $user, string $attribute): ?string
    {
        $value = $user->getAttribute($attribute);

        if ($value instanceof CarbonInterface) {
            return $value->toJSON();
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if (is_string($value) && $value !== '') {
            return $value;
        }

        return null;
    }

    /**
     * Resolve assigned Spatie role names for the user.
     *
     * @return list<string>
     */
    private function resolveRoles(Model $user): array
    {
        if (! method_exists($user, 'getRoleNames')) {
            return [];
        }

        if (! $user->exists && ! $user->relationLoaded('roles')) {
            return [];
        }

        $roleNames = $user->getRoleNames();

        if (! $roleNames instanceof Collection) {
            return [];
        }

        return array_values(
            $roleNames
                ->map(static fn (mixed $role): string => is_scalar($role) ? (string) $role : '')
                ->filter(static fn (string $role): bool => $role !== '')
                ->all(),
        );
    }

    /**
     * Resolve all effective Spatie permission names (direct and role-based) for the user.
     *
     * @return list<string>
     */
    private function resolvePermissions(Model $user): array
    {
        if (! method_exists($user, 'getAllPermissions')) {
            return [];
        }

        if (! $user->exists && ! $user->relationLoaded('permissions') && ! $user->relationLoaded('roles')) {
            return [];
        }

        $permissions = $user->getAllPermissions();

        if (! $permissions instanceof Collection) {
            return [];
        }

        return array_values(
            $permissions
                ->map(static function (mixed $permission): string {
                    if (! $permission instanceof Model) {
                        return '';
                    }

                    $name = $permission->getAttribute('name');

                    return is_scalar($name) ? (string) $name : '';
                })
                ->filter(static fn (string $permission): bool => $permission !== '')
                ->unique()
                ->all(),
        );
    }

    /**
     * Count unread database notifications via the Notifiable relationship without hydrating models.
     */
    private function resolveUnreadNotificationsCount(Model $user): int
    {
        $attributes = $user->getAttributes();

        if (array_key_exists('unread_notifications_count', $attributes) && is_numeric($attributes['unread_notifications_count'])) {
            return max(0, (int) $attributes['unread_notifications_count']);
        }

        if (! $user->exists || $user->getKey() === null || ! method_exists($user, 'unreadNotifications')) {
            return 0;
        }

        $relation = $user->unreadNotifications();

        if (! $relation instanceof MorphMany) {
            return 0;
        }

        return $relation->count();
    }
}
