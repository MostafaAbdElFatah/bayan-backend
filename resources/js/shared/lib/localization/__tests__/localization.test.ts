import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import {
    buildLanguageSwitchUrl,
    buildLocalizationHeaders,
    changeAppLanguage,
    createLocalizationInstance,
    createLocalizedRequestInit,
    DEFAULT_LOCALE,
    FALLBACK_LOCALE,
    getLocaleDirection,
    hasBundledLocaleNamespace,
    i18n,
    initializeLocalization,
    isRtlLocale,
    isSupportedLocale,
    LOCALE_STORAGE_KEY,
    LOCALIZATION_NAMESPACES,
    localizedFetch,
    readPersistedLocalePreference,
    resolveFeatureNamespaces,
    resolveMethodologyTranslationKey,
    resolveSupportedLocale,
} from '../index';

function installMockBrowserDom(initialLang = 'ar', initialDir = 'rtl') {
    const storageMap = new Map<string, string>();
    const cookieJar = new Map<string, string>();

    const documentElement = {
        lang: initialLang,
        dir: initialDir,
    };

    const mockDocument = {
        documentElement,
        get cookie(): string {
            return [...cookieJar.entries()]
                .map(([key, value]) => `${key}=${value}`)
                .join('; ');
        },
        set cookie(rawCookie: string) {
            const firstPair = rawCookie.split(';')[0]?.trim() ?? '';
            const eqIndex = firstPair.indexOf('=');

            if (eqIndex > 0) {
                const name = firstPair.slice(0, eqIndex);
                const value = firstPair.slice(eqIndex + 1);
                cookieJar.set(name, value);
            }
        },
    };

    const mockWindow = {
        localStorage: {
            getItem: (key: string): string | null =>
                storageMap.get(key) ?? null,
            setItem: (key: string, value: string): void => {
                storageMap.set(key, value);
            },
            removeItem: (key: string): void => {
                storageMap.delete(key);
            },
        },
    };

    vi.stubGlobal('document', mockDocument);
    vi.stubGlobal('window', mockWindow);

    return {
        documentElement,
        storageMap,
        cookieJar,
    };
}

describe('Centralized locale configuration & RTL/LTR directionality', () => {
    it('exposes Arabic as default locale, English as fallback locale, and 7 feature namespaces', () => {
        expect(DEFAULT_LOCALE).toBe('ar');
        expect(FALLBACK_LOCALE).toBe('en');
        expect(LOCALIZATION_NAMESPACES).toEqual([
            'common',
            'auth',
            'questions',
            'answers',
            'categories',
            'comments',
            'methodology',
            'validation',
        ]);
    });

    it('resolves Arabic and other RTL scripts as rtl and English/European scripts as ltr', () => {
        expect(getLocaleDirection('ar')).toBe('rtl');
        expect(getLocaleDirection('AR-SA')).toBe('rtl');
        expect(getLocaleDirection('fa')).toBe('rtl');
        expect(getLocaleDirection('ur')).toBe('rtl');
        expect(getLocaleDirection('he')).toBe('rtl');
        expect(isRtlLocale('ar')).toBe(true);

        expect(getLocaleDirection('en')).toBe('ltr');
        expect(getLocaleDirection('en-US')).toBe('ltr');
        expect(getLocaleDirection('fr')).toBe('ltr');
        expect(getLocaleDirection('de')).toBe('ltr');
        expect(isRtlLocale('en')).toBe(false);
    });

    it('validates supported locales and normalizes regional tags while rejecting invalid codes', () => {
        expect(resolveSupportedLocale('  AR ')).toBe('ar');
        expect(resolveSupportedLocale('en-US')).toBe('en');
        expect(resolveSupportedLocale('fr')).toBe('fr');
        expect(isSupportedLocale('ar')).toBe(true);
        expect(isSupportedLocale('en')).toBe(true);

        expect(resolveSupportedLocale('')).toBeNull();
        expect(resolveSupportedLocale('   ')).toBeNull();
        expect(resolveSupportedLocale('invalid-locale')).toBeNull();
        expect(resolveSupportedLocale('zz')).toBeNull();
        expect(resolveSupportedLocale(null)).toBeNull();
        expect(isSupportedLocale('unknown')).toBe(false);
    });
});

