<?php

declare(strict_types=1);

namespace App\Shared\Localization;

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

    public const string LOCALE_STORAGE_KEY = 'locale';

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

        return [
            'id' => 0,
            'code' => $code,
            'name' => mb_strtoupper($code, 'UTF-8'),
            'direction' => $code === 'ar' ? 'rtl' : 'ltr',
            'is_default' => true,
        ];
    }

    /**
     * Extract ordered locale candidates from request query, header, session, and cookie sources.
     *
     * @return list<string|null>
     */
    private function extractCandidates(Request $request): array
    {
        return [
            $this->normalizeCode($request->query(self::QUERY_PARAMETER)),
            $this->normalizeCode($request->header(self::HEADER_NAME)),
            $request->hasSession()
                ? $this->normalizeCode($request->session()->get(self::LOCALE_STORAGE_KEY))
                : null,
            $this->normalizeCode($request->cookie(self::LOCALE_STORAGE_KEY)),
        ];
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
