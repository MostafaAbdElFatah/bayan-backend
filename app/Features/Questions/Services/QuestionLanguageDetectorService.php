<?php

declare(strict_types=1);

namespace App\Features\Questions\Services;

use App\Features\Languages\Models\Language;
use Illuminate\Validation\ValidationException;

/**
 * Dynamically detects the most appropriate active platform language from a submitted question's
 * title and body using Unicode script analysis and multilingual lexical markers, falling back cleanly
 * to the request's active UI locale and then the platform's default active language.
 */
final class QuestionLanguageDetectorService
{
    /**
     * Canonical Latin-script language codes supported by the detector.
     *
     * @var list<string>
     */
    private const array LATIN_LANGUAGE_CODES = [
        'en',
        'fr',
        'es',
        'de',
        'it',
        'pt',
        'nl',
        'pl',
        'tr',
        'id',
        'ms',
        'vi',
        'sw',
    ];

    /**
     * Distinctive diacritic / character patterns for Latin-script languages.
     *
     * @var array<string, string>
     */
    private const array LATIN_DIACRITIC_PATTERNS = [
        'vi' => '/[ăâđêôơưảấầẩẫậắằẳẵặẻẽếềểễệỉĩỏốồổỗộớờởỡợủũứừửữựỳỷỹỵ]/iu',
        'pl' => '/[ąćęłńśźż]/iu',
        'tr' => '/[ğışİ]/u',
        'de' => '/[ßäöü]/iu',
        'fr' => '/[œæçèêëàâùûîï]/iu',
        'es' => '/[ñ¿¡]/iu',
        'pt' => '/[ãõ]/iu',
    ];

    /**
     * High-frequency function words and interrogatives per Latin-script language.
     *
     * @var array<string, list<string>>
     */
    private const array LATIN_STOPWORDS = [
        'en' => [
            'the', 'is', 'are', 'was', 'were', 'what', 'how', 'why', 'does', 'do', 'did',
            'can', 'could', 'should', 'would', 'between', 'from', 'with', 'that', 'this',
            'which', 'when', 'where', 'who', 'into', 'about', 'through', 'without', 'have', 'has',
        ],
        'fr' => [
            'les', 'des', 'une', 'est', 'sont', 'dans', 'pour', 'que', 'qui', 'sur',
            'avec', 'pas', 'plus', 'comment', 'pourquoi', 'quelle', 'quel', 'quelles', 'quels',
            'aux', 'par', 'cette', 'ces', 'entre', 'selon', 'être',
        ],
        'es' => [
            'los', 'las', 'una', 'del', 'por', 'para', 'con', 'cómo', 'qué', 'cuál',
            'cuáles', 'sobre', 'entre', 'pero', 'como', 'son', 'está', 'según', 'desde', 'hacia',
        ],
        'de' => [
            'der', 'die', 'das', 'und', 'ist', 'sind', 'nicht', 'wie', 'warum', 'was',
            'mit', 'von', 'auf', 'für', 'eine', 'einem', 'einer', 'eines', 'oder', 'über', 'durch',
        ],
        'it' => [
            'della', 'delle', 'degli', 'nella', 'sono', 'come', 'quale', 'quali', 'perché',
            'questo', 'questa', 'anche', 'essere', 'alla', 'alle', 'dalla', 'tra', 'sul', 'sulla',
        ],
        'pt' => [
            'não', 'são', 'uma', 'dos', 'das', 'pelo', 'pela', 'como', 'qual', 'quais',
            'sobre', 'para', 'com', 'mais', 'entre', 'por', 'nos', 'nas', 'esta', 'este',
        ],
        'nl' => [
            'het', 'een', 'van', 'voor', 'niet', 'met', 'wat', 'hoe', 'waarom', 'welke',
            'deze', 'naar', 'wordt', 'worden', 'zijn', 'over', 'door', 'ook', 'maar',
        ],
        'pl' => [
            'czy', 'jak', 'dlaczego', 'jest', 'są', 'nie', 'się', 'oraz', 'który', 'która',
            'które', 'przez', 'dla', 'tego', 'jaki', 'jaka', 'między', 'według',
        ],
        'tr' => [
            'bir', 'için', 'ile', 'nasıl', 'nedir', 'neden', 'olan', 'olarak', 'veya',
            'bu', 'şu', 'mı', 'mi', 'mu', 'mü', 'göre', 'arasındaki', 'hakkında', 've',
        ],
        'id' => [
            'yang', 'dan', 'dari', 'untuk', 'dengan', 'apakah', 'bagaimana', 'mengapa',
            'adalah', 'dalam', 'tidak', 'ini', 'itu', 'pada', 'atau', 'antara', 'menurut',
        ],
        'ms' => [
            'yang', 'dan', 'daripada', 'untuk', 'dengan', 'adakah', 'bagaimana', 'mengapa',
            'ialah', 'dalam', 'tidak', 'ini', 'itu', 'pada', 'atau', 'antara',
        ],
        'vi' => [
            'của', 'không', 'những', 'trong', 'được', 'như', 'nào', 'là', 'và', 'các',
            'cho', 'với', 'tại', 'sao', 'giữa', 'theo', 'một', 'này',
        ],
        'sw' => [
            'ya', 'na', 'kwa', 'katika', 'ni', 'je', 'kuhusu', 'kama', 'au', 'hii',
            'yake', 'gani', 'kati', 'kutoka', 'kwenye', 'vipi', 'kwanini', 'kwani',
        ],
    ];

