import { router } from '@inertiajs/react';
import {
    createContext,
    type PropsWithChildren,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useState,
} from 'react';
import { I18nextProvider } from 'react-i18next';
import {
    applyDocumentLocaleAttributes,
    type ChangeLanguageOptions,
    type ChangeLanguageResult,
    changeAppLanguage,
    DEFAULT_LOCALE,
    getActiveAppLocale,
    getLocaleDirection,
    i18n,
    initializeLocalization,
    type LocaleDirection,
    persistLocalePreference,
    resolveSupportedLocale,
} from '@/shared/lib/localization';
import type { SharedLanguage, SharedLocale } from '@/shared/types';

export type LocalizationContextValue = {
    readonly locale: string;
    readonly direction: LocaleDirection;
    readonly isRtl: boolean;
    readonly availableLanguages: readonly SharedLanguage[];
    readonly changeLanguage: (
        localeCode: string,
        options?: Omit<ChangeLanguageOptions, 'availableLanguages'>,
    ) => Promise<ChangeLanguageResult>;
};

export type LocalizationProviderProps = PropsWithChildren<{
    readonly initialLocale?: SharedLocale;
}>;

const LocalizationContext = createContext<LocalizationContextValue | null>(
    null,
);

function extractSharedLocaleFromPayload(sharedLocale?: SharedLocale): {
    code: string;
    direction: LocaleDirection;
    available: readonly SharedLanguage[];
} {
    const available = sharedLocale?.available ?? [];
    const availableCodes = available.map((language) => language.code);
    const resolvedCode =
        resolveSupportedLocale(sharedLocale?.active.code, availableCodes) ??
        getActiveAppLocale(availableCodes) ??
        DEFAULT_LOCALE;
    const resolvedDirection = getLocaleDirection(
        resolvedCode,
        sharedLocale?.active.direction,
    );

    return {
        code: resolvedCode,
        direction: resolvedDirection,
        available,
    };
}

export function LocalizationProvider({
    initialLocale,
    children,
}: LocalizationProviderProps) {
    const initialState = extractSharedLocaleFromPayload(initialLocale);

    const [activeLocale, setActiveLocale] = useState<string>(initialState.code);
    const [activeDirection, setActiveDirection] = useState<LocaleDirection>(
        initialState.direction,
    );
    const [availableLanguages, setAvailableLanguages] = useState<
        readonly SharedLanguage[]
    >(initialState.available);

    useEffect(() => {
        const availableCodes = availableLanguages.map(
            (language) => language.code,
        );

        void initializeLocalization({
            initialLocale: activeLocale,
            additionalSupportedLocales: availableCodes,
        });

        applyDocumentLocaleAttributes(activeLocale, activeDirection);
        persistLocalePreference(activeLocale);
    }, [activeDirection, activeLocale, availableLanguages]);

    useEffect(() => {
        const handleLanguageChanged = (nextLanguage: string): void => {
            const availableCodes = availableLanguages.map(
                (language) => language.code,
            );
            const normalized =
                resolveSupportedLocale(nextLanguage, availableCodes) ??
                DEFAULT_LOCALE;
            const matchedLanguage = availableLanguages.find(
                (language) =>
                    resolveSupportedLocale(language.code, availableCodes) ===
                    normalized,
            );
            const nextDirection = applyDocumentLocaleAttributes(
                normalized,
                matchedLanguage?.direction,
            );

            setActiveLocale(normalized);
            setActiveDirection(nextDirection);
        };

        i18n.on('languageChanged', handleLanguageChanged);

        return () => {
            i18n.off('languageChanged', handleLanguageChanged);
        };
    }, [availableLanguages]);

    useEffect(() => {
        const syncFromInertiaPage = (sharedLocale?: SharedLocale): void => {
            if (!sharedLocale) {
                return;
            }

            const next = extractSharedLocaleFromPayload(sharedLocale);
            setAvailableLanguages(next.available);
            setActiveLocale(next.code);
            setActiveDirection(next.direction);

            applyDocumentLocaleAttributes(next.code, next.direction);
            persistLocalePreference(next.code);

            if (i18n.isInitialized && i18n.language !== next.code) {
                void i18n.changeLanguage(next.code);
            }
        };

        const removeNavigateListener = router.on('navigate', (event) => {
            syncFromInertiaPage(event.detail.page.props.locale);
        });

        const removeSuccessListener = router.on('success', (event) => {
            syncFromInertiaPage(event.detail.page.props.locale);
        });

        return () => {
            removeNavigateListener();
            removeSuccessListener();
        };
    }, []);

    const handleChangeLanguage = useCallback(
        (
            localeCode: string,
            options: Omit<ChangeLanguageOptions, 'availableLanguages'> = {},
        ): Promise<ChangeLanguageResult> => {
            return changeAppLanguage(localeCode, {
                ...options,
                availableLanguages,
            });
        },
        [availableLanguages],
    );

    const contextValue = useMemo<LocalizationContextValue>(
        () => ({
            locale: activeLocale,
            direction: activeDirection,
            isRtl: activeDirection === 'rtl',
            availableLanguages,
            changeLanguage: handleChangeLanguage,
        }),
        [
            activeDirection,
            activeLocale,
            availableLanguages,
            handleChangeLanguage,
        ],
    );

    return (
        <I18nextProvider i18n={i18n}>
            <LocalizationContext.Provider value={contextValue}>
                {children}
            </LocalizationContext.Provider>
        </I18nextProvider>
    );
}

export function useLocalization(): LocalizationContextValue {
    const context = useContext(LocalizationContext);

    if (!context) {
        throw new Error(
            'useLocalization must be used within a LocalizationProvider',
        );
    }

    return context;
}
