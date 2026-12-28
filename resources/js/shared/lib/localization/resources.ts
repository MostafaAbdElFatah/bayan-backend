import {
    extractPrimaryLanguageSubtag,
    LOCALIZATION_NAMESPACES,
    normalizeLocaleCode,
} from './config';

type LocaleModuleExports = {
    default: Record<string, unknown>;
};

type LocaleModuleLoader = () => Promise<LocaleModuleExports>;

/**
 * Vite dynamic chunk map — each `./locales/<locale>/<namespace>.json` file is emitted
 * as a separate content-hashed lazy chunk rather than entering the initial JS bundle.
 */
const LOCALE_NAMESPACE_MODULES = import.meta.glob<LocaleModuleExports>(
    './locales/*/*.json',
);

const VALID_NAMESPACE_SET: ReadonlySet<string> = new Set<string>(
    LOCALIZATION_NAMESPACES,
);

function buildModuleKey(locale: string, namespace: string): string {
    return `./locales/${locale}/${namespace}.json`;
}

function resolveModuleLoader(
    locale: string,
    namespace: string,
): LocaleModuleLoader | null {
    const exactKey = buildModuleKey(locale, namespace);

    if (Object.hasOwn(LOCALE_NAMESPACE_MODULES, exactKey)) {
        return LOCALE_NAMESPACE_MODULES[exactKey] ?? null;
    }

    const primarySubtag = extractPrimaryLanguageSubtag(locale);

    if (primarySubtag !== locale) {
        const primaryKey = buildModuleKey(primarySubtag, namespace);

        if (Object.hasOwn(LOCALE_NAMESPACE_MODULES, primaryKey)) {
            return LOCALE_NAMESPACE_MODULES[primaryKey] ?? null;
        }
    }

    return null;
}

/**
 * Check whether an authored UI JSON chunk exists for the given `(locale, namespace)` pair.
 */
export function hasBundledLocaleNamespace(
    locale: string,
    namespace: string,
): boolean {
    const normalizedLocale = normalizeLocaleCode(locale);
    const normalizedNamespace = namespace.trim();

    if (
        normalizedLocale === null ||
        !VALID_NAMESPACE_SET.has(normalizedNamespace)
    ) {
        return false;
    }

    return resolveModuleLoader(normalizedLocale, normalizedNamespace) !== null;
}

/**
 * Lazily load a single `(locale, namespace)` translation dictionary chunk.
 * When a platform-active language has no authored UI JSON bundle yet (e.g. `fr`, `fa`),
 * returns an empty dictionary so `i18next` seamlessly falls back to `FALLBACK_LOCALE` (`en`).
 */
export async function loadLocaleNamespace(
    locale: string,
    namespace: string,
): Promise<Record<string, unknown>> {
    const normalizedLocale = normalizeLocaleCode(locale);
    const normalizedNamespace = namespace.trim();

    if (
        normalizedLocale === null ||
        !VALID_NAMESPACE_SET.has(normalizedNamespace)
    ) {
        return {};
    }

    const loader = resolveModuleLoader(normalizedLocale, normalizedNamespace);

    if (loader === null) {
        return {};
    }

    const loadedModule = await loader();

    return loadedModule.default;
}
