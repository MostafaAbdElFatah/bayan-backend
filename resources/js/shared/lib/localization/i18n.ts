import i18next, { type i18n as I18nInstance } from 'i18next';
import resourcesToBackend from 'i18next-resources-to-backend';
import { initReactI18next } from 'react-i18next';
import { logger } from '@/shared/lib/logger';
import {
    DEFAULT_LOCALE,
    DEFAULT_NAMESPACE,
    FALLBACK_LOCALE,
    LOCALIZATION_NAMESPACES,
    resolveSupportedLocale,
} from './config';
import { loadLocaleNamespace } from './resources';
import type { LocalizationNamespace } from './types';

export type InitializeLocalizationOptions = {
    readonly initialLocale?: string | null;
    readonly namespaces?: readonly LocalizationNamespace[];
    readonly additionalSupportedLocales?: readonly string[];
};

const VALID_NAMESPACE_SET: ReadonlySet<string> = new Set<string>(
    LOCALIZATION_NAMESPACES,
);

export const i18n: I18nInstance = i18next.createInstance();

let initializationPromise: Promise<I18nInstance> | null = null;

function registerCustomFormatters(instance: I18nInstance): void {
    const formatter = instance.services.formatter;

    if (!formatter) {
        return;
    }

    formatter.add('uppercase', (value: unknown) => String(value).toUpperCase());
    formatter.add('lowercase', (value: unknown) => String(value).toLowerCase());
}

/**
 * Resolve only the translation namespaces needed for a canonical Inertia page name
 * so initial page mount renders with zero untranslated flicker while keeping unused
 * namespaces lazy-loaded on demand.
 */
export function resolveFeatureNamespaces(
    pageComponentName?: string | null,
): readonly LocalizationNamespace[] {
    if (!pageComponentName) {
        return [DEFAULT_NAMESPACE];
    }

    const normalized = pageComponentName.trim().toLowerCase();

    if (normalized === 'questions/index') {
        return ['common', 'questions', 'categories'];
    }

    if (normalized === 'questions/show') {
        return ['common', 'questions', 'answers', 'comments', 'methodology'];
    }

    if (normalized.startsWith('questions/')) {
        return [
            'common',
            'questions',
            'answers',
            'categories',
            'comments',
            'methodology',
        ];
    }

    if (normalized.startsWith('auth/')) {
        return ['common', 'auth', 'validation'];
    }

    if (normalized.startsWith('users/')) {
        return ['common', 'validation'];
    }

    return [DEFAULT_NAMESPACE];
}

function sanitizeNamespaces(
    namespaces?: readonly LocalizationNamespace[],
): LocalizationNamespace[] {
    const unique = new Set<LocalizationNamespace>([DEFAULT_NAMESPACE]);

    for (const ns of namespaces ?? []) {
        if (VALID_NAMESPACE_SET.has(ns)) {
            unique.add(ns);
        }
    }

    return [...unique];
}

/**
 * Initialize a new isolated `i18next` instance (primarily for deterministic unit testing).
 */
export async function createLocalizationInstance(
    options: InitializeLocalizationOptions = {},
): Promise<I18nInstance> {
    const instance = i18next.createInstance();
    const resolvedLocale =
        resolveSupportedLocale(
            options.initialLocale,
            options.additionalSupportedLocales,
        ) ?? DEFAULT_LOCALE;
    const initialNamespaces = sanitizeNamespaces(options.namespaces);

    await instance
        .use(resourcesToBackend(loadLocaleNamespace))
        .use(initReactI18next)
        .init({
            lng: resolvedLocale,
            fallbackLng: FALLBACK_LOCALE,
            defaultNS: DEFAULT_NAMESPACE,
            ns: initialNamespaces,
            partialBundledLanguages: true,
            load: 'currentOnly',
            returnNull: false,
            returnEmptyString: false,
            interpolation: {
                escapeValue: false,
            },
            react: {
                useSuspense: false,
            },
            saveMissing: Boolean(import.meta.env.DEV),
            missingKeyHandler: (languages, namespace, key) => {
                logger.warn('Missing UI translation key', {
                    languages,
                    namespace,
                    key,
                });
            },
            parseMissingKeyHandler: (key) => key,
        });

    registerCustomFormatters(instance);

    return instance;
}

/**
 * Single-point idempotent `i18next` initialization for the application runtime.
 * Never initializes `i18next` more than once; ensures requested locale and namespaces
 * are loaded when called subsequently.
 */
export async function initializeLocalization(
    options: InitializeLocalizationOptions = {},
): Promise<I18nInstance> {
    const resolvedLocale =
        resolveSupportedLocale(
            options.initialLocale,
            options.additionalSupportedLocales,
        ) ?? DEFAULT_LOCALE;
    const requestedNamespaces = sanitizeNamespaces(options.namespaces);

    if (initializationPromise === null && !i18n.isInitialized) {
        initializationPromise = i18n
            .use(resourcesToBackend(loadLocaleNamespace))
            .use(initReactI18next)
            .init({
                lng: resolvedLocale,
                fallbackLng: FALLBACK_LOCALE,
                defaultNS: DEFAULT_NAMESPACE,
                ns: requestedNamespaces,
                partialBundledLanguages: true,
                load: 'currentOnly',
                returnNull: false,
                returnEmptyString: false,
                interpolation: {
                    escapeValue: false,
                },
                react: {
                    useSuspense: false,
                },
                saveMissing: Boolean(import.meta.env.DEV),
                missingKeyHandler: (languages, namespace, key) => {
                    logger.warn('Missing UI translation key', {
                        languages,
                        namespace,
                        key,
                    });
                },
                parseMissingKeyHandler: (key) => key,
            })
            .then(() => {
                registerCustomFormatters(i18n);

                return i18n;
            })
            .catch((error: unknown) => {
                initializationPromise = null;
                throw error;
            });
    }

    const initializedInstance =
        initializationPromise !== null ? await initializationPromise : i18n;

    if (
        options.initialLocale !== undefined &&
        options.initialLocale !== null &&
        initializedInstance.language !== resolvedLocale
    ) {
        await initializedInstance.changeLanguage(resolvedLocale);
    }

    const missingNamespaces = requestedNamespaces.filter(
        (namespace) =>
            !initializedInstance.hasResourceBundle(resolvedLocale, namespace) &&
            !initializedInstance.hasResourceBundle(FALLBACK_LOCALE, namespace),
    );

    if (missingNamespaces.length > 0) {
        await initializedInstance.loadNamespaces(missingNamespaces);
    }

    return initializedInstance;
}
