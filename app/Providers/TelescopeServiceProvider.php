<?php

declare(strict_types=1);

namespace App\Providers;

use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Sensitive request body fields hidden from Telescope persistence outside local development.
     *
     * @var list<string>
     */
    public const array HIDDEN_REQUEST_PARAMETERS = [
        '_token',
        'current_password',
        'connection_url',
        'code',
        'recovery_code',
        'credential',
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        $isLocal = $this->app->environment('local');

        Telescope::filter(function (IncomingEntry $entry) use ($isLocal): bool {
            return $isLocal ||
                   $entry->isReportableException() ||
                   $entry->isFailedRequest() ||
                   $entry->isFailedJob() ||
                   $entry->isScheduledTask() ||
                   $entry->hasMonitoredTag();
        });
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        if ($this->app->environment('local')) {
            return;
        }

        Telescope::hideRequestParameters(self::HIDDEN_REQUEST_PARAMETERS);

        Telescope::hideRequestHeaders([
            'authorization',
            'cookie',
            'set-cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define(
            'viewTelescope',
            static function (?User $user = null, mixed $requestUser = null): bool {
                $resolvedUser = $requestUser instanceof User ? $requestUser : $user;

                return $resolvedUser instanceof User
                    && $resolvedUser->isActive()
                    && $resolvedUser->hasRole(RoleName::SuperAdmin->value);
            },
        );
    }
}
