<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\TextDirection;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware(['api', 'auth'])->get(
        '/api/v1/_test-protected-account',
        static fn () => response()->json(['status' => 'active']),
    );
});

it('allows an active user to access protected API and web endpoints', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $activeUser = User::factory()->create();

    $apiResponse = $this->actingAs($activeUser)
        ->getJson('/api/v1/_test-protected-account');
    $webResponse = $this->actingAs($activeUser)
        ->get(route('dashboard'));

    $apiResponse->assertOk()
        ->assertExactJson(['status' => 'active']);
    $webResponse->assertOk();
    $this->assertAuthenticatedAs($activeUser);
});

it('returns 403 with localized message and stable ACCOUNT_INACTIVE code on API requests for a deactivated user', function (
    string $requestedLocale,
    string $expectedMessage,
): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    Language::factory()->create([
        'code' => 'fr',
        'name' => 'Français',
        'direction' => TextDirection::Ltr,
    ]);
    $deactivatedUser = User::factory()->inactive()->create();

    $response = $this->actingAs($deactivatedUser)
        ->withHeaders(['X-Locale' => $requestedLocale])
        ->getJson('/api/v1/_test-protected-account');

    $response->assertForbidden()
        ->assertExactJson([
            'message' => $expectedMessage,
            'code' => 'ACCOUNT_INACTIVE',
        ]);
    $this->assertGuest();
})->with([
    'English locale' => ['en', 'Your account is deactivated.'],
    'Arabic locale' => ['ar', 'حسابك غير نشط حالياً.'],
    'untranslated active locale falling back to English' => ['fr', 'Your account is deactivated.'],
]);

it('returns 403 JSON when a deactivated user sends a web request expecting JSON', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $deactivatedUser = User::factory()->inactive()->create();

    $response = $this->actingAs($deactivatedUser)
        ->withHeaders(['X-Locale' => 'ar'])
        ->getJson(route('dashboard'));

    $response->assertForbidden()
        ->assertExactJson([
            'message' => 'حسابك غير نشط حالياً.',
            'code' => 'ACCOUNT_INACTIVE',
        ]);
    $this->assertGuest();
});

it('redirects a deactivated user to login with a localized error and invalidates the session on web requests', function (
    string $requestedLocale,
    string $expectedMessage,
): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $deactivatedUser = User::factory()->inactive()->create();

    $this->get(route('login'));
    $previousCsrfToken = session()->token();

    $response = $this->actingAs($deactivatedUser)
        ->withSession([
            'locale' => $requestedLocale,
            'sensitive_draft_payload' => 'must-be-cleared',
        ])
        ->get(route('dashboard'));

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => $expectedMessage])
        ->assertSessionMissing('sensitive_draft_payload');
    $this->assertGuest();
    expect(session()->token())->not->toBe($previousCsrfToken);
})->with([
    'English session locale' => ['en', 'Your account is deactivated.'],
    'Arabic session locale' => ['ar', 'حسابك غير نشط حالياً.'],
]);
