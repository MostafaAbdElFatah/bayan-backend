<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use App\Shared\Data\UserSharedDataResolver;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    private const string SIDEBAR_COOKIE = 'sidebar_state';

    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly UserSharedDataResolver $userSharedDataResolver,
    ) {}

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn (): array => [
                'user' => $this->userSharedDataResolver->resolve($request->user()),
            ],
            'locale' => $this->resolveLocaleData($request),
            'sidebarOpen' => $this->isSidebarOpen($request),
        ];
    }

    /**
     * Read localization props populated on the request attributes by ResolveActiveLanguage.
     *
     * @return array{active: mixed, available: mixed}
     */
    private function resolveLocaleData(Request $request): array
    {
        return [
            'active' => $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)
                ?? ResolveActiveLanguage::fallbackLocale(),
            'available' => $request->attributes->get(ResolveActiveLanguage::AVAILABLE_LANGUAGES_ATTRIBUTE) ?? [],
        ];
    }

    /**
     * Determine whether the sidebar is open from the sidebar state cookie.
     */
    private function isSidebarOpen(Request $request): bool
    {
        return ! $request->hasCookie(self::SIDEBAR_COOKIE)
            || $request->cookie(self::SIDEBAR_COOKIE) === 'true';
    }
}
