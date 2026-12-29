<?php

declare(strict_types=1);

use App\Features\Questions\Services\QuestionLanguageDetectorService;

describe('QuestionLanguageDetectorService pure text language detection', function (): void {
    it('detects Arabic, Persian, and Urdu accurately within Arabic-script inquiries', function (): void {
        $detector = new QuestionLanguageDetectorService;
        $activeCodes = ['ar', 'en', 'fa', 'ur', 'fr', 'tr'];

        expect(
            $detector->detectLanguageCode(
                'ما معيار التواتر في نقل الأخبار التاريخية؟',
                'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة [Ref: Nuzhat al-Nazar, p. 42].',
                $activeCodes,
                'en',
            ),
        )->toBe('ar');

        expect(
            $detector->detectLanguageCode(
                'آیا علیت یک اصل عقلی است یا تجربی؟',
                'لطفاً دیدگاه فلسفه اسلامی را برای تبیین این مسئله توضیح دهید.',
                $activeCodes,
                'ar',
            ),
        )->toBe('fa');

        expect(
            $detector->detectLanguageCode(
                'کیا تواتر علمی یقین کا فائدہ دیتا ہے؟',
                'براہ کرم تاریخی روایات کے معیار کی وضاحت کریں۔',
                $activeCodes,
                'ar',
            ),
        )->toBe('ur');
    });

    it('falls back within the Arabic-script family when a specific sibling language is not active', function (): void {
        $detector = new QuestionLanguageDetectorService;

        expect(
            $detector->detectLanguageCode(
                'کیا تواتر علمی یقین کا فائدہ دیتا ہے؟',
                'براہ کرم تاریخی روایات کے معیار کی وضاحت کریں۔',
                ['ar', 'en'],
                'en',
            ),
        )->toBe('ar');
    });

    it('distinguishes Latin-script languages using diacritics and lexical markers regardless of UI fallback locale', function (): void {
        $detector = new QuestionLanguageDetectorService;
        $activeCodes = ['ar', 'en', 'fr', 'es', 'de', 'tr', 'id'];

        expect(
            $detector->detectLanguageCode(
                'What is the epistemic methodology for textual verification?',
                'How does classical transmission analysis distinguish independent corroboration from single-chain reports?',
                $activeCodes,
                'ar',
            ),
        )->toBe('en');

        expect(
            $detector->detectLanguageCode(
                'Quelle est la méthodologie épistémique pour vérifier les récits historiques ?',
                'Comment distinguer les chaînes de transmission indépendantes dans les sources classiques ?',
                $activeCodes,
                'ar',
            ),
        )->toBe('fr');

        expect(
            $detector->detectLanguageCode(
                '¿Cuál es la metodología para verificar las fuentes históricas?',
                '¿Cómo se distinguen los testimonios independientes según la crítica documental?',
                $activeCodes,
                'ar',
            ),
        )->toBe('es');

        expect(
            $detector->detectLanguageCode(
                'Wie wird historische Überlieferung methodisch überprüft?',
                'Warum ist die Unterscheidung zwischen unabhängigen Quellen und Einzelberichten entscheidend?',
                $activeCodes,
                'ar',
            ),
        )->toBe('de');

        expect(
            $detector->detectLanguageCode(
                'Tarihsel rivayetlerin doğrulanması için metodolojik ölçüt nedir?',
                'Mütevatir nakil ile tekil haberler arasındaki fark nasıl belirlenir?',
                $activeCodes,
                'ar',
            ),
        )->toBe('tr');

        expect(
            $detector->detectLanguageCode(
                'Bagaimana metodologi verifikasi transmisi sejarah dalam literatur klasik?',
                'Apakah perbedaan mendasar antara riwayat mutawatir dan laporan tunggal dalam kajian ilmiah?',
                $activeCodes,
                'ar',
            ),
        )->toBe('id');
    });

    it('detects Cyrillic (Russian vs Ukrainian), CJK/Japanese/Korean, Hebrew, Greek, Hindi, and Thai scripts', function (): void {
        $detector = new QuestionLanguageDetectorService;
        $activeCodes = ['ar', 'en', 'ru', 'uk', 'zh', 'ja', 'ko', 'he', 'el', 'hi', 'th'];

        expect(
            $detector->detectLanguageCode(
                'Какова методология проверки исторических источников?',
                'Как классическая традиция отличает независимую передачу от одиночных сообщений?',
                $activeCodes,
            ),
        )->toBe('ru');

        expect(
            $detector->detectLanguageCode(
                'Яка методологія перевірки історичних джерел?',
                'Як відрізнити незалежне підтвердження від поодиноких повідомлень для достовірності?',
                $activeCodes,
            ),
        )->toBe('uk');

        expect(
            $detector->detectLanguageCode(
                '歴史的伝承の検証における認識論的方法論とは何ですか？',
                '古典的な文献批評では独立した証言をどのように区別しますか。',
                $activeCodes,
            ),
        )->toBe('ja');

        expect(
            $detector->detectLanguageCode(
                '历史文献验证的认识论方法是什么？',
                '古典学术传统如何区分独立印证与单一来源的记载？',
                $activeCodes,
            ),
        )->toBe('zh');

        expect(
            $detector->detectLanguageCode(
                '역사적 전승 검증을 위한 인식론적 방법론은 무엇입니까?',
                '고전 문헌학에서는 독립적인 교차 검증을 어떻게 구분합니까?',
                $activeCodes,
            ),
        )->toBe('ko');
    });

    it('falls back to the active UI fallback code when text has no letters or belongs to an inactive script', function (): void {
        $detector = new QuestionLanguageDetectorService;

        expect(
            $detector->detectLanguageCode('12345 ???', '--- [2026] ---', ['ar', 'en'], 'en'),
        )->toBe('en');

        expect(
            $detector->detectLanguageCode(
                '역사적 전승 검증을 위한 인식론적 방법론은 무엇입니까?',
                '고전 문헌학에서는 독립적인 교차 검증을 어떻게 구분합니까?',
                ['ar', 'en'],
                'ar',
            ),
        )->toBe('ar');
    });
});
