import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';
import { FallbackTranslationBanner } from '../components/fallback-translation-banner';
import { MethodologyStepsTimeline } from '../components/methodology-steps-timeline';

describe('Questions Reader & Methodology component localization migration', () => {
    it('renders FallbackTranslationBanner and MethodologyStepsTimeline via useTranslation in Arabic and English without numeric ID coupling', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'questions', 'methodology'],
        });

        const steps = [
            {
                id: 10,
                step_order: 2,
                methodology_type: {
                    value: 7 as const,
                    key: 'DEDUCTIVE' as const,
                },
                name: 'التركيب الاستنباطي',
                description: 'استخلاص النتيجة اللازمة من المقدمات.',
            },
            {
                id: 11,
                step_order: 1,
                methodology_type: {
                    value: 1 as const,
                    key: 'Descriptive' as const,
                },
                name: 'المسح الوصفي',
                description: 'استقراء الشواهد النصية.',
            },
        ];

        const arabicHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(
                    'div',
                    null,
                    createElement(FallbackTranslationBanner, {
                        fallbackNotice: {
                            applied: true,
                            requestedCode: 'fr',
                            displayedCode: 'ar',
                        },
                        availableLanguages: ['ar', 'en'],
                    }),
                    createElement(MethodologyStepsTimeline, { steps }),
                ),
            ),
        );

        expect(arabicHtml).toContain(
            'الترجمة بلغة العرض المطلوبة غير متوفرة بعد',
        );
        expect(arabicHtml).toContain(
            'لم تُعتمد ترجمة لهذا السؤال باللغة المطلوبة (FR) حتى الآن؛ يُعرض النص المعتمد باللغة الافتراضية للمنصة (AR).',
        );
        expect(arabicHtml).toContain('اللغات المعتمدة:');
        expect(arabicHtml).toContain('العربية');
        expect(arabicHtml).toContain('English');
        expect(arabicHtml).toContain('خطوات منهجية الاستدلال');
        expect(arabicHtml).toContain('الخطوة 1');
        expect(arabicHtml).toContain('المنهج الوصفي');
        expect(arabicHtml).toContain('الخطوة 2');
        expect(arabicHtml).toContain('المنهج الاستنباطي');

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common', 'questions', 'methodology']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(
                    'div',
                    null,
                    createElement(FallbackTranslationBanner, {
                        fallbackNotice: {
                            applied: true,
                            requestedCode: 'fr',
                            displayedCode: 'ar',
                        },
                        availableLanguages: ['ar', 'en'],
                    }),
                    createElement(MethodologyStepsTimeline, { steps }),
                ),
            ),
        );

        expect(englishHtml).toContain(
            'Translation not yet available in your requested language',
        );
        expect(englishHtml).toContain(
            'An approved FR translation is not available yet. Showing the approved default-language (AR) edition instead.',
        );
        expect(englishHtml).toContain('Available languages:');
        expect(englishHtml).toContain('Response Methodology Steps');
        expect(englishHtml).toContain('Step 1');
        expect(englishHtml).toContain('Descriptive');
        expect(englishHtml).toContain('Step 2');
        expect(englishHtml).toContain('Deductive');
    });
});
