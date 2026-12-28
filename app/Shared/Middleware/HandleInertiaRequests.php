<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $activeLanguage = $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)
            ?? ResolveActiveLanguage::fallbackLocale();
        $availableLanguages = $request->attributes->get(ResolveActiveLanguage::AVAILABLE_LANGUAGES_ATTRIBUTE) ?? [];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $this->resolveUserPayload($request),
            ],
            'locale' => [
                'active' => $activeLanguage,
                'available' => $availableLanguages,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * Build the shared authenticated user payload including Spatie roles and permissions.
     *
     * @return array<string, mixed>|null
     */
    private function resolveUserPayload(Request $request): ?array
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        /** @var list<string> $roles */
        $roles = $user->getRoleNames()->values()->all();

        /** @var list<string> $permissions */
        $permissions = $user->getAllPermissions()
            ->map(static fn (Model $permission): string => (string) $permission->getAttribute('name'))
            ->values()
            ->all();

        $unreadNotificationsCount = DB::table('notifications')
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey())
            ->whereNull('read_at')
            ->count();

        return [
            ...$user->toArray(),
            'roles' => $roles,
            'permissions' => $permissions,
            'is_active' => (bool) $user->getAttribute('is_active'),
            'unread_notifications_count' => $unreadNotificationsCount,
        ];
    }
}
