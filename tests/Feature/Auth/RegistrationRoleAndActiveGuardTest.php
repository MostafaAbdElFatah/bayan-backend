<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Laravel\Fortify\Features;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Registration default Spatie role assignment and privilege-injection guard', function (): void {
    it('assigns only the default user Spatie role and baseline contributor permissions upon registration', function (): void {
        $this->skipUnlessFortifyHas(Features::registration());
        $this->seed(RoleAndPermissionSeeder::class);

        $response = $this->post(route('register.store'), [
            'name' => 'Amina Hassan',
            'email' => 'amina@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'amina@example.com')->firstOrFail();

        $this->assertModelExists($user);
        expect($user->is_active)->toBeTrue();
        expect($user->anonymized_at)->toBeNull();
        expect($user->getRoleNames()->values()->all())->toBe([RoleName::User->value]);
        expect($user->getDirectPermissions())->toHaveCount(0);
        expect($user->hasPermissionTo(PermissionName::QuestionsSubmit->value))->toBeTrue();
        expect($user->hasPermissionTo(PermissionName::CommentsCreate->value))->toBeTrue();
        expect($user->hasPermissionTo(PermissionName::AnswersSubmit->value))->toBeTrue();
        expect($user->hasPermissionTo(PermissionName::VersionsPropose->value))->toBeTrue();
        expect($user->hasPermissionTo(PermissionName::TranslationsSubmit->value))->toBeTrue();
        expect($user->hasPermissionTo(PermissionName::QuestionsPublish->value))->toBeFalse();
        expect($user->hasPermissionTo(PermissionName::RolesManage->value))->toBeFalse();
    });

    it('ensures the default user role exists and is assigned even when roles were not pre-seeded', function (): void {
        $this->skipUnlessFortifyHas(Features::registration());

        $response = $this->post(route('register.store'), [
            'name' => 'Unseeded Registration User',
            'email' => 'unseeded@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'unseeded@example.com')->firstOrFail();

        expect($user->getRoleNames()->values()->all())->toBe([RoleName::User->value]);
    });

    it('ignores injected role, roles, permissions, and account status fields during registration', function (): void {
        $this->skipUnlessFortifyHas(Features::registration());
        $this->seed(RoleAndPermissionSeeder::class);

        $response = $this->post(route('register.store'), [
            'name' => 'Privilege Injection Attempt',
            'email' => 'injected@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'role' => RoleName::SuperAdmin->value,
            'roles' => [RoleName::SuperAdmin->value, RoleName::Admin->value],
            'permissions' => [
                PermissionName::RolesManage->value,
                PermissionName::UsersManage->value,
                PermissionName::QuestionsPublish->value,
            ],
            'is_active' => false,
            'anonymized_at' => '2026-01-01T00:00:00Z',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'injected@example.com')->firstOrFail();

        expect($user->getRoleNames()->values()->all())->toBe([RoleName::User->value]);
        expect($user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Reviewer->value,
            RoleName::Translator->value,
        ]))->toBeFalse();
        expect($user->getDirectPermissions())->toHaveCount(0);
        expect($user->hasPermissionTo(PermissionName::RolesManage->value))->toBeFalse();
        expect($user->hasPermissionTo(PermissionName::QuestionsPublish->value))->toBeFalse();
        expect($user->is_active)->toBeTrue();
        expect($user->anonymized_at)->toBeNull();
    });

    it('returns 422 on invalid registration payloads without persisting a user or role assignment', function (): void {
        $this->skipUnlessFortifyHas(Features::registration());
        $this->seed(RoleAndPermissionSeeder::class);

        $response = $this->postJson(route('register.store'), [
            'name' => '',
            'email' => 'not-a-valid-email',
            'password' => 'short',
            'password_confirmation' => 'mismatched',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('model_has_roles', 0);
    });
});

describe('Deactivated and anonymized account login guard', function (): void {
    it('blocks deactivated users from signing in via the web login form even with a valid password', function (): void {
        $inactiveUser = User::factory()->inactive()->create([
            'email' => 'deactivated@example.com',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $inactiveUser->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => __('auth.account_inactive'),
            ]);

        $this->assertGuest();
    });

    it('returns 422 with the localized inactive message and blocks JSON login for anonymized accounts', function (): void {
        $anonymizedUser = User::factory()->anonymized()->create();

        $response = $this->postJson(route('login.store'), [
            'email' => $anonymizedUser->email,
            'password' => 'password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', __('auth.account_inactive'));

        $this->assertGuest();
    });

    it('does not disclose deactivation status when an invalid password is submitted for a deactivated account', function (): void {
        $inactiveUser = User::factory()->inactive()->create([
            'email' => 'hidden-status@example.com',
        ]);

        $response = $this->postJson(route('login.store'), [
            'email' => $inactiveUser->email,
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', __('auth.failed'));

        $this->assertGuest();
    });

    it('blocks deactivated users with two-factor authentication enabled before issuing a 2FA challenge session', function (): void {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $inactiveTwoFactorUser = User::factory()->withTwoFactor()->inactive()->create([
            'email' => 'inactive-2fa@example.com',
        ]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $inactiveTwoFactorUser->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'email' => __('auth.account_inactive'),
            ])
            ->assertSessionMissing('login.id');

        $this->assertGuest();
    });
});