    /**
     * Urdu function words used alongside Urdu-specific characters to distinguish Urdu from Arabic/Persian.
     *
     * @var list<string>
     */
    private const array URDU_STOPWORDS = [
        'کے', 'میں', 'کی', 'ہے', 'ہیں', 'اور', 'کا', 'سے', 'کیا', 'کو', 'پر', 'یہ',
    ];

    /**
     * Persian function words used alongside Persian characters to distinguish Persian from Arabic/Urdu.
     *
     * @var list<string>
     */
    private const array PERSIAN_STOPWORDS = [
        'است', 'چگونه', 'چرا', 'برای', 'باشد', 'آیا', 'این', 'های', 'دارد', 'شود', 'می',
    ];

    /**
     * Ukrainian function words used alongside Ukrainian Cyrillic letters to distinguish Ukrainian from Russian.
     *
     * @var list<string>
     */
    private const array UKRAINIAN_STOPWORDS = [
        'що', 'як', 'це', 'чи', 'від', 'для', 'або', 'про', 'який', 'бути',
    ];

    /**
     * Resolve an active `languages.id` dynamically from `$title` and `$body`, falling back to
     * `$fallbackLanguageId` (if active) and then the default active platform language.
     *
     * @throws ValidationException
     */
    public function resolveLanguageId(string $title, string $body, ?int $fallbackLanguageId = null): int
    {
        $activeLanguages = Language::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'code', 'is_default']);

        if ($activeLanguages->isEmpty()) {
            throw ValidationException::withMessages([
                'language_id' => [__('validation.exists', ['attribute' => 'language'])],
            ]);
        }

        /** @var array<string, int> $codeToId */
        $codeToId = [];
        /** @var list<string> $activeCodes */
        $activeCodes = [];
        $resolvedFallbackCode = null;
        $validFallbackId = null;
        $defaultLanguageId = null;

        foreach ($activeLanguages as $language) {
            $normalizedCode = strtolower(trim($language->code));
            $codeToId[$normalizedCode] = $language->id;
            $activeCodes[] = $normalizedCode;

            $primarySubtag = $this->primarySubtag($normalizedCode);
            if (! isset($codeToId[$primarySubtag])) {
                $codeToId[$primarySubtag] = $language->id;
            }

            if ($fallbackLanguageId !== null && $language->id === $fallbackLanguageId) {
                $validFallbackId = $language->id;
                $resolvedFallbackCode = $normalizedCode;
            }

            if ($defaultLanguageId === null && $language->is_default) {
                $defaultLanguageId = $language->id;
            }
        }

        $detectedCode = $this->detectLanguageCode(
            title: $title,
            body: $body,
            activeCodes: $activeCodes,
            fallbackCode: $resolvedFallbackCode,
        );

        if ($detectedCode !== null && isset($codeToId[$detectedCode])) {
            return $codeToId[$detectedCode];
        }

        if ($validFallbackId !== null) {
            return $validFallbackId;
        }

        if ($defaultLanguageId !== null) {
            return $defaultLanguageId;
        }

        /** @var Language $firstActive */
        $firstActive = $activeLanguages->first();

        return $firstActive->id;
    }

    /**
     * Pure text-based language code detector constrained to the provided active ISO codes.
     *
     * @param  list<string>  $activeCodes
     */
    public function detectLanguageCode(
        string $title,
        string $body,
        array $activeCodes = [],
        ?string $fallbackCode = null,
    ): ?string {
        $activeMap = $this->buildActiveCodeMap($activeCodes);

        if ($activeMap === []) {
            return null;
        }

        $fallbackPrimary = $fallbackCode !== null
            ? $this->primarySubtag(strtolower(trim($fallbackCode)))
            : null;
        $fallbackNormalized = $fallbackCode !== null
            ? strtolower(trim($fallbackCode))
            : null;
        $resolvedFallback = ($fallbackNormalized !== null && isset($activeMap[$fallbackNormalized]))
            ? $activeMap[$fallbackNormalized]
            : (($fallbackPrimary !== null && isset($activeMap[$fallbackPrimary])) ? $activeMap[$fallbackPrimary] : null);

        $combined = trim($title."\n".$body);

        if ($combined === '' || preg_match('/\p{L}/u', $combined) !== 1) {
            return $resolvedFallback;
        }

        $scriptCounts = [
            'arabic' => $this->countRegexMatches('/\p{Arabic}/u', $combined),
            'latin' => $this->countRegexMatches('/\p{Latin}/u', $combined),
            'cyrillic' => $this->countRegexMatches('/\p{Cyrillic}/u', $combined),
            'cjk_ja' => $this->countRegexMatches('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $combined),
            'hangul' => $this->countRegexMatches('/\p{Hangul}/u', $combined),
            'hebrew' => $this->countRegexMatches('/\p{Hebrew}/u', $combined),
            'greek' => $this->countRegexMatches('/\p{Greek}/u', $combined),
            'devanagari' => $this->countRegexMatches('/\p{Devanagari}/u', $combined),
            'thai' => $this->countRegexMatches('/\p{Thai}/u', $combined),
        ];

        arsort($scriptCounts);
        $dominantScript = array_key_first($scriptCounts);
        $dominantCount = $dominantScript !== null ? $scriptCounts[$dominantScript] : 0;

        if ($dominantScript === null || $dominantCount <= 0) {
            return $resolvedFallback;
        }

        $candidate = match ($dominantScript) {
            'arabic' => $this->detectArabicScriptLanguage($combined, $activeMap),
            'latin' => $this->detectLatinScriptLanguage($combined, $activeMap, $fallbackPrimary),
            'cyrillic' => $this->detectCyrillicScriptLanguage($combined, $activeMap),
            'cjk_ja' => preg_match('/[\p{Hiragana}\p{Katakana}]/u', $combined) === 1
                ? $this->pickFirstActive(['ja', 'zh'], $activeMap)
                : $this->pickFirstActive(['zh', 'ja'], $activeMap),
            'hangul' => $this->pickFirstActive(['ko'], $activeMap),
            'hebrew' => $this->pickFirstActive(['he'], $activeMap),
            'greek' => $this->pickFirstActive(['el'], $activeMap),
            'devanagari' => $this->pickFirstActive(['hi'], $activeMap),
            'thai' => $this->pickFirstActive(['th'], $activeMap),
            default => null,
        };

        return $candidate ?? $resolvedFallback;
    }

    /**
     * Distinguish Arabic (`ar`), Persian (`fa`), and Urdu (`ur`) within Arabic-script text.
     *
     * @param  array<string, string>  $activeMap
     */
    private function detectArabicScriptLanguage(string $text, array $activeMap): ?string
    {
        $tokens = $this->tokenizeWords($text);

        $hasUrduChars = preg_match('/[ٹڈڑںےہھ]/u', $text) === 1;
        $urduWordHits = $this->countStopwordHits($tokens, self::URDU_STOPWORDS);

        if ($hasUrduChars || $urduWordHits >= 2) {
            return $this->pickFirstActive(['ur', 'fa', 'ar'], $activeMap);
        }

        $hasPersianExclusiveChars = preg_match('/[پچژگ]/u', $text) === 1;
        $hasPersianKafOrYeh = preg_match('/[کی]/u', $text) === 1;
        $persianWordHits = $this->countStopwordHits($tokens, self::PERSIAN_STOPWORDS);

        if ($hasPersianExclusiveChars || ($hasPersianKafOrYeh && $persianWordHits >= 2) || $persianWordHits >= 3) {
            return $this->pickFirstActive(['fa', 'ar', 'ur'], $activeMap);
        }

        return $this->pickFirstActive(['ar', 'fa', 'ur'], $activeMap);
    }

    /**
     * Distinguish Russian (`ru`) and Ukrainian (`uk`) within Cyrillic-script text.
     *
     * @param  array<string, string>  $activeMap
     */
    private function detectCyrillicScriptLanguage(string $text, array $activeMap): ?string
    {
        $hasUkrainianChars = preg_match('/[іїєґІЇЄҐ]/u', $text) === 1;
        $tokens = $this->tokenizeWords(mb_strtolower($text, 'UTF-8'));
        $ukrainianHits = $this->countStopwordHits($tokens, self::UKRAINIAN_STOPWORDS);

        if ($hasUkrainianChars || $ukrainianHits >= 2) {
            return $this->pickFirstActive(['uk', 'ru'], $activeMap);
        }

        return $this->pickFirstActive(['ru', 'uk'], $activeMap);
    }

    /**
     * Score active Latin-script languages using characteristic diacritics and function-word frequency.
     *
     * @param  array<string, string>  $activeMap
     */
    private function detectLatinScriptLanguage(
        string $text,
        array $activeMap,
        ?string $fallbackPrimary,
    ): ?string {
        $activeLatinCodes = [];

        foreach (self::LATIN_LANGUAGE_CODES as $latinCode) {
            if (isset($activeMap[$latinCode])) {
                $activeLatinCodes[] = $latinCode;
            }
        }

        if ($activeLatinCodes === []) {
            return null;
        }

        if (count($activeLatinCodes) === 1) {
            return $activeMap[$activeLatinCodes[0]];
        }

        $lower = mb_strtolower($text, 'UTF-8');
        $tokens = $this->tokenizeWords($lower);

        $bestCode = null;
        $bestScore = 0;

        foreach ($activeLatinCodes as $code) {
            $score = 0;

            if (isset(self::LATIN_DIACRITIC_PATTERNS[$code])) {
                $score += $this->countRegexMatches(self::LATIN_DIACRITIC_PATTERNS[$code], $text) * 3;
            }

            if (isset(self::LATIN_STOPWORDS[$code])) {
                $score += $this->countStopwordHits($tokens, self::LATIN_STOPWORDS[$code]) * 2;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCode = $code;
            } elseif ($score === $bestScore && $score > 0 && $bestCode !== null) {
                if ($code === $fallbackPrimary || ($bestCode !== $fallbackPrimary && $code === 'en')) {
                    $bestCode = $code;
                }
            }
        }

        if ($bestCode !== null && $bestScore > 0) {
            return $activeMap[$bestCode];
        }

        if ($fallbackPrimary !== null && in_array($fallbackPrimary, $activeLatinCodes, true)) {
            return $activeMap[$fallbackPrimary];
        }

        if (isset($activeMap['en'])) {
            return $activeMap['en'];
        }

        return $activeMap[$activeLatinCodes[0]];
    }

    /**
     * Build a normalized lookup map from primary/exact codes to canonical active codes.
     *
     * @param  list<string>  $activeCodes
     * @return array<string, string>
     */
    private function buildActiveCodeMap(array $activeCodes): array
    {
        $codes = $activeCodes !== []
            ? $activeCodes
            : [
                'ar', 'en', 'fa', 'ur', 'he',
                'fr', 'es', 'de', 'it', 'pt', 'ru', 'nl', 'pl', 'uk', 'tr', 'el',
                'zh', 'ja', 'ko', 'hi', 'id', 'ms', 'th', 'vi',
                'sw',
            ];

        $map = [];

        foreach ($codes as $rawCode) {
            $normalized = strtolower(trim($rawCode));

            if ($normalized === '') {
                continue;
            }

            $map[$normalized] = $normalized;

            $primary = $this->primarySubtag($normalized);
            if (! isset($map[$primary])) {
                $map[$primary] = $normalized;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $candidates
     * @param  array<string, string>  $activeMap
     */
    private function pickFirstActive(array $candidates, array $activeMap): ?string
    {
        foreach ($candidates as $candidate) {
            if (isset($activeMap[$candidate])) {
                return $activeMap[$candidate];
            }
        }

        return null;
    }

    /**
     * Extract Unicode letter word tokens from a string.
     *
     * @return list<string>
     */
    private function tokenizeWords(string $text): array
    {
        $parts = preg_split('/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($parts) ? array_values($parts) : [];
    }

    /**
     * Count how many tokens appear in the given stopword list.
     *
     * @param  list<string>  $tokens
     * @param  list<string>  $stopwords
     */
    private function countStopwordHits(array $tokens, array $stopwords): int
    {
        if ($tokens === [] || $stopwords === []) {
            return 0;
        }

        $lookup = array_fill_keys($stopwords, true);
        $hits = 0;

        foreach ($tokens as $token) {
            if (isset($lookup[$token])) {
                $hits++;
            }
        }

        return $hits;
    }

    private function countRegexMatches(string $pattern, string $subject): int
    {
        $count = preg_match_all($pattern, $subject);

        return is_int($count) ? $count : 0;
    }

    private function primarySubtag(string $normalizedCode): string
    {
        $parts = preg_split('/[-_]/', $normalizedCode);

        return is_array($parts) && isset($parts[0]) && $parts[0] !== ''
            ? $parts[0]
            : $normalizedCode;
    }
}
