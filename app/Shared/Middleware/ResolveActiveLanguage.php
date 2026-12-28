<?php

declare(strict_types=1);

namespace App\Shared\Middleware;

use App\Shared\Localization\ActiveLanguageResolver;
use App\Shared\Localization\AvailableLanguageProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coordinate request localization by resolving and sharing the active and available languages.
 *
 * @phpstan-import-type LanguagePayload from AvailableLanguageProvider
 */
class ResolveActiveLanguage
{
    public const string ACTIVE_LANGUAGE_ATTRIBUTE = 'active_language';

    public const string AVAILABLE_LANGUAGES_ATTRIBUTE = 'available_languages';

    public const string SESSION_KEY = 'locale';

    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly AvailableLanguageProvider $availableLanguageProvider,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $available = $this->availableLanguageProvider->getAvailableLanguages();
        $active = $this->activeLanguageResolver->resolve($request, $available);

        $request->attributes->set(self::ACTIVE_LANGUAGE_ATTRIBUTE, $active);
        $request->attributes->set(self::AVAILABLE_LANGUAGES_ATTRIBUTE, $available);

        app()->setLocale($active['code']);

        $this->persistQueryLanguageToSession($request, $active, $available !== []);

        return $next($request);
    }

    /**
     * Return a safe fallback locale payload when no active languages are seeded yet.
     *
     * @return LanguagePayload
     */
    public static function fallbackLocale(): array
    {
        return ActiveLanguageResolver::fallbackLocale();
    }

    /**
     * Persist a valid query-selected language code into the session when session storage is active.
     *
     * @param  LanguagePayload  $active
     */
    private function persistQueryLanguageToSession(Request $request, array $active, bool $hasAvailableLanguages): void
    {
        if (! $hasAvailableLanguages || ! $request->hasSession()) {
            return;
        }

        $requestedQueryLang = $this->activeLanguageResolver->normalizeCode(
            $request->query(ActiveLanguageResolver::QUERY_PARAMETER),
        );

        if ($requestedQueryLang !== null && $requestedQueryLang === $this->activeLanguageResolver->normalizeCode($active['code'])) {
            $request->session()->put(self::SESSION_KEY, $active['code']);
        }
    }
}
