<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Shared\Enums\TextDirection;
use App\Shared\Localization\ActiveLanguageResolver;
use Illuminate\Http\Request;

it('prioritizes the query parameter over X-Locale header, session, cookie, and default language', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    Language::factory()->create(['code' => 'fr', 'name' => 'Français', 'direction' => TextDirection::Ltr]);
    Language::factory()->create(['code' => 'es', 'name' => 'Español', 'direction' => TextDirection::Ltr]);
    Language::factory()->create(['code' => 'de', 'name' => 'Deutsch', 'direction' => TextDirection::Ltr]);

    $request = Request::create(
        uri: '/questions?lang=de',
        method: 'GET',
        cookies: ['locale' => 'es'],
        server: ['HTTP_X_LOCALE' => 'en'],
    );
    $session = app('session.store');
    $session->put('locale', 'fr');
    $request->setLaravelSession($session);

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('de');
});

it('prioritizes the X-Locale header over session, cookie, and default language', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    Language::factory()->create(['code' => 'fr', 'name' => 'Français', 'direction' => TextDirection::Ltr]);
    Language::factory()->create(['code' => 'es', 'name' => 'Español', 'direction' => TextDirection::Ltr]);

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        cookies: ['locale' => 'es'],
        server: ['HTTP_X_LOCALE' => 'en'],
    );
    $session = app('session.store');
    $session->put('locale', 'fr');
    $request->setLaravelSession($session);

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('en');
});

it('prioritizes the session locale over cookie and default language', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->create(['code' => 'fr', 'name' => 'Français', 'direction' => TextDirection::Ltr]);
    Language::factory()->create(['code' => 'es', 'name' => 'Español', 'direction' => TextDirection::Ltr]);

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        cookies: ['locale' => 'es'],
    );
    $session = app('session.store');
    $session->put('locale', 'fr');
    $request->setLaravelSession($session);

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('fr');
});

it('resolves the cookie locale when query, header, and session sources are unavailable', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->create(['code' => 'es', 'name' => 'Español', 'direction' => TextDirection::Ltr]);

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        cookies: ['locale' => 'es'],
    );

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('es');
});

it('selects the default active language when no valid candidate is present', function (): void {
    $arabic = Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $request = Request::create('/questions', 'GET');
    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved)->toBe([
        'id' => $arabic->id,
        'code' => 'ar',
        'name' => 'العربية',
        'direction' => 'rtl',
        'is_default' => true,
    ]);
});

it('selects the first active language ordered by code when no active language is marked as default', function (): void {
    Language::factory()->create(['code' => 'fr', 'name' => 'Français', 'is_default' => false]);
    Language::factory()->english()->create();

    $request = Request::create('/questions', 'GET');
    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('en');
});

it('ignores invalid, inactive, blank, and non-string query values and falls through to the next valid source', function (mixed $invalidQueryValue): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    Language::factory()->inactive()->create(['code' => 'eo', 'name' => 'Esperanto']);

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        parameters: ['lang' => $invalidQueryValue],
        server: ['HTTP_X_LOCALE' => 'en'],
    );

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('en');
})->with([
    'unknown language code' => ['unknown'],
    'inactive language code' => ['eo'],
    'whitespace-only string' => ['   '],
    'array query payload' => [['ar']],
]);

it('ignores non-string session values and falls through to a valid cookie locale', function (mixed $invalidSessionValue): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        cookies: ['locale' => 'en'],
    );
    $session = app('session.store');
    $session->put('locale', $invalidSessionValue);
    $request->setLaravelSession($session);

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('en');
})->with([
    'integer value' => [123],
    'boolean value' => [true],
    'array value' => [['ar']],
]);

it('ignores the browser Accept-Language header during active language resolution', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $request = Request::create(
        uri: '/questions',
        method: 'GET',
        server: ['HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9'],
    );

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('ar');
});

it('normalizes whitespace and uppercase language codes across all candidate sources', function (string $source, string $rawCode): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $request = match ($source) {
        'query' => Request::create('/questions', 'GET', ['lang' => $rawCode]),
        'header' => Request::create('/questions', 'GET', server: ['HTTP_X_LOCALE' => $rawCode]),
        'cookie' => Request::create('/questions', 'GET', cookies: ['locale' => $rawCode]),
        'session' => (static function () use ($rawCode): Request {
            $req = Request::create('/questions', 'GET');
            $session = app('session.store');
            $session->put('locale', $rawCode);
            $req->setLaravelSession($session);

            return $req;
        })(),
    };

    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved['code'])->toBe('en');
})->with([
    'uppercase with spaces in query' => ['query', '  EN  '],
    'mixed case with tabs in X-Locale header' => ['header', "\tEn\n"],
    'uppercase with leading space in session' => ['session', ' EN'],
    'mixed case with trailing space in cookie' => ['cookie', 'eN  '],
]);

it('uses the configured Laravel fallback locale when no active languages exist', function (string $configuredLocale, string $configuredFallback, string $expectedCode, string $expectedDirection): void {
    Language::factory()->inactive()->create(['code' => 'eo', 'name' => 'Esperanto']);
    config()->set('app.locale', $configuredLocale);
    config()->set('app.fallback_locale', $configuredFallback);

    $request = Request::create('/questions?lang=en', 'GET');
    $resolved = app(ActiveLanguageResolver::class)->resolve($request);

    expect($resolved)->toBe([
        'id' => 0,
        'code' => $expectedCode,
        'name' => strtoupper($expectedCode),
        'direction' => $expectedDirection,
        'is_default' => true,
    ]);
})->with([
    'configured non-Arabic locale' => ['  FR ', 'en', 'fr', 'ltr'],
    'empty app.locale falling back to Arabic fallback_locale' => ['   ', ' AR ', 'ar', 'rtl'],
]);
