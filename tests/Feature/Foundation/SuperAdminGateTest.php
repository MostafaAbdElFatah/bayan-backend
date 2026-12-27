<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

describe('Gate::before active super-admin bypass', function (): void {
    beforeEach(function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Gate::define('foundation.test-ability', static fn (User $user): bool => false);
    });

    it('grants any ability to an active super-admin', function (): void {
        $superAdmin = User::factory()->superAdmin()->create();

        expect(Gate::forUser($superAdmin)->allows('foundation.test-ability'))->toBeTrue()
            ->and(Gate::forUser($superAdmin)->allows('foundation.unregistered-ability'))->toBeTrue();
    });

    it('does not bypass authorization for an inactive super-admin', function (): void {
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();

        expect(Gate::forUser($inactiveSuperAdmin)->allows('foundation.test-ability'))->toBeFalse()
            ->and(Gate::forUser($inactiveSuperAdmin)->allows('foundation.unregistered-ability'))->toBeFalse();
    });

    it('falls through to normal authorization for non-super-admin users', function (): void {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        expect(Gate::forUser($admin)->allows('foundation.test-ability'))->toBeFalse()
            ->and(Gate::forUser($user)->allows('foundation.test-ability'))->toBeFalse();
    });
});