describe('i18next initialization, lazy namespace loading, and fallback behavior', () => {
    it('initializes singleton i18next idempotently without re-initializing on repeated calls', async () => {
        const initSpy = vi.spyOn(i18n, 'init');

        const first = await initializeLocalization({
            initialLocale: 'ar',
            namespaces: ['common'],
        });
        const second = await initializeLocalization({
            initialLocale: 'ar',
            namespaces: ['common', 'questions'],
        });

        expect(first).toBe(i18n);
        expect(second).toBe(i18n);
        expect(first.isInitialized).toBe(true);
        expect(initSpy.mock.calls.length).toBeLessThanOrEqual(1);

        initSpy.mockRestore();
    });

    it('lazy-loads feature namespaces on demand without bundling unused namespaces upfront', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        expect(instance.hasResourceBundle('ar', 'common')).toBe(true);
        expect(instance.hasResourceBundle('ar', 'methodology')).toBe(false);
        expect(instance.hasResourceBundle('en', 'questions')).toBe(false);

        await instance.loadNamespaces(['methodology', 'questions']);

        expect(instance.hasResourceBundle('ar', 'methodology')).toBe(true);
        expect(instance.hasResourceBundle('ar', 'questions')).toBe(true);
        expect(instance.t('methodology:descriptive')).toBe('المنهج الوصفي');
        expect(instance.t('questions:page.title')).toBe(
            'موسوعة الأسئلة والإجابات',
        );
    });

    it('maps canonical Inertia page names to minimal required namespaces', () => {
        expect(resolveFeatureNamespaces('questions/index')).toEqual([
            'common',
            'questions',
            'categories',
        ]);
        expect(resolveFeatureNamespaces('questions/show')).toEqual([
            'common',
            'questions',
            'answers',
            'comments',
            'methodology',
        ]);
        expect(resolveFeatureNamespaces('dashboard')).toEqual(['common']);
    });

    it('falls back to English for platform-supported languages without authored UI JSON files or missing keys', async () => {
        expect(hasBundledLocaleNamespace('ar', 'questions')).toBe(true);
        expect(hasBundledLocaleNamespace('en', 'questions')).toBe(true);
        expect(hasBundledLocaleNamespace('fr', 'questions')).toBe(false);

        const frenchInstance = await createLocalizationInstance({
            initialLocale: 'fr',
            namespaces: ['common', 'questions'],
        });

        expect(frenchInstance.t('questions:page.title')).toBe(
            'Published Questions & Knowledge Base',
        );
        expect(frenchInstance.t('common:auth.logIn')).toBe('Log in');

        await frenchInstance.changeLanguage('ar');
        await frenchInstance.loadNamespaces(['common']);
        frenchInstance.removeResourceBundle('ar', 'common');
        frenchInstance.addResourceBundle('ar', 'common', {
            actions: {
                search: 'بحث',
            },
        });

        expect(frenchInstance.t('common:actions.search')).toBe('بحث');
        expect(frenchInstance.t('common:auth.logIn')).toBe('Log in');
    });
});

describe('Interpolation, custom formatters, and Arabic/English pluralization', () => {
    it('interpolates dynamic parameters and formats uppercase language codes in Arabic and English', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['common', 'questions', 'methodology'],
        });

        expect(
            instance.t('questions:pagination.pageIndicator', {
                current: 2,
                last: 10,
            }),
        ).toBe('Page 2 of 10');
        expect(
            instance.t('common:attribution.byAuthor', {
                name: 'Ahmad Al-Bayan',
            }),
        ).toBe('By Ahmad Al-Bayan');
        expect(
            instance.t('questions:fallback.body', {
                requested: 'fr',
                displayed: 'en',
            }),
        ).toBe(
            'An approved FR translation is not available yet. Showing the approved default-language (EN) edition instead.',
        );
        expect(instance.t('methodology:stepLabel', { order: 3 })).toBe(
            'Step 3',
        );

        await instance.changeLanguage('ar');
        await instance.loadNamespaces(['common', 'questions', 'methodology']);

        expect(
            instance.t('questions:pagination.pageIndicator', {
                current: 2,
                last: 10,
            }),
        ).toBe('صفحة 2 من 10');
        expect(
            instance.t('common:attribution.byAuthor', {
                name: 'أحمد البيان',
            }),
        ).toBe('بواسطة أحمد البيان');
        expect(
            instance.t('questions:fallback.body', {
                requested: 'en',
                displayed: 'ar',
            }),
        ).toBe(
            'لم تُعتمد ترجمة لهذا السؤال باللغة المطلوبة (EN) حتى الآن؛ يُعرض النص المعتمد باللغة الافتراضية للمنصة (AR).',
        );
        expect(instance.t('methodology:stepLabel', { order: 4 })).toBe(
            'الخطوة 4',
        );
    });

    it('handles English and 6-category Arabic CLDR pluralization accurately', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['questions', 'answers'],
        });

        expect(instance.t('questions:results.summary', { count: 0 })).toBe(
            '0 published questions',
        );
        expect(instance.t('questions:results.summary', { count: 1 })).toBe(
            '1 published question',
        );
        expect(instance.t('questions:results.summary', { count: 5 })).toBe(
            '5 published questions',
        );
        expect(instance.t('answers:heading', { count: 5 })).toBe(
            'Peer-Reviewed Answers (5)',
        );

        await instance.changeLanguage('ar');
        await instance.loadNamespaces(['questions', 'answers']);

        expect(instance.t('questions:results.summary', { count: 0 })).toBe(
            'لا توجد نتائج مطابقة',
        );
        for (const count of [1, 2, 5, 15, 100]) {
            expect(instance.t('questions:results.summary', { count })).toBe(
                `إجمالي النتائج المعتمدة: ${count}`,
            );
        }
        expect(instance.t('answers:heading', { count: 3 })).toBe(
            'الإجابات العلمية المعتمدة (3)',
        );
    });
});

