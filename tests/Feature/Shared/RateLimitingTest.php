<?php

use App\Features\Users\Models\User;
use App\Shared\Enums\RateLimiterType;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

test('rate limiter enum builds the expected middleware strings', function (RateLimiterType $limiter, string $expectedValue, string $expectedMiddleware) {
    expect($limiter->value)->toBe($expectedValue)
        ->and($limiter->middleware())->toBe($expectedMiddleware);
})->with([
    'public read' => [RateLimiterType::PUBLIC_READ, 'public-read', 'throttle:public-read'],
    'authenticated write' => [RateLimiterType::AUTHENTICATED_WRITE, 'authenticated-write', 'throttle:authenticated-write'],
    'auth' => [RateLimiterType::AUTH, 'auth', 'throttle:auth'],
]);

test('all named rate limiters are registered with unchanged per-minute limits', function (RateLimiterType $limiter, int $expectedMaxAttempts) {
    $callback = RateLimiter::limiter($limiter->value);

    expect($callback)->not->toBeNull();

    $request = Request::create('/test', 'GET', server: ['REMOTE_ADDR' => '192.0.2.10']);
    $limit = $callback($request);

    expect($limit)->toBeInstanceOf(Limit::class)
        ->and($limit->maxAttempts)->toBe($expectedMaxAttempts)
        ->and($limit->decaySeconds)->toBe(60);
})->with([
    'public read' => [RateLimiterType::PUBLIC_READ, 120],
    'authenticated write' => [RateLimiterType::AUTHENTICATED_WRITE, 30],
    'auth' => [RateLimiterType::AUTH, 6],
]);

test('user-scoped rate limiters isolate authenticated users from guest IP buckets', function (RateLimiterType $limiter) {
    $callback = RateLimiter::limiter($limiter->value);
    $user = User::factory()->make(['id' => 42]);

    $guestRequest = Request::create('/test', 'GET', server: ['REMOTE_ADDR' => '198.51.100.5']);
    $userRequest = Request::create('/test', 'GET', server: ['REMOTE_ADDR' => '198.51.100.5']);
    $userRequest->setUserResolver(fn (): User => $user);

    expect($callback($guestRequest)->key)->toBe('ip:198.51.100.5')
        ->and($callback($userRequest)->key)->toBe('user:42');
})->with([
    'public read' => [RateLimiterType::PUBLIC_READ],
    'authenticated write' => [RateLimiterType::AUTHENTICATED_WRITE],
]);

test('auth rate limiter normalizes email with IP and falls back to IP when email is missing', function () {
    $callback = RateLimiter::limiter(RateLimiterType::AUTH->value);

    $withEmail = Request::create('/login', 'POST', ['email' => '  USER@Example.COM '], server: ['REMOTE_ADDR' => '203.0.113.7']);
    $withoutEmail = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']);

    expect($callback($withEmail)->key)->toBe('user@example.com|203.0.113.7')
        ->and($callback($withoutEmail)->key)->toBe('203.0.113.7');
});

test('routes using enum middleware enforce the registered rate limit', function (RateLimiterType $limiter, int $maxAttempts) {
    $path = '/_test-rate-limit/'.$limiter->value;
    Route::middleware($limiter->middleware())->get($path, fn () => response()->noContent());

    foreach (range(1, $maxAttempts) as $attempt) {
        $this->get($path)->assertNoContent();
    }

    $this->get($path)->assertTooManyRequests();
})->with([
    'public read' => [RateLimiterType::PUBLIC_READ, 120],
    'authenticated write' => [RateLimiterType::AUTHENTICATED_WRITE, 30],
    'auth' => [RateLimiterType::AUTH, 6],
]);
