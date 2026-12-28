<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the active language from request/session/cookie against active languages in storage.
 */
class ResolveActiveLanguage
{
    public const string ACTIVE_LANGUAGE_ATTRIBUTE = 'active_language';

    public const string AVAILABLE_LANGUAGES_ATTRIBUTE = 'available_languages';

    public const string SESSION_KEY = 'locale';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $available = $this->loadAvailableLanguages();
        $active = $this->selectActiveLanguage($request, $available);

        $request->attributes->set(self::ACTIVE_LANGUAGE_ATTRIBUTE, $active);
        $request->attributes->set(self::AVAILABLE_LANGUAGES_ATTRIBUTE, $available);

        app()->setLocale($active['code']);

        $requestedQueryLang = $this->normalizeCode($request->query('lang'));

        if ($requestedQueryLang !== null && $requestedQueryLang === $active['code'] && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $active['code']);
        }

        return $next($request);
    }

    /**
     * Return a safe fallback locale payload when no active languages are seeded yet.
     *
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}
     */
    public static function fallbackLocale(): array
    {
        $configured = config('app.locale', 'en');
        $code = is_string($configured) && $configured !== '' ? strtolower($configured) : 'en';

        return [
            'id' => 0,
            'code' => $code,
            'name' => strtoupper($code),
            'direction' => $code === 'ar' ? 'rtl' : 'ltr',
            'is_default' => true,
        ];
    }

    /**
     * Load active languages ordered with the default language first.
     *
     * @return list<array{id: int, code: string, name: string, direction: string, is_default: bool}>
     */
    private function loadAvailableLanguages(): array
    {
        return Cache::rememberForever(
            'languages.active',
            function (): array {
                $rows = DB::table('languages')
                    ->where('is_active', true)
                    ->orderByDesc('is_default')
                    ->orderBy('code')
                    ->get(['id', 'code', 'name', 'direction', 'is_default']);

                return $rows->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'code' => (string) $row->code,
                    'name' => (string) $row->name,
                    'direction' => (string) $row->direction,
                    'is_default' => (bool) $row->is_default,
                ])->all();
            }
        );
    }

    /**
     * Select the active language for the current request, falling back to the default active language.
     *
     * @param  list<array{id: int, code: string, name: string, direction: string, is_default: bool}>  $available
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}
     */
    private function selectActiveLanguage(Request $request, array $available): array
    {
        if ($available === []) {
            return self::fallbackLocale();
        }

        $candidates = [
            $this->normalizeCode($request->query('lang')),
            $this->normalizeCode($request->header('X-Locale')),
            $request->hasSession() ? $this->normalizeCode($request->session()->get(self::SESSION_KEY)) : null,
            $this->normalizeCode($request->cookie(self::SESSION_KEY)),
        ];

        foreach ($candidates as $candidate) {
            if ($candidate === null) {
                continue;
            }

            foreach ($available as $language) {
                if ($language['code'] === $candidate) {
                    return $language;
                }
            }
        }

        foreach ($available as $language) {
            if ($language['is_default']) {
                return $language;
            }
        }

        return $available[0];
    }

    /**
     * Normalize a locale candidate value to a trimmed lowercase string or null.
     */
    private function normalizeCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = strtolower(trim($value));

        return $normalized !== '' ? $normalized : null;
    }
}
