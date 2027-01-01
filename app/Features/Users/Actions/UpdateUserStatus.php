<?php

declare(strict_types=1);

namespace App\Features\Users\Actions;

use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

final class UpdateUserStatus
{
    /**
     * Update a user's `is_active` state inside a row-locked transaction, enforcing last-`super-admin`
     * lockout protection (`409`) and revoking active sessions and tokens on deactivation.
     *
     * @throws LastSuperAdminProtectedException
     */
    public function handle(User $actor, User $targetUser, bool $isActive): User
    {
        Gate::forUser($actor)->authorize('updateStatus', $targetUser);

        return DB::transaction(static function () use ($targetUser, $isActive): User {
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

            if (! $isActive && $superAdminRoleExists) {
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

            $lockedTarget->forceFill([
                'is_active' => $isActive,
            ])->save();

            if (! $isActive) {
                DB::table('sessions')->where('user_id', $lockedTarget->id)->delete();
                $lockedTarget->tokens()->delete();
            }

            return $lockedTarget->load(['roles.permissions', 'permissions']);
        });
    }
}
