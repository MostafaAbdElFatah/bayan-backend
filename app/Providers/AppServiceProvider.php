<?php

namespace App\Providers;

use App\Shared\Enums\RateLimiterType;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure application rate limiters.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for(RateLimiterType::PUBLIC_READ->value, fn (Request $request): Limit => Limit::perMinute(120)->by(
            $request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip(),
        ));

        RateLimiter::for(RateLimiterType::AUTHENTICATED_WRITE->value, fn (Request $request): Limit => Limit::perMinute(30)->by(
            $request->user() !== null ? 'user:'.$request->user()->id : 'ip:'.$request->ip(),
        ));

        RateLimiter::for(RateLimiterType::AUTH->value, function (Request $request): Limit {
            $email = $request->string('email')->trim()->lower()->toString();
            $key = $email !== ''
                ? Str::transliterate($email.'|'.$request->ip())
                : (string) $request->ip();

            return Limit::perMinute(6)->by($key);
        });
    }
}
