<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Middleware\HandleInertiaRequests;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Inertia\AlwaysProp;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

it('shares the configured application name on Inertia responses', function (): void {
    config()->set('app.name', 'Bayaan Knowledge Platform');

    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('name', 'Bayaan Knowledge Platform'),
        );
});

it('shares null for auth.user when the visitor is a guest', function (): void {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', null),
        );
});

it('shares the resolved authenticated user payload without sensitive attributes', function (): void {
    $rolePermission = Permission::create(['name' => PermissionName::AnswersModerate->value, 'guard_name' => 'web']);
    $directPermission = Permission::create(['name' => PermissionName::QuestionsSubmit->value, 'guard_name' => 'web']);
    $reviewerRole = Role::create(['name' => RoleName::Reviewer->value, 'guard_name' => 'web']);
    $reviewerRole->givePermissionTo($rolePermission);

    $verifiedAt = CarbonImmutable::parse('2026-12-28 09:00:00', 'UTC');
    $user = User::factory()->withTwoFactor()->create([
        'name' => 'Sara Reviewer',
        'email' => 'sara@bayaan.test',
        'email_verified_at' => $verifiedAt,
        'is_active' => true,
    ]);
    $user->assignRole($reviewerRole);
    $user->givePermissionTo($directPermission);

    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 10,
        versionNumber: 1,
        submittedByName: 'Author One',
    ), ['database']);
    $user->notifyNow(new SubmissionQueuedForReviewNotification(
        versionableType: 'answer',
        versionableId: 11,
        versionNumber: 1,
        submittedByName: 'Author Two',
    ), ['database']);
    $user->unreadNotifications()->oldest()->firstOrFail()->markAsRead();

    $response = $this->actingAs($user)->get(route('dashboard'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.name', 'Sara Reviewer')
            ->where('auth.user.email', 'sara@bayaan.test')
            ->where('auth.user.email_verified_at', '2026-12-28T09:00:00.000000Z')
            ->where('auth.user.is_active', true)
            ->where('auth.user.roles', [RoleName::Reviewer->value])
            ->where('auth.user.unread_notifications_count', 1)
            ->where('auth.user.permissions', fn ($permissions): bool => collect($permissions)->all() !== []
                && collect($permissions)->contains(PermissionName::AnswersModerate->value)
                && collect($permissions)->contains(PermissionName::QuestionsSubmit->value)
                && collect($permissions)->count() === 2)
            ->missing('auth.user.password')
            ->missing('auth.user.remember_token')
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes')
            ->missing('auth.user.two_factor_confirmed_at')
            ->missing('auth.user.anonymized_at'),
        );
});

it('shares the active locale and available languages resolved by ResolveActiveLanguage', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();

    $response = $this->withHeaders(['X-Locale' => 'en'])->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale.active', [
                'id' => $english->id,
                'code' => 'en',
                'name' => 'English',
                'direction' => 'ltr',
                'is_default' => false,
            ])
            ->where('locale.available', [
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
            ]),
        );
});

it('falls back to the configured application locale and an empty available list when request attributes are missing', function (): void {
    config()->set('app.locale', 'ar');
    $request = Request::create('/_test-inertia-fallback', 'GET');
    $middleware = app(HandleInertiaRequests::class);

    $shared = $middleware->share($request);

    expect($shared['locale'])->toBe([
        'active' => [
            'id' => 0,
            'code' => 'ar',
            'name' => 'AR',
            'direction' => 'rtl',
            'is_default' => true,
        ],
        'available' => [],
    ]);
});

it('defaults sidebarOpen to true when the sidebar_state cookie is missing', function (): void {
    $response = $this->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarOpen', true),
        );
});

it('shares sidebarOpen as true when the sidebar_state cookie is "true"', function (): void {
    $response = $this->withUnencryptedCookie('sidebar_state', 'true')
        ->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarOpen', true),
        );
});

it('shares sidebarOpen as false when the sidebar_state cookie has any value other than "true"', function (string $cookieValue): void {
    $response = $this->withUnencryptedCookie('sidebar_state', $cookieValue)
        ->get(route('home'));

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarOpen', false),
        );
})->with([
    'boolean false string' => ['false'],
    'numeric zero string' => ['0'],
    'numeric one string' => ['1'],
    'closed label' => ['closed'],
    'empty string' => [''],
]);

it('preserves parent Inertia shared validation errors alongside application props', function (): void {
    $errorBag = new ViewErrorBag;
    $errorBag->put('default', new MessageBag(['email' => ['The email field is required.']]));

    $session = app('session.store');
    $session->put('errors', $errorBag);

    $request = Request::create('/_test-parent-props', 'GET');
    $request->setLaravelSession($session);
    $middleware = app(HandleInertiaRequests::class);

    $shared = $middleware->share($request);
    /** @var AlwaysProp $errorsProp */
    $errorsProp = $shared['errors'];
    $resolvedErrors = (array) $errorsProp();

    expect($shared)->toHaveKeys(['errors', 'name', 'auth', 'locale', 'sidebarOpen'])
        ->and($errorsProp)->toBeInstanceOf(AlwaysProp::class)
        ->and($resolvedErrors)->toBe(['email' => 'The email field is required.']);
});

it('delivers parent Inertia validation errors on redirected Inertia responses', function (): void {
    $response = $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), []);

    $response->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('errors.email')
            ->hasAll(['name', 'auth', 'locale', 'sidebarOpen']),
        );
});

it('renders matching root html lang and dir attributes for RTL and LTR active languages', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    $arabicResponse = $this->get(route('home', ['lang' => 'ar']));
    $arabicResponse->assertOk()
        ->assertSee('<html lang="ar" dir="rtl"', false);

    $englishResponse = $this->get(route('home', ['lang' => 'en']));
    $englishResponse->assertOk()
        ->assertSee('<html lang="en" dir="ltr"', false);
});
