<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

it('stores the active locale on the application and shares active and available languages on request attributes', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();

    Route::middleware('web')->get('/_test-localization-attributes', static function (Request $request) {
        return response()->json([
            'app_locale' => app()->getLocale(),
            'active' => $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE),
            'available' => $request->attributes->get(ResolveActiveLanguage::AVAILABLE_LANGUAGES_ATTRIBUTE),
        ]);
    });

    $response = $this->withHeaders(['X-Locale' => 'en'])->getJson('/_test-localization-attributes');

    $response->assertOk()
        ->assertExactJson([
            'app_locale' => 'en',
            'active' => [
                'id' => $english->id,
                'code' => 'en',
                'name' => 'English',
                'direction' => 'ltr',
                'is_default' => false,
            ],
            'available' => [
                [
                    'id' => $arabic->id,
                    'code' => 'ar',
                    'name' => 'العربية',
                    'direction' => 'rtl',
                    'is_default' => true,
                ],
                [
                    'id' => $english->id,
                    'code' => 'en',
                    'name' => 'English',
                    'direction' => 'ltr',
                    'is_default' => false,
                ],
            ],
        ]);
});

it('saves a valid normalized query-selected locale into the session', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $response = $this->get('/?lang=%20EN%20');

    $response->assertOk()
        ->assertSessionHas(ResolveActiveLanguage::SESSION_KEY, 'en');
});

it('does not write invalid or inactive query language codes into the session', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    Language::factory()->inactive()->create(['code' => 'eo', 'name' => 'Esperanto']);

    $invalidResponse = $this->withSession([ResolveActiveLanguage::SESSION_KEY => 'en'])
        ->get('/?lang=unknown');
    $inactiveResponse = $this->withSession([ResolveActiveLanguage::SESSION_KEY => 'en'])
        ->get('/?lang=eo');

    $invalidResponse->assertOk()
        ->assertSessionHas(ResolveActiveLanguage::SESSION_KEY, 'en');
    $inactiveResponse->assertOk()
        ->assertSessionHas(ResolveActiveLanguage::SESSION_KEY, 'en');
});

it('does not write a query locale into the session when no active languages exist', function (): void {
    config()->set('app.locale', 'en');

    $response = $this->get('/?lang=en');

    $response->assertOk()
        ->assertSessionMissing(ResolveActiveLanguage::SESSION_KEY);
});

it('executes after session initialization and encrypted cookie decryption on web routes and before auth redirects', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $cookieResponse = $this->withCookie(ResolveActiveLanguage::SESSION_KEY, 'en')
        ->get('/');
    $guestProtectedResponse = $this->get('/dashboard?lang=en');

    $cookieResponse->assertOk();
    expect(app()->getLocale())->toBe('en');
    $guestProtectedResponse->assertRedirect(route('login'))
        ->assertSessionHas(ResolveActiveLanguage::SESSION_KEY, 'en');
});

it('resolves active locale before EnsureUserIsActive handles deactivated users', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $inactiveUser = User::factory()->inactive()->create();
    $capturedLocale = null;

    Route::middleware('api')->get('/api/v1/_test-inactive-order', static function () use (&$capturedLocale) {
        $capturedLocale = app()->getLocale();

        return response()->json(['ok' => true]);
    });

    $response = $this->actingAs($inactiveUser)
        ->withHeaders(['X-Locale' => 'en'])
        ->getJson('/api/v1/_test-inactive-order');

    $response->assertForbidden();
    expect(app()->getLocale())->toBe('en')
        ->and($capturedLocale)->toBeNull();
});

it('resolves languages on stateless API routes without initializing a session', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    Route::middleware('api')->get('/api/v1/_test-stateless-locale', static function (Request $request) {
        return response()->json([
            'has_session' => $request->hasSession(),
            'app_locale' => app()->getLocale(),
            'active_code' => $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['code'] ?? null,
        ]);
    });

    $response = $this->getJson('/api/v1/_test-stateless-locale?lang=en');

    $response->assertOk()
        ->assertExactJson([
            'has_session' => false,
            'app_locale' => 'en',
            'active_code' => 'en',
        ]);
});
