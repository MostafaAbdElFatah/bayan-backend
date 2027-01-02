import { router } from '@inertiajs/react';
import { logger } from '@/shared/lib/logger';
import type { SharedLanguage } from '@/shared/types';
import {
    DEFAULT_LOCALE,
    extractPrimaryLanguageSubtag,
    getLocaleDirection,
    LOCALE_STORAGE_KEY,
    type LocaleDirection,
    normalizeLocaleCode,
    resolveSupportedLocale,
} from './config';
import { i18n, initializeLocalization } from './i18n';
import type { ChangeLanguageOptions, ChangeLanguageResult } from './types';

const COOKIE_MAX_AGE_DAYS = 365;

function writeLocaleCookie(localeCode: string): void {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAgeSeconds = COOKIE_MAX_AGE_DAYS * 24 * 60 * 60;
    document.cookie = `${LOCALE_STORAGE_KEY}=${encodeURIComponent(localeCode)};path=/;max-age=${maxAgeSeconds};SameSite=Lax`;
}

function readLocaleCookie(): string | null {
    if (typeof document === 'undefined' || !document.cookie) {
        return null;
    }

    const prefix = `${LOCALE_STORAGE_KEY}=`;

    for (const rawPart of document.cookie.split(';')) {
        const trimmed = rawPart.trim();

        if (trimmed.startsWith(prefix)) {
            return decodeURIComponent(trimmed.slice(prefix.length));
        }
    }

    return null;
}

/**
 * Synchronize `<html lang="..." dir="...">` attributes safely in browser contexts.
 */
export function applyDocumentLocaleAttributes(
    localeCode: string,
    explicitDirection?: LocaleDirection | null,
): LocaleDirection {
    const resolvedDirection = getLocaleDirection(localeCode, explicitDirection);

    if (typeof document !== 'undefined' && document.documentElement) {
        document.documentElement.lang = localeCode;
        document.documentElement.dir = resolvedDirection;
    }

    return resolvedDirection;
}

/**
 * Persist the selected locale in `localStorage` and the shared `locale` cookie
 * matching the preference persistence convention used across the application.
 */
export function persistLocalePreference(localeCode: string): void {
    if (typeof window !== 'undefined') {
        try {
            window.localStorage.setItem(LOCALE_STORAGE_KEY, localeCode);
        } catch {
            // Storage access may be restricted in private browsing or sandboxed iframes.
        }
    }

    writeLocaleCookie(localeCode);
}

/**
 * Read a previously persisted locale preference if valid and supported.
 */
export function readPersistedLocalePreference(
    additionalSupportedLocales: readonly string[] = [],
): string | null {
    if (typeof window !== 'undefined') {
        try {
            const storedValue = window.localStorage.getItem(LOCALE_STORAGE_KEY);
            const resolvedStored = resolveSupportedLocale(
                storedValue,
                additionalSupportedLocales,
            );

            if (resolvedStored !== null) {
                return resolvedStored;
            }
        } catch {
            // Fall through to cookie inspection.
        }
    }

    return resolveSupportedLocale(
        readLocaleCookie(),
        additionalSupportedLocales,
    );
}

/**
 * Return the currently active validated application locale code.
 */
export function getActiveAppLocale(
    additionalSupportedLocales: readonly string[] = [],
): string {
    if (i18n.isInitialized) {
        const current = resolveSupportedLocale(
            i18n.language || i18n.resolvedLanguage,
            additionalSupportedLocales,
        );

        if (current !== null) {
            return current;
        }
    }

    if (typeof document !== 'undefined' && document.documentElement?.lang) {
        const htmlLocale = resolveSupportedLocale(
            document.documentElement.lang,
            additionalSupportedLocales,
        );

        if (htmlLocale !== null) {
            return htmlLocale;
        }
    }

    return (
        readPersistedLocalePreference(additionalSupportedLocales) ??
        DEFAULT_LOCALE
    );
}

/**
 * Resolve the native human-readable language label (e.g. `العربية`, `English`, `فارسی`)
 * from shared backend languages first, falling back to `Intl.DisplayNames` and uppercase code.
 */
