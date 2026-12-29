import { describe, expect, it } from 'vite-plus/test';
import type { SharedLanguage } from '@/shared/types';
import { detectQuestionLanguage } from '../utils/detect-question-language';

const AVAILABLE_LANGUAGES: readonly SharedLanguage[] = [
    {
        id: 1,
        code: 'ar',
        name: 'العربية',
        direction: 'rtl',
        is_default: true,
    },
    {
        id: 2,
        code: 'en',
        name: 'English',
        direction: 'ltr',
        is_default: false,
    },
    {
        id: 3,
        code: 'fa',
        name: 'فارسی',
        direction: 'rtl',
        is_default: false,
    },
    {
        id: 4,
        code: 'ur',
        name: 'اردو',
        direction: 'rtl',
        is_default: false,
    },
    {
        id: 5,
        code: 'fr',
        name: 'Français',
        direction: 'ltr',
        is_default: false,
    },
    {
        id: 6,
        code: 'tr',
        name: 'Türkçe',
        direction: 'ltr',
        is_default: false,
    },
    {
        id: 7,
        code: 'id',
        name: 'Bahasa Indonesia',
        direction: 'ltr',
        is_default: false,
    },
];

describe('detectQuestionLanguage dynamic client-side language detection', () => {
    it('returns undetected auto-direction state when title and body have no letters', () => {
        expect(
            detectQuestionLanguage(
                '',
                '12345 ??? [2026]',
                AVAILABLE_LANGUAGES,
                'ar',
            ),
        ).toEqual({
            detected: false,
            code: undefined,
            direction: 'auto',
            language: null,
        });
    });

    it('distinguishes Arabic, Persian, and Urdu with RTL directionality', () => {
        const arabic = detectQuestionLanguage(
            'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد.',
            AVAILABLE_LANGUAGES,
            'en',
        );
        expect(arabic.detected).toBe(true);
        expect(arabic.code).toBe('ar');
        expect(arabic.direction).toBe('rtl');
        expect(arabic.language?.id).toBe(1);

        const persian = detectQuestionLanguage(
            'آیا علیت یک اصل عقلی است یا تجربی؟',
            'لطفاً دیدگاه فلسفه اسلامی را برای تبیین این مسئله توضیح دهید.',
            AVAILABLE_LANGUAGES,
            'ar',
        );
        expect(persian.code).toBe('fa');
        expect(persian.direction).toBe('rtl');

        const urdu = detectQuestionLanguage(
            'کیا تواتر علمی یقین کا فائدہ دیتا ہے؟',
            'براہ کرم تاریخی روایات کے معیار کی وضاحت کریں۔',
            AVAILABLE_LANGUAGES,
            'ar',
        );
        expect(urdu.code).toBe('ur');
        expect(urdu.direction).toBe('rtl');
    });

    it('distinguishes English, French, Turkish, and Indonesian with LTR directionality regardless of RTL UI locale', () => {
        expect(
            detectQuestionLanguage(
                'What is the epistemic methodology for textual verification?',
                'How does classical transmission analysis distinguish independent corroboration?',
                AVAILABLE_LANGUAGES,
                'ar',
            ).code,
        ).toBe('en');

        expect(
            detectQuestionLanguage(
                'Quelle est la méthodologie épistémique pour vérifier les récits ?',
                'Comment distinguer les chaînes de transmission dans les sources ?',
                AVAILABLE_LANGUAGES,
                'ar',
            ).code,
        ).toBe('fr');

        expect(
            detectQuestionLanguage(
                'Tarihsel rivayetlerin doğrulanması için metodolojik ölçüt nedir?',
                'Mütevatir nakil ile tekil haberler arasındaki fark nasıl belirlenir?',
                AVAILABLE_LANGUAGES,
                'ar',
            ).code,
        ).toBe('tr');

        expect(
            detectQuestionLanguage(
                'Bagaimana metodologi verifikasi transmisi sejarah dalam literatur klasik?',
                'Apakah perbedaan mendasar antara riwayat mutawatir dan laporan tunggal?',
                AVAILABLE_LANGUAGES,
                'ar',
            ).code,
        ).toBe('id');
    });
});
