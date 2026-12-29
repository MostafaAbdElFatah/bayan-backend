<?php

declare(strict_types=1);

namespace App\Shared\Localization;

use App\Shared\Enums\TextDirection;
use Illuminate\Http\Request;

/**
 * Resolve the active language for an incoming HTTP request using deterministic source precedence.
 *
 * @phpstan-import-type LanguagePayload from AvailableLanguageProvider
 */
class ActiveLanguageResolver
{
    public const string QUERY_PARAMETER = 'lang';

    public const string HEADER_NAME = 'X-Locale';

    public const string ACCEPT_LANGUAGE_HEADER = 'Accept-Language';

    public const string LOCALE_STORAGE_KEY = 'locale';

    /**
     * Right-to-left ISO language codes used when resolving configuration-only fallback locales.
     *
     * @var list<string>
     */
    private const array RTL_LANGUAGE_CODES = [
        'ar',
        'fa',
        'ur',
        'he',
        'ps',
        'sd',
        'ug',
        'yi',
        'ckb',
        'dv',
    ];

    public function __construct(
        private readonly AvailableLanguageProvider $availableLanguageProvider,
    ) {}

    /**
     * Resolve the active language payload for the current request.
     *
     * @param  list<LanguagePayload>|null  $availableLanguages
     * @return LanguagePayload
     */
    public function resolve(Request $request, ?array $availableLanguages = null): array
    {
        $available = $availableLanguages ?? $this->availableLanguageProvider->getAvailableLanguages();

        if ($available === []) {
            return self::fallbackLocale();
        }

        /** @var array<string, LanguagePayload> $languagesByCode */
        $languagesByCode = [];
        $defaultLanguage = null;

        foreach ($available as $language) {
            $normalizedLanguageCode = $this->normalizeCode($language['code']);

            if ($normalizedLanguageCode !== null) {
                $languagesByCode[$normalizedLanguageCode] = $language;
            }

            if ($defaultLanguage === null && $language['is_default']) {
                $defaultLanguage = $language;
            }
        }

        foreach ($this->extractCandidates($request) as $candidate) {
            if ($candidate !== null && isset($languagesByCode[$candidate])) {
                return $languagesByCode[$candidate];
            }
        }

        return $defaultLanguage ?? $available[0];
    }

    /**
     * Normalize a locale candidate value to a trimmed lowercase string or null.
     */
    public function normalizeCode(mixed $value): ?string
    {
        return self::normalizeStringCode($value);
    }

    /**
     * Build a safe fallback locale payload from Laravel's configuration when no active languages exist.
     *
     * @return LanguagePayload
     */
    public static function fallbackLocale(): array
    {
        $code = self::normalizeStringCode(config('app.locale'))
            ?? self::normalizeStringCode(config('app.fallback_locale'))
            ?? 'en';

        $direction = in_array($code, self::RTL_LANGUAGE_CODES, true)
            ? TextDirection::Rtl
            : TextDirection::Ltr;

        return [
            'id' => 0,
            'code' => $code,
            'name' => mb_strtoupper($code, 'UTF-8'),
            'direction' => $direction->wireValue(),
            'is_default' => true,
        ];
    }

    /**
     * Extract ordered locale candidates from request query, headers, session, and cookie sources.
     * `Accept-Language` is evaluated strictly on stateless `api/*` routes so browser language
     * headers never hijack the platform default language on initial web document visits.
     *
     * @return list<string|null>
     */
    private function extractCandidates(Request $request): array
    {
        return [
            $this->normalizeCode($request->query(self::QUERY_PARAMETER)),
            $this->normalizeCode($request->header(self::HEADER_NAME)),
            ...$this->extractApiAcceptLanguageCandidates($request),
            $request->hasSession()
                ? $this->normalizeCode($request->session()->get(self::LOCALE_STORAGE_KEY))
                : null,
            $this->normalizeCode($request->cookie(self::LOCALE_STORAGE_KEY)),
        ];
    }

    /**
     * Symfony's `Request::create()` populates a synthetic `en-us,en;q=0.5` header alongside
     * the `Symfony` user-agent whenever no explicit `Accept-Language` header was supplied.
     */
    private const string SYMFONY_DEFAULT_ACCEPT_LANGUAGE = 'en-us,en;q=0.5';

    private const string SYMFONY_DEFAULT_USER_AGENT = 'Symfony';

    /**
     * Parse quality-weighted `Accept-Language` candidates for `api/*` requests.
     *
     * @return list<string>
     */
    private function extractApiAcceptLanguageCandidates(Request $request): array
    {
        if (! $request->is('api/*')) {
            return [];
        }

        $rawHeader = $request->header(self::ACCEPT_LANGUAGE_HEADER);

        if (! is_string($rawHeader) || trim($rawHeader) === '') {
            return [];
        }

        if (
            mb_strtolower(trim($rawHeader), 'UTF-8') === self::SYMFONY_DEFAULT_ACCEPT_LANGUAGE
            && $request->userAgent() === self::SYMFONY_DEFAULT_USER_AGENT
        ) {
            return [];
        }

        $candidates = [];

        foreach ($request->getLanguages() as $languageTag) {
            $normalizedTag = $this->normalizeCode(str_replace('_', '-', $languageTag));

            if ($normalizedTag === null || $normalizedTag === '*') {
                continue;
            }

            if (! in_array($normalizedTag, $candidates, true)) {
                $candidates[] = $normalizedTag;
            }

            $primarySubtag = explode('-', $normalizedTag)[0];

            if (
                $primarySubtag !== $normalizedTag
                && preg_match('/^[a-z]{2,3}$/', $primarySubtag) === 1
                && ! in_array($primarySubtag, $candidates, true)
            ) {
                $candidates[] = $primarySubtag;
            }
        }

        return $candidates;
    }

    /**
     * Normalize a raw candidate value into a non-empty lowercase string or null.
     */
    private static function normalizeStringCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = mb_strtolower(trim($value), 'UTF-8');

        return $normalized !== '' ? $normalized : null;
    }
}
