<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use App\Providers\AppServiceProvider;
use App\Providers\TelescopeServiceProvider;
use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Illuminate\Config\Repository;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Telescope local profiling and authorization', function (): void {
    it('grants the viewTelescope gate exclusively to active super-admin accounts', function (): void {
        $activeSuperAdmin = User::factory()->superAdmin()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        expect(Gate::allows('viewTelescope'))->toBeFalse()
            ->and(Gate::forUser($activeSuperAdmin)->allows('viewTelescope'))->toBeTrue()
            ->and(Gate::forUser($inactiveSuperAdmin)->allows('viewTelescope'))->toBeFalse()
            ->and(Gate::forUser($admin)->allows('viewTelescope'))->toBeFalse()
            ->and(Gate::forUser($user)->allows('viewTelescope'))->toBeFalse();
    });

    it('allows Telescope access in local environment and restricts non-local access to active super-admins', function (): void {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $guestRequest = Request::create('/telescope', 'GET');
        $adminRequest = Request::create('/telescope', 'GET');
        $adminRequest->setUserResolver(static fn (): User => $admin);
        $superAdminRequest = Request::create('/telescope', 'GET');
        $superAdminRequest->setUserResolver(static fn (): User => $superAdmin);

        expect(Telescope::check($guestRequest))->toBeFalse()
            ->and(Telescope::check($adminRequest))->toBeFalse()
            ->and(Telescope::check($superAdminRequest))->toBeTrue();

        try {
            app()->detectEnvironment(static fn (): string => 'local');

            expect(Telescope::check($guestRequest))->toBeTrue();
        } finally {
            app()->detectEnvironment(static fn (): string => 'testing');
        }
    });

    it('skips registering Telescope providers in production environment', function (): void {
        $productionApp = new Application(base_path());
        $productionApp->instance('config', new Repository([
            'app' => ['env' => 'production'],
            'telescope' => require config_path('telescope.php'),
        ]));
        $productionApp->instance('env', 'production');

        (new AppServiceProvider($productionApp))->register();

        expect($productionApp->getProviders(TelescopeServiceProvider::class))->toBeEmpty();
    });

    it('provisions Telescope storage tables and keeps Debugbar isolated from Telescope and automated tests', function (): void {
        expect(Schema::hasTable('telescope_entries'))->toBeTrue()
            ->and(Schema::hasTable('telescope_entries_tags'))->toBeTrue()
            ->and(Schema::hasTable('telescope_monitoring'))->toBeTrue()
            ->and(config('telescope.ignore_paths'))->toContain('_debugbar*')
            ->and(config('debugbar.except'))->toContain('telescope*')
            ->and(app(LaravelDebugbar::class)->isEnabled())->toBeFalse();
    });

    it('hides sensitive credentials, connection URLs, and MFA tokens from Telescope request logging outside local', function (): void {
        expect(Telescope::$hiddenRequestParameters)->toContain(
            '_token',
            'current_password',
            'connection_url',
            'code',
            'recovery_code',
            'credential',
        );
    });
});
