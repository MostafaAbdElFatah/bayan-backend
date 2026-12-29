<?php

declare(strict_types=1);

namespace App\Features\Users\Actions;

use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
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
     * Locks active super-admin rows in deterministic primary-key order to prevent concurrent administrative
     * lockout (LastSuperAdminProtectedException), detaches all Spatie roles and direct permissions, revokes
     * passkeys/sessions/password-reset tokens, and either scrubs PII (`is_active = false`, soft-deletes via `deleted_at`)
     * or permanently force-deletes the user row when zero authored/translated/reviewed records reference it.
     *
     * @throws LastSuperAdminProtectedException
     * @throws ModelNotFoundException<User>
     */
    public function handle(User $targetUser): bool
    {
        return DB::transaction(function () use ($targetUser): bool {
            $lockedUser = User::query()
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedUser instanceof User) {
                throw (new ModelNotFoundException)->setModel(User::class, [$targetUser->id]);
            }

            $this->guardLastActiveSuperAdmin($lockedUser);

            $originalEmail = $lockedUser->email;

            $lockedUser->syncRoles([]);
            $lockedUser->syncPermissions([]);
            $this->permissionRegistrar->forgetCachedPermissions();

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
                'password' => Str::password(64),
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
     * Prevent deactivating, anonymizing, or deleting the last remaining active super-admin account.
     *
     * @throws LastSuperAdminProtectedException
     */
    private function guardLastActiveSuperAdmin(User $lockedUser): void
    {
        $superAdminRoleExists = Role::query()
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', 'web')
            ->exists();

        if (! $superAdminRoleExists) {
            return;
        }

        /** @var list<int> $activeSuperAdminIds */
        $activeSuperAdminIds = User::query()
            ->where('is_active', true)
            ->role(RoleName::SuperAdmin->value, 'web')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if (in_array($lockedUser->id, $activeSuperAdminIds, true) && count($activeSuperAdminIds) <= 1) {
            throw new LastSuperAdminProtectedException($lockedUser->id);
        }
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
