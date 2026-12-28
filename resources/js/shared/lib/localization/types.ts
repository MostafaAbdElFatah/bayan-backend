import type { SharedLanguage } from '@/shared/types';
import type {
    DEFAULT_NAMESPACE,
    LOCALIZATION_NAMESPACES,
    LocaleDirection,
    RTL_LOCALES,
    SUPPORTED_LOCALES,
    UI_AUTHORED_LOCALES,
} from './config';
import type answersEn from './locales/en/answers.json';
import type authEn from './locales/en/auth.json';
import type categoriesEn from './locales/en/categories.json';
import type commentsEn from './locales/en/comments.json';
import type commonEn from './locales/en/common.json';
import type methodologyEn from './locales/en/methodology.json';
import type questionsEn from './locales/en/questions.json';
import type validationEn from './locales/en/validation.json';

export type AuthoredUiLocale = (typeof UI_AUTHORED_LOCALES)[number];
export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number];
export type RtlLocale = (typeof RTL_LOCALES)[number];
export type LocalizationNamespace = (typeof LOCALIZATION_NAMESPACES)[number];
export type DefaultLocalizationNamespace = typeof DEFAULT_NAMESPACE;

export type LocalizationResources = {
    common: typeof commonEn;
    auth: typeof authEn;
    questions: typeof questionsEn;
    answers: typeof answersEn;
    categories: typeof categoriesEn;
    comments: typeof commentsEn;
    methodology: typeof methodologyEn;
    validation: typeof validationEn;
};

export type ChangeLanguageFailureReason = 'invalid_locale' | 'change_failed';

export type ChangeLanguageOptions = {
    /**
     * Dynamic active languages supplied by Laravel (`page.props.locale.available`).
     */
    readonly availableLanguages?: readonly SharedLanguage[];
    /**
     * Explicit reading direction override when provided by backend metadata.
     */
    readonly direction?: LocaleDirection | null;
    /**
     * Optional Inertia URL to navigate to after updating client localization state.
     */
    readonly visitUrl?: string | null;
    /**
     * Whether to preserve scroll position when performing an Inertia language visit.
     * Defaults to `true`.
     */
    readonly preserveScroll?: boolean;
    /**
     * Custom backend synchronizer callback (defaults to Inertia `router.visit` when `visitUrl` is given).
     */
    readonly onBackendSync?: (
        locale: string,
        visitUrl: string,
    ) => void | Promise<void>;
};

export type ChangeLanguageResult = {
    readonly ok: boolean;
    readonly locale: string;
    readonly direction: LocaleDirection;
    readonly previousLocale: string;
    readonly reason?: ChangeLanguageFailureReason;
};

declare module 'i18next' {
    interface CustomTypeOptions {
        defaultNS: DefaultLocalizationNamespace;
        resources: LocalizationResources;
    }
}
