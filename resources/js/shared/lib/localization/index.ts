export {
    DEFAULT_LOCALE,
    DEFAULT_NAMESPACE,
    extractPrimaryLanguageSubtag,
    FALLBACK_LOCALE,
    getLocaleDirection,
    isRtlLocale,
    isSupportedLocale,
    LOCALE_STORAGE_KEY,
    LOCALIZATION_NAMESPACES,
    type LocaleDirection,
    normalizeLocaleCode,
    resolveSupportedLocale,
    RTL_LOCALES,
    SUPPORTED_LOCALES,
    UI_AUTHORED_LOCALES,
} from './config';

export {
    buildLocalizationHeaders,
    createLocalizedRequestInit,
    localizedFetch,
    registerLocalizedHttpInterceptor,
} from './http';

export {
    createLocalizationInstance,
    i18n,
    type InitializeLocalizationOptions,
    initializeLocalization,
    resolveFeatureNamespaces,
} from './i18n';

export {
    applyDocumentLocaleAttributes,
    buildLanguageSwitchUrl,
    changeAppLanguage,
    getActiveAppLocale,
    persistLocalePreference,
    readPersistedLocalePreference,
    resolveLocaleDisplayName,
} from './language';

export {
    type BackendMethodologyEnumKey,
    METHODOLOGY_ENUM_TO_TRANSLATION_KEY,
    METHODOLOGY_TRANSLATION_KEYS,
    type MethodologyTranslationKey,
    resolveMethodologyTranslationKey,
} from './methodology';

export { hasBundledLocaleNamespace, loadLocaleNamespace } from './resources';

export type {
    AuthoredUiLocale,
    ChangeLanguageFailureReason,
    ChangeLanguageOptions,
    ChangeLanguageResult,
    DefaultLocalizationNamespace,
    LocalizationNamespace,
    LocalizationResources,
    RtlLocale,
    SupportedLocale,
} from './types';