describe('Centralized language switching & error safety', () => {
    beforeEach(async () => {
        installMockBrowserDom('ar', 'rtl');
        await initializeLocalization({
            initialLocale: 'ar',
            namespaces: ['common', 'questions'],
        });
        await i18n.changeLanguage('ar');
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('switches language, updates html lang/dir attributes, persists preference, and invokes backend sync', async () => {
        const backendSyncSpy = vi.fn();

        const toEnglish = await changeAppLanguage('en', {
            visitUrl: buildLanguageSwitchUrl(
                '/questions?q=causality&page=3',
                'en',
            ),
            onBackendSync: backendSyncSpy,
        });

        expect(toEnglish).toEqual({
            ok: true,
            locale: 'en',
            direction: 'ltr',
            previousLocale: 'ar',
        });
        expect(i18n.language).toBe('en');
        expect(document.documentElement.lang).toBe('en');
        expect(document.documentElement.dir).toBe('ltr');
        expect(window.localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('en');
        expect(document.cookie).toContain('locale=en');
        expect(readPersistedLocalePreference()).toBe('en');
        expect(backendSyncSpy).toHaveBeenCalledWith(
            'en',
            '/questions?q=causality&lang=en',
        );

        const toArabic = await changeAppLanguage('ar');

        expect(toArabic.ok).toBe(true);
        expect(toArabic.direction).toBe('rtl');
        expect(document.documentElement.lang).toBe('ar');
        expect(document.documentElement.dir).toBe('rtl');
    });

    it('rejects invalid locales without mutating i18next, DOM attributes, or stored preferences', async () => {
        await changeAppLanguage('ar');

        const result = await changeAppLanguage('invalid-locale-code');

        expect(result).toEqual({
            ok: false,
            locale: 'ar',
            direction: 'rtl',
            previousLocale: 'ar',
            reason: 'invalid_locale',
        });
        expect(i18n.language).toBe('ar');
        expect(document.documentElement.lang).toBe('ar');
        expect(document.documentElement.dir).toBe('rtl');
        expect(window.localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('ar');
    });

    it('rolls back cleanly without inconsistent DOM state if language switching throws', async () => {
        await changeAppLanguage('ar');

        const changeSpy = vi
            .spyOn(i18n, 'changeLanguage')
            .mockRejectedValueOnce(new Error('Chunk network failure'));

        const failedResult = await changeAppLanguage('en');

        expect(failedResult).toEqual({
            ok: false,
            locale: 'ar',
            direction: 'rtl',
            previousLocale: 'ar',
            reason: 'change_failed',
        });
        expect(document.documentElement.lang).toBe('ar');
        expect(document.documentElement.dir).toBe('rtl');
        expect(window.localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('ar');

        changeSpy.mockRestore();
    });
});

describe('Methodology enum mapping + API Accept-Language headers', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('maps stable backend methodology enum identifiers (UPPERCASE and PascalCase) without relying on numeric IDs', () => {
        expect(resolveMethodologyTranslationKey('DESCRIPTIVE')).toBe(
            'descriptive',
        );
        expect(resolveMethodologyTranslationKey('Experimental')).toBe(
            'experimental',
        );
        expect(resolveMethodologyTranslationKey('ANALYTICAL')).toBe(
            'analytical',
        );
        expect(resolveMethodologyTranslationKey('Comparative')).toBe(
            'comparative',
        );
        expect(resolveMethodologyTranslationKey('HISTORICAL')).toBe(
            'historical',
        );
        expect(resolveMethodologyTranslationKey('Inductive')).toBe('inductive');
        expect(resolveMethodologyTranslationKey('DEDUCTIVE')).toBe('deductive');
        expect(resolveMethodologyTranslationKey('UNKNOWN_TYPE')).toBeNull();
    });

    it('attaches the selected locale via Accept-Language on outgoing API requests', async () => {
        installMockBrowserDom('en', 'ltr');
        await initializeLocalization({ initialLocale: 'en' });
        await changeAppLanguage('en');

        expect(buildLocalizationHeaders()).toEqual({
            'Accept-Language': 'en',
            'X-Locale': 'en',
        });

        const fetchSpy = vi
            .fn<typeof fetch>()
            .mockResolvedValue(new Response(JSON.stringify({ data: [] })));
        vi.stubGlobal('fetch', fetchSpy);

        await localizedFetch('/api/v1/questions');

        expect(fetchSpy).toHaveBeenCalledTimes(1);
        const passedInit = fetchSpy.mock.calls[0]?.[1];
        const passedHeaders = new Headers(passedInit?.headers);

        expect(passedHeaders.get('Accept-Language')).toBe('en');
        expect(passedHeaders.get('Accept')).toBe('application/json');

        const customInit = createLocalizedRequestInit(
            {
                headers: {
                    'X-Custom-Trace': 'trace-1',
                },
            },
            'ar',
        );
        const customHeaders = new Headers(customInit.headers);
        expect(customHeaders.get('Accept-Language')).toBe('ar');
        expect(customHeaders.get('X-Custom-Trace')).toBe('trace-1');
    });
});
