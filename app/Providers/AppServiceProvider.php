<?php

declare(strict_types=1);

namespace App\Providers;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Auth\Policies\RolePolicy;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\RateLimiterType;
use App\Shared\Enums\RoleName;
use App\Shared\Services\FeaturePageViewFinder;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local', 'testing') && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTrustedProxies();
        $this->configureInertiaViewFinder();
        $this->configureMorphMap();
        $this->configurePolicies();
        $this->configureSuperAdminGate();
        $this->configureApiDocsGate();
        $this->configureRateLimiting();
    }

    /**
     * Bind the feature-aware Inertia page view finder for `<feature>/<page>` and `<feature>` conventions.
     */
    protected function configureInertiaViewFinder(): void
    {
        $this->app->bind('inertia.view-finder', static function (Application $app): FeaturePageViewFinder {
            $config = $app->make(ConfigRepository::class);
            $files = $app->make(Filesystem::class);
            /** @var array<int, string> $paths */
            $paths = $config->get('inertia.pages.paths', [resource_path('js/features')]);
            /** @var array<int, string> $extensions */
            $extensions = $config->get('inertia.pages.extensions', ['tsx', 'ts', 'jsx', 'js']);

            return new FeaturePageViewFinder($files, $paths, $extensions);
        });
    }

    /**
     * Bind explicit policies for third-party models outside `App\Features\*\Models`.
     */
    protected function configurePolicies(): void
    {
        Gate::policy(Role::class, RolePolicy::class);
    }

    /**
     * Grant active super-admin accounts universal authorization bypass.
     */
    protected function configureSuperAdminGate(): void
    {
        Gate::before(static fn (mixed $user, string $ability): ?bool => $user instanceof User
            && $user->isActive()
            && $user->hasRole(RoleName::SuperAdmin->value)
                ? true
                : null);
    }

    /**
     * Restrict non-local Scramble API documentation access strictly to active super-admins.
     */
    protected function configureApiDocsGate(): void
    {
        Gate::define(
            'viewApiDocs',
            static fn (?User $user = null): bool => $user instanceof User
                && $user->isActive()
                && $user->hasRole(RoleName::SuperAdmin->value),
        );
    }

    /**
     * Enforce immutable morph map aliases for polymorphic RBAC, category, and version relations.
     */
    protected function configureMorphMap(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'question' => Question::class,
            'answer' => Answer::class,
            'comment' => Comment::class,
            'methodology_step' => ResponseMethodologyStep::class,
            'question_translation' => QuestionTranslation::class,
            'answer_translation' => AnswerTranslation::class,
            'category_translation' => CategoryTranslation::class,
            'tag_translation' => TagTranslation::class,
            'methodology_step_translation' => ResponseMethodologyStepTranslation::class,
        ]);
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
     * Trust configured upstream reverse proxies for forwarded scheme/host headers.
     */
    protected function configureTrustedProxies(): void
    {
        $trustedProxies = config('app.trusted_proxies');

        if (! is_string($trustedProxies) || trim($trustedProxies) === '') {
            return;
        }

        $proxies = trim($trustedProxies) === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));

        if ($proxies !== []) {
            TrustProxies::at($proxies);
        }
    }

    /**
     * Configure application rate limiters.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for(RateLimiterType::PUBLIC_READ->value, function (Request $request): Limit {
            $user = $request->user() ?? $request->user('sanctum');

            return Limit::perMinute(120)->by(
                $user !== null ? 'user:'.$user->id : 'ip:'.$request->ip(),
            );
        });

        RateLimiter::for(RateLimiterType::AUTHENTICATED_WRITE->value, function (Request $request): Limit {
            $user = $request->user() ?? $request->user('sanctum');

            return Limit::perMinute(30)->by(
                $user !== null ? 'user:'.$user->id : 'ip:'.$request->ip(),
            );
        });

        RateLimiter::for(RateLimiterType::AUTH->value, function (Request $request): Limit {
            $email = $request->string('email')->trim()->lower()->toString();
            $key = $email !== ''
                ? Str::transliterate($email.'|'.$request->ip())
                : (string) $request->ip();

            return Limit::perMinute(6)->by($key);
        });
    }
}
