<?php

declare(strict_types=1);

use App\Features\Dbml\Middleware\EnsureLocalDbmlEnvironment;
use App\Shared\Middleware\EnsureUserIsActive;
use App\Shared\Middleware\HandleAppearance;
use App\Shared\Middleware\HandleInertiaRequests;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: [__DIR__.'/../routes/api.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withCommands([
        __DIR__.'/../app/Shared/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'locale']);

        $middleware->prependToPriorityList(
            before: StartSession::class,
            prepend: EnsureLocalDbmlEnvironment::class,
        );

        $middleware->appendToPriorityList(
            after: StartSession::class,
            append: ResolveActiveLanguage::class,
        );

        $middleware->appendToPriorityList(
            after: Authenticate::class,
            append: EnsureUserIsActive::class,
        );

        $middleware->web(append: [
            ResolveActiveLanguage::class,
            EnsureUserIsActive::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(append: [
            ResolveActiveLanguage::class,
            EnsureUserIsActive::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
