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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

final class DeactivateOrAnonymizeUser
{
    private const string ANONYMIZED_DISPLAY_NAME = 'Anonymized User';

    public function __construct(
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Deactivate and anonymize a user account when historical records exist, or hard-delete clean accounts.
     *
     * Acquires row-level `FOR UPDATE` locks across the target user and all active super-admin accounts in a
     * single deterministic primary-key (`id ASC`) query to prevent concurrent AB-BA deadlocks and administrative
     * lockout (LastSuperAdminProtectedException), detaches Spatie roles/permissions, revokes Sanctum API tokens,
     * passkeys, sessions, and password-reset tokens, and either scrubs PII (`is_active = false`, soft-deletes)
     * or permanently force-deletes the user row when zero authored/translated/reviewed records reference it.
     *
     * @throws LastSuperAdminProtectedException
     * @throws ModelNotFoundException<User>
     */
    public function handle(User $targetUser): bool
    {
        $anonymizedPasswordHash = Hash::make(Str::password(64));

        return DB::transaction(function () use ($targetUser, $anonymizedPasswordHash): bool {
            $lockedUser = $this->lockTargetAndGuardLastSuperAdmin($targetUser->id);

            $originalEmail = $lockedUser->email;

            $lockedUser->syncRoles([]);
            $lockedUser->syncPermissions([]);
            $this->permissionRegistrar->forgetCachedPermissions();

            $lockedUser->tokens()->delete();
            DB::table('passkeys')->where('user_id', $lockedUser->id)->delete();
            DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            DB::table('password_reset_tokens')->where('email', $originalEmail)->delete();
            $lockedUser->notifications()->delete();

            if (! $this->hasHistoricalRecords($lockedUser->id)) {
                $lockedUser->forceDelete();

                return false;
            }

            $lockedUser->forceFill([
                'name' => self::ANONYMIZED_DISPLAY_NAME,
                'email' => sprintf(
                    'anonymized-%d-%s@anonymized.invalid',
                    $lockedUser->id,
                    Str::lower(Str::ulid()->toString()),
                ),
                'email_verified_at' => null,
                'password' => $anonymizedPasswordHash,
                'remember_token' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'is_active' => false,
            ])->save();

            $lockedUser->delete();

            $targetUser->setRawAttributes($lockedUser->getAttributes(), true);

            return true;
        });
    }

    /**
     * Lock the target user and all active super-admin accounts in one ascending primary-key query,
     * ensuring the last active super-admin cannot be deactivated, anonymized, or deleted.
     *
     * @throws LastSuperAdminProtectedException
     * @throws ModelNotFoundException<User>
     */
    private function lockTargetAndGuardLastSuperAdmin(int $targetUserId): User
    {
        $superAdminRoleExists = Role::query()
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', 'web')
            ->exists();

        /** @var Collection<int, User> $lockedUsers */
        $lockedUsers = User::query()
            ->where(static function (Builder $query) use ($targetUserId, $superAdminRoleExists): void {
                $query->whereKey($targetUserId);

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

        $lockedTarget = $lockedUsers->firstWhere('id', $targetUserId);

        if (! $lockedTarget instanceof User) {
            throw (new ModelNotFoundException)->setModel(User::class, [$targetUserId]);
        }

        if (! $superAdminRoleExists) {
            return $lockedTarget;
        }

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

        return $lockedTarget;
    }

    /**
     * Determine whether any authored, translated, or reviewed domain records reference the given user ID.
     */
    private function hasHistoricalRecords(int $userId): bool
    {
        return $this->tableReferencesUser('questions', ['user_id', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('question_translations', ['translated_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('answers', ['user_id', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('answer_translations', ['translated_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('response_methodology_step_translations', ['translated_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('category_translations', ['translated_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('tag_translations', ['translated_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('comments', ['user_id'], $userId)
            || $this->tableReferencesUser('versions', ['submitted_by', 'reviewed_by'], $userId)
            || $this->tableReferencesUser('version_comments', ['user_id'], $userId);
    }

    /**
     * Check whether a table has at least one row matching the user ID in any of the given foreign-key columns.
     *
     * @param  non-empty-list<string>  $columns
     */
    private function tableReferencesUser(string $table, array $columns, int $userId): bool
    {
        $query = DB::table($table);
        $firstColumn = array_shift($columns);
        $query->where($firstColumn, $userId);

        foreach ($columns as $column) {
            $query->orWhere($column, $userId);
        }

        return $query->exists();
    }
}