export function resolveLocaleDisplayName(
    localeCode: string,
    availableLanguages: readonly SharedLanguage[] = [],
): string {
    const normalized = normalizeLocaleCode(localeCode);

    if (normalized === null) {
        return localeCode;
    }

    const primary = extractPrimaryLanguageSubtag(normalized);

    const matchedLanguage = availableLanguages.find((language) => {
        const candidate = normalizeLocaleCode(language.code);

        return candidate === normalized || candidate === primary;
    });

    if (matchedLanguage && matchedLanguage.name.trim() !== '') {
        return matchedLanguage.name.trim();
    }

    try {
        if (
            typeof Intl !== 'undefined' &&
            typeof Intl.DisplayNames === 'function'
        ) {
            const displayNames = new Intl.DisplayNames([normalized, primary], {
                type: 'language',
            });
            const resolved = displayNames.of(primary);

            if (
                resolved &&
                resolved.trim() !== '' &&
                resolved.toLowerCase() !== primary
            ) {
                return resolved;
            }
        }
    } catch {
        // Ignore invalid BCP-47 tags and fall back to uppercase code.
    }

    return primary.toUpperCase();
}

/**
 * Build a locale-switched relative URL preserving pathname, active filters, and hash
 * while clearing stale pagination offsets.
 */
export function buildLanguageSwitchUrl(
    currentUrl: string,
    languageCode: string,
): string {
    const parsed = new URL(currentUrl, 'http://localhost');
    parsed.searchParams.set('lang', languageCode);
    parsed.searchParams.delete('page');

    return `${parsed.pathname}${parsed.search}${parsed.hash}`;
}

/**
 * Centralized, atomic language-switching service:
 * 1. Validates requested locale against supported locales.
 * 2. Switches `i18next` language (lazy-loading namespaces as needed).
 * 3. Updates `document.documentElement.lang` and `document.documentElement.dir`.
 * 4. Persists preference in `localStorage` and the shared `locale` cookie.
 * 5. Synchronizes with the Laravel backend when `visitUrl` is supplied.
 * 6. Restores previous state on failure so UI, DOM, and preferences never diverge.
 */
export async function changeAppLanguage(
    requestedLocale: string,
    options: ChangeLanguageOptions = {},
): Promise<ChangeLanguageResult> {
    const dynamicCodes =
        options.availableLanguages?.map((language) => language.code) ?? [];

    await initializeLocalization({
        additionalSupportedLocales: dynamicCodes,
    });

    const previousLocale = getActiveAppLocale(dynamicCodes);
    const previousDirection = getLocaleDirection(
        previousLocale,
        typeof document !== 'undefined' &&
            (document.documentElement?.dir === 'rtl' ||
                document.documentElement?.dir === 'ltr')
            ? document.documentElement.dir
            : undefined,
    );

    const validatedLocale = resolveSupportedLocale(
        requestedLocale,
        dynamicCodes,
    );

    if (validatedLocale === null) {
        logger.warn('Rejected invalid or unsupported locale switch', {
            requestedLocale,
            activeLocale: previousLocale,
        });

        return {
            ok: false,
            locale: previousLocale,
            direction: previousDirection,
            previousLocale,
            reason: 'invalid_locale',
        };
    }

    const matchedSharedLanguage = options.availableLanguages?.find(
        (language) =>
            resolveSupportedLocale(language.code, dynamicCodes) ===
            validatedLocale,
    );
    const targetDirection = getLocaleDirection(
        validatedLocale,
        options.direction ?? matchedSharedLanguage?.direction,
    );

    try {
        if (i18n.language !== validatedLocale) {
            await i18n.changeLanguage(validatedLocale);
        }

        applyDocumentLocaleAttributes(validatedLocale, targetDirection);
        persistLocalePreference(validatedLocale);

        if (options.visitUrl) {
            if (options.onBackendSync) {
                await options.onBackendSync(validatedLocale, options.visitUrl);
            } else {
                router.visit(options.visitUrl, {
                    preserveScroll: options.preserveScroll ?? true,
                });
            }
        }

        return {
            ok: true,
            locale: validatedLocale,
            direction: targetDirection,
            previousLocale,
        };
    } catch (error: unknown) {
        try {
            if (i18n.language !== previousLocale) {
                await i18n.changeLanguage(previousLocale);
            }
        } catch {
            // Best-effort rollback of i18next active language.
        }

        applyDocumentLocaleAttributes(previousLocale, previousDirection);

        logger.error('Failed to change application language', error, {
            requestedLocale: validatedLocale,
            restoredLocale: previousLocale,
        });

        return {
            ok: false,
            locale: previousLocale,
            direction: previousDirection,
            previousLocale,
            reason: 'change_failed',
        };
    }
}
