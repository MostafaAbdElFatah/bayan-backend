export type LocaleDirection = 'rtl' | 'ltr';

/**
 * Locales with authored UI translation JSON bundles under `./locales/<locale>/`.
 */
export const UI_AUTHORED_LOCALES = ['ar', 'en'] as const;

/**
 * Platform-supported ISO 639-1 language codes aligned with `Database\Seeders\LanguageSeeder`.
 */
export const SUPPORTED_LOCALES = [
    'ar',
    'en',
    'fa',
    'ur',
    'he',
    'fr',
    'es',
    'de',
    'it',
    'pt',
    'ru',
    'nl',
    'pl',
    'uk',
    'tr',
    'el',
    'zh',
    'ja',
    'ko',
    'hi',
    'id',
    'ms',
    'th',
    'vi',
    'sw',
] as const;

/**
 * Right-to-left ISO language codes (covers platform-seeded RTL languages and future RTL additions).
 */
export const RTL_LOCALES = [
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
] as const;

/**
 * Default platform language (aligned with `LanguageSeeder` default language).
 */
export const DEFAULT_LOCALE = 'ar' as const;

/**
 * Fallback UI translation language (aligned with Laravel `config('app.fallback_locale')`).
 */
export const FALLBACK_LOCALE = 'en' as const;

/**
 * Feature-based translation namespaces split into lazy-loaded chunks.
 */
export const LOCALIZATION_NAMESPACES = [
    'common',
    'auth',
    'questions',
    'answers',
    'categories',
    'comments',
    'methodology',
    'validation',
] as const;

export const DEFAULT_NAMESPACE = 'common' as const;

/**
 * Client & server storage key aligned with Laravel `ActiveLanguageResolver::LOCALE_STORAGE_KEY`.
 */
export const LOCALE_STORAGE_KEY = 'locale' as const;

const SUPPORTED_LOCALE_SET: ReadonlySet<string> = new Set<string>(
    SUPPORTED_LOCALES,
);

const RTL_LOCALE_SET: ReadonlySet<string> = new Set<string>(RTL_LOCALES);

const REGIONAL_LOCALE_PATTERN = /^([a-z]{2,3})(?:[-_][a-z0-9]{2,8})+$/;

/**
 * Normalize a raw locale candidate to a trimmed lowercase string, or null when empty/non-string.
 */
export function normalizeLocaleCode(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const normalized = value.trim().toLowerCase();

    return normalized !== '' ? normalized : null;
}

/**
 * Extract the primary ISO language subtag from a normalized locale tag (e.g. `en-us` -> `en`).
 */
export function extractPrimaryLanguageSubtag(normalizedLocale: string): string {
    const match = REGIONAL_LOCALE_PATTERN.exec(normalizedLocale);

    return match?.[1] ?? normalizedLocale;
}

/**
 * Resolve a raw candidate against supported locales (plus optional runtime active languages from Laravel).
 * Returns the canonical supported code or null when unsupported/invalid.
 */
export function resolveSupportedLocale(
    candidate: unknown,
    additionalSupportedLocales: readonly string[] = [],
): string | null {
    const normalized = normalizeLocaleCode(candidate);

    if (normalized === null) {
        return null;
    }

    const dynamicSet =
        additionalSupportedLocales.length > 0
            ? new Set(
                  additionalSupportedLocales
                      .map((code) => normalizeLocaleCode(code))
                      .filter((code): code is string => code !== null),
              )
            : null;

    if (
        SUPPORTED_LOCALE_SET.has(normalized) ||
        (dynamicSet?.has(normalized) ?? false)
    ) {
        return normalized;
    }

    if (REGIONAL_LOCALE_PATTERN.test(normalized)) {
        const primary = extractPrimaryLanguageSubtag(normalized);

        if (
            SUPPORTED_LOCALE_SET.has(primary) ||
            (dynamicSet?.has(primary) ?? false)
        ) {
            return primary;
        }
    }

    return null;
}

/**
 * Determine whether a candidate locale is supported.
 */
export function isSupportedLocale(
    candidate: unknown,
    additionalSupportedLocales: readonly string[] = [],
): candidate is string {
    return (
        resolveSupportedLocale(candidate, additionalSupportedLocales) !== null
    );
}

/**
 * Determine whether a locale renders right-to-left (`rtl`).
 */
export function isRtlLocale(
    localeCode: string,
    explicitDirection?: LocaleDirection | null,
): boolean {
    if (explicitDirection === 'rtl' || explicitDirection === 'ltr') {
        return explicitDirection === 'rtl';
    }

    const normalized = normalizeLocaleCode(localeCode);

    if (normalized === null) {
        return false;
    }

    const primary = extractPrimaryLanguageSubtag(normalized);

    return RTL_LOCALE_SET.has(normalized) || RTL_LOCALE_SET.has(primary);
}

/**
 * Resolve the reading direction (`rtl` | `ltr`) for a given locale code.
 */
export function getLocaleDirection(
    localeCode: string,
    explicitDirection?: LocaleDirection | null,
): LocaleDirection {
    return isRtlLocale(localeCode, explicitDirection) ? 'rtl' : 'ltr';
}
