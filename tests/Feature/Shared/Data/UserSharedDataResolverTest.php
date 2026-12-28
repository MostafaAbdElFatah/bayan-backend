<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Data\UserSharedDataResolver;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Carbon\CarbonImmutable;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

afterEach(function (): void {
    DB::disableQueryLog();
});

it('returns null when no user is authenticated or the user is not an Eloquent model', function (): void {
    $resolver = new UserSharedDataResolver;
    $nonEloquentUser = new GenericUser(['id' => 1, 'name' => 'Generic']);

    expect($resolver->resolve(null))->toBeNull()
        ->and($resolver->resolve($nonEloquentUser))->toBeNull();
});

it('returns the expected safe frontend payload for an authenticated user', function (): void {
    $verifiedAt = CarbonImmutable::parse('2026-12-28 08:30:00', 'UTC');
    $user = User::factory()->create([
        'name' => 'Ahmad Researcher',
        'email' => 'ahmad@bayaan.test',
        'email_verified_at' => $verifiedAt,
        'is_active' => true,
    ]);
    $resolver = new UserSharedDataResolver;

    $payload = $resolver->resolve($user);

    expect($payload)->toBe([
        'id' => $user->id,
        'name' => 'Ahmad Researcher',
        'email' => 'ahmad@bayaan.test',
        'email_verified_at' => '2026-12-28T08:30:00.000000Z',
        'is_active' => true,
        'roles' => [],
        'permissions' => [],
        'unread_notifications_count' => 0,
    ]);
});

it('includes all assigned Spatie role names for the user', function (): void {
    $reviewerRole = Role::create(['name' => RoleName::Reviewer->value, 'guard_name' => 'web']);
    $translatorRole = Role::create(['name' => RoleName::Translator->value, 'guard_name' => 'web']);
    $user = User::factory()->create();
    $user->assignRole($reviewerRole, $translatorRole);
    $resolver = new UserSharedDataResolver;

    $payload = $resolver->resolve($user);

    expect($payload)->not->toBeNull()
        ->and($payload['roles'])->toEqualCanonicalizing([
            RoleName::Reviewer->value,
            RoleName::Translator->value,
        ]);
});

it('includes both role-based and directly assigned permissions without duplicates', function (): void {
    $submitQuestion = Permission::create(['name' => PermissionName::QuestionsSubmit->value, 'guard_name' => 'web']);
    $moderateAnswer = Permission::create(['name' => PermissionName::AnswersModerate->value, 'guard_name' => 'web']);
    $reviewTranslations = Permission::create(['name' => PermissionName::VersionsReviewTranslations->value, 'guard_name' => 'web']);
    Permission::create(['name' => PermissionName::RolesManage->value, 'guard_name' => 'web']);

    $reviewerRole = Role::create(['name' => RoleName::Reviewer->value, 'guard_name' => 'web']);
    $reviewerRole->givePermissionTo([$submitQuestion, $moderateAnswer]);

    $user = User::factory()->create();
    $user->assignRole($reviewerRole);
    $user->givePermissionTo([$moderateAnswer, $reviewTranslations]);
    $resolver = new UserSharedDataResolver;

    $payload = $resolver->resolve($user);

    expect($payload)->not->toBeNull()
        ->and($payload['permissions'])->toHaveCount(3)
        ->and($payload['permissions'])->toEqualCanonicalizing([
            PermissionName::QuestionsSubmit->value,
            PermissionName::AnswersModerate->value,
            PermissionName::VersionsReviewTranslations->value,
        ])
        ->and($payload['permissions'])->not->toContain(PermissionName::RolesManage->value);
});

it('counts only unread notifications belonging to the user and excludes read notifications', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 1,
        versionNumber: 1,
        submittedByName: 'First Author',
    ), ['database']);
    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'answer',
        versionableId: 2,
        versionNumber: 1,
        submittedByName: 'Second Author',
    ), ['database']);
    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'question_translation',
        versionableId: 3,
        versionNumber: 1,
        submittedByName: 'Third Author',
    ), ['database']);

    $user->unreadNotifications()->oldest()->firstOrFail()->markAsRead();

    $otherUser->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 99,
        versionNumber: 1,
        submittedByName: 'Other Author',
    ), ['database']);

    $resolver = new UserSharedDataResolver;

    $payload = $resolver->resolve($user);

    expect($payload)->not->toBeNull()
        ->and($payload['unread_notifications_count'])->toBe(2);
});

it('does not expose sensitive, internal, or loaded relationship attributes', function (): void {
    $permission = Permission::create(['name' => PermissionName::QuestionsSubmit->value, 'guard_name' => 'web']);
    $role = Role::create(['name' => RoleName::User->value, 'guard_name' => 'web']);
    $role->givePermissionTo($permission);

    $user = User::factory()->withTwoFactor()->create([
        'anonymized_at' => CarbonImmutable::parse('2026-12-27 12:00:00', 'UTC'),
    ]);
    $user->assignRole($role);
    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 5,
        versionNumber: 1,
        submittedByName: 'Contributor',
    ), ['database']);
    $user->load(['roles.permissions', 'permissions', 'notifications']);

    $resolver = new UserSharedDataResolver;

    $payload = $resolver->resolve($user);

    expect($payload)->not->toBeNull()
        ->and(array_keys($payload ?? []))->toBe([
            'id',
            'name',
            'email',
            'email_verified_at',
            'is_active',
            'roles',
            'permissions',
            'unread_notifications_count',
        ])
        ->and($payload)->not->toHaveKeys([
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'anonymized_at',
            'created_at',
            'updated_at',
            'notifications',
        ]);
});

it('handles missing optional and unpopulated user attributes without errors', function (): void {
    $unverifiedUser = User::factory()->unverified()->create();
    $unpersistedUser = new User;
    $resolver = new UserSharedDataResolver;

    $unverifiedPayload = $resolver->resolve($unverifiedUser);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $unpersistedPayload = $resolver->resolve($unpersistedUser);
    $unpersistedQueries = DB::getQueryLog();

    expect($unverifiedPayload)->not->toBeNull()
        ->and($unverifiedPayload['email_verified_at'])->toBeNull()
        ->and($unverifiedPayload['is_active'])->toBeTrue()
        ->and($unpersistedPayload)->toBe([
            'id' => null,
            'name' => '',
            'email' => '',
            'email_verified_at' => null,
            'is_active' => false,
            'roles' => [],
            'permissions' => [],
            'unread_notifications_count' => 0,
        ])
        ->and($unpersistedQueries)->toBe([]);
});
