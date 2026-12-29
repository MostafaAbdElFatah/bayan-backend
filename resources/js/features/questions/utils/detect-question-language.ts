import { getLocaleDirection } from '@/shared/lib/localization';
import type { SharedLanguage } from '@/shared/types';
import type { TextDirection } from '../types/question.types';

export type DetectedQuestionLanguage = {
    readonly detected: boolean;
    readonly code: string | undefined;
    readonly direction: TextDirection | 'auto';
    readonly language: SharedLanguage | null;
};

const LATIN_LANGUAGE_CODES = [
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
] as const;

const LATIN_DIACRITIC_PATTERNS: Partial<Record<string, RegExp>> = {
    vi: /[ăâđêôơưảấầẩẫậắằẳẵặẻẽếềểễệỉĩỏốồổỗộớờởỡợủũứừửữựỳỷỹỵ]/giu,
    pl: /[ąćęłńśźż]/giu,
    tr: /[ğışİ]/gu,
    de: /[ßäöü]/giu,
    fr: /[œæçèêëàâùûîï]/giu,
    es: /[ñ¿¡]/giu,
    pt: /[ãõ]/giu,
};

const LATIN_STOPWORDS: Partial<Record<string, readonly string[]>> = {
    en: [
        'the',
        'is',
        'are',
        'was',
        'were',
        'what',
        'how',
        'why',
        'does',
        'do',
        'did',
        'can',
        'could',
        'should',
        'would',
        'between',
        'from',
        'with',
        'that',
        'this',
        'which',
        'when',
        'where',
        'who',
        'into',
        'about',
        'through',
        'without',
        'have',
        'has',
    ],
    fr: [
        'les',
        'des',
        'une',
        'est',
        'sont',
        'dans',
        'pour',
        'que',
        'qui',
        'sur',
        'avec',
        'pas',
        'plus',
        'comment',
        'pourquoi',
        'quelle',
        'quel',
        'quelles',
        'quels',
        'aux',
        'par',
        'cette',
        'ces',
        'entre',
        'selon',
        'être',
    ],
    es: [
        'los',
        'las',
        'una',
        'del',
        'por',
        'para',
        'con',
        'cómo',
        'qué',
        'cuál',
        'cuáles',
        'sobre',
        'entre',
        'pero',
        'como',
        'son',
        'está',
        'según',
        'desde',
        'hacia',
    ],
    de: [
        'der',
        'die',
        'das',
        'und',
        'ist',
        'sind',
        'nicht',
        'wie',
        'warum',
        'was',
        'mit',
        'von',
        'auf',
        'für',
        'eine',
        'einem',
        'einer',
        'eines',
        'oder',
        'über',
        'durch',
    ],
    it: [
        'della',
        'delle',
        'degli',
        'nella',
        'sono',
        'come',
        'quale',
        'quali',
        'perché',
        'questo',
        'questa',
        'anche',
        'essere',
        'alla',
        'alle',
        'dalla',
        'tra',
        'sul',
        'sulla',
    ],
    pt: [
        'não',
        'são',
        'uma',
        'dos',
        'das',
        'pelo',
        'pela',
        'como',
        'qual',
        'quais',
        'sobre',
        'para',
        'com',
        'mais',
        'entre',
        'por',
        'nos',
        'nas',
        'esta',
        'este',
    ],
    nl: [
        'het',
        'een',
        'van',
        'voor',
        'niet',
        'met',
        'wat',
        'hoe',
        'waarom',
        'welke',
        'deze',
        'naar',
        'wordt',
        'worden',
        'zijn',
        'over',
        'door',
        'ook',
        'maar',
    ],
    pl: [
        'czy',
        'jak',
        'dlaczego',
        'jest',
        'są',
        'nie',
        'się',
        'oraz',
        'który',
        'która',
        'które',
        'przez',
        'dla',
        'tego',
        'jaki',
        'jaka',
        'między',
        'według',
    ],
    tr: [
        'bir',
        'için',
        'ile',
        'nasıl',
        'nedir',
        'neden',
        'olan',
        'olarak',
        'veya',
        'bu',
        'şu',
        'mı',
        'mi',
        'mu',
        'mü',
        'göre',
        'arasındaki',
        'hakkında',
        've',
    ],
    id: [
        'yang',
        'dan',
        'dari',
        'untuk',
        'dengan',
        'apakah',
        'bagaimana',
        'mengapa',
        'adalah',
        'dalam',
        'tidak',
        'ini',
        'itu',
        'pada',
        'atau',
        'antara',
        'menurut',
    ],
    ms: [
        'yang',
        'dan',
        'daripada',
        'untuk',
        'dengan',
        'adakah',
        'bagaimana',
        'mengapa',
        'ialah',
        'dalam',
        'tidak',
        'ini',
        'itu',
        'pada',
        'atau',
        'antara',
    ],
    vi: [
        'của',
        'không',
        'những',
        'trong',
        'được',
        'như',
        'nào',
        'là',
        'và',
        'các',
        'cho',
        'với',
        'tại',
        'sao',
        'giữa',
        'theo',
        'một',
        'này',
    ],
    sw: [
        'ya',
        'na',
        'kwa',
        'katika',
        'ni',
        'je',
        'kuhusu',
        'kama',
        'au',
        'hii',
        'yake',
        'gani',
        'kati',
        'kutoka',
        'kwenye',
        'vipi',
        'kwanini',
        'kwani',
    ],
};

const URDU_STOPWORDS = [
    'کے',
    'میں',
    'کی',
    'ہے',
    'ہیں',
    'اور',
    'کا',
    'سے',
    'کیا',
    'کو',
    'پر',
    'یہ',
] as const;

const PERSIAN_STOPWORDS = [
    'است',
    'چگونه',
    'چرا',
    'برای',
    'باشد',
    'آیا',
    'این',
    'های',
    'دارد',
    'شود',
    'می',
] as const;

const UKRAINIAN_STOPWORDS = [
    'що',
    'як',
    'це',
    'чи',
    'від',
    'для',
    'або',
    'про',
    'який',
    'бути',
] as const;

const DEFAULT_ACTIVE_CODES = [
    'ar',
    'en',
    'fa',
    'ur',
    'he',
    'fr',
    'es',
    'de',
    'it',
    'pt',
    'ru',
    'nl',
    'pl',
    'uk',
    'tr',
    'el',
    'zh',
    'ja',
    'ko',
    'hi',
    'id',
    'ms',
    'th',
    'vi',
    'sw',
] as const;

function primarySubtag(code: string): string {
    const [primary] = code.split(/[-_]/);

    return primary && primary.length > 0 ? primary : code;
}

function countMatches(pattern: RegExp, text: string): number {
    const globalPattern = pattern.global
        ? pattern
        : new RegExp(pattern.source, `${pattern.flags.replace('g', '')}g`);

    return text.match(globalPattern)?.length ?? 0;
}

function tokenizeWords(text: string): string[] {
    return text.split(/[^\p{L}]+/u).filter((token) => token.length > 0);
}

function countStopwordHits(
    tokens: readonly string[],
    stopwords: readonly string[],
): number {
    if (tokens.length === 0 || stopwords.length === 0) {
        return 0;
    }

    const lookup = new Set(stopwords);
    let hits = 0;

    for (const token of tokens) {
        if (lookup.has(token)) {
            hits += 1;
        }
    }

    return hits;
}

function pickFirstActive(
    candidates: readonly string[],
    activeMap: ReadonlyMap<string, string>,
): string | null {
    for (const candidate of candidates) {
        const resolved = activeMap.get(candidate);

        if (resolved) {
            return resolved;
        }
    }

    return null;
}

function detectArabicScriptCode(
    text: string,
    activeMap: ReadonlyMap<string, string>,
): string | null {
    const tokens = tokenizeWords(text);
    const hasUrduChars = /[ٹڈڑںےہھ]/u.test(text);
    const urduHits = countStopwordHits(tokens, URDU_STOPWORDS);

    if (hasUrduChars || urduHits >= 2) {
        return pickFirstActive(['ur', 'fa', 'ar'], activeMap);
    }

    const hasPersianExclusiveChars = /[پچژگ]/u.test(text);
    const hasPersianKafOrYeh = /[کی]/u.test(text);
    const persianHits = countStopwordHits(tokens, PERSIAN_STOPWORDS);

    if (
        hasPersianExclusiveChars ||
        (hasPersianKafOrYeh && persianHits >= 2) ||
        persianHits >= 3
    ) {
        return pickFirstActive(['fa', 'ar', 'ur'], activeMap);
    }

    return pickFirstActive(['ar', 'fa', 'ur'], activeMap);
}

function detectCyrillicScriptCode(
    text: string,
    activeMap: ReadonlyMap<string, string>,
): string | null {
    const hasUkrainianChars = /[іїєґІЇЄҐ]/u.test(text);
    const tokens = tokenizeWords(text.toLowerCase());
    const ukrainianHits = countStopwordHits(tokens, UKRAINIAN_STOPWORDS);

    if (hasUkrainianChars || ukrainianHits >= 2) {
        return pickFirstActive(['uk', 'ru'], activeMap);
    }

    return pickFirstActive(['ru', 'uk'], activeMap);
}

function detectLatinScriptCode(
    text: string,
    activeMap: ReadonlyMap<string, string>,
    fallbackPrimary: string | null,
): string | null {
    const activeLatinCodes = LATIN_LANGUAGE_CODES.filter((code) =>
        activeMap.has(code),
    );

    if (activeLatinCodes.length === 0) {
        return null;
    }

    if (activeLatinCodes.length === 1) {
        return activeMap.get(activeLatinCodes[0]) ?? null;
    }

    const tokens = tokenizeWords(text.toLowerCase());
    let bestCode: string | null = null;
    let bestScore = 0;

    for (const code of activeLatinCodes) {
        let score = 0;
        const diacriticPattern = LATIN_DIACRITIC_PATTERNS[code];

        if (diacriticPattern) {
            score += countMatches(diacriticPattern, text) * 3;
        }

        const stopwords = LATIN_STOPWORDS[code];

        if (stopwords) {
            score += countStopwordHits(tokens, stopwords) * 2;
        }

        if (score > bestScore) {
            bestScore = score;
            bestCode = code;
        } else if (score === bestScore && score > 0 && bestCode !== null) {
            if (
                code === fallbackPrimary ||
                (bestCode !== fallbackPrimary && code === 'en')
            ) {
                bestCode = code;
            }
        }
    }

    if (bestCode !== null && bestScore > 0) {
        return activeMap.get(bestCode) ?? null;
    }

    if (
        fallbackPrimary !== null &&
        activeLatinCodes.includes(
            fallbackPrimary as (typeof LATIN_LANGUAGE_CODES)[number],
        )
    ) {
        return activeMap.get(fallbackPrimary) ?? null;
    }

    return activeMap.get('en') ?? activeMap.get(activeLatinCodes[0]) ?? null;
}

/**
 * Dynamically detect the question's active platform language from typed title and body text,
 * mirroring backend `QuestionLanguageDetectorService` script and lexical heuristics.
 */
export function detectQuestionLanguage(
    title: string,
    body: string,
    availableLanguages?: readonly SharedLanguage[],
    fallbackCode?: string | null,
): DetectedQuestionLanguage {
    const combined = `${title}\n${body}`.trim();

    if (combined.length === 0 || !/\p{L}/u.test(combined)) {
        return {
            detected: false,
            code: undefined,
            direction: 'auto',
            language: null,
        };
    }

    const activeCodes =
        availableLanguages && availableLanguages.length > 0
            ? availableLanguages.map((language) => language.code)
            : DEFAULT_ACTIVE_CODES;

    const activeMap = new Map<string, string>();
    for (const rawCode of activeCodes) {
        const normalized = rawCode.trim().toLowerCase();

        if (!normalized) {
            continue;
        }

        activeMap.set(normalized, normalized);
        const primary = primarySubtag(normalized);

        if (!activeMap.has(primary)) {
            activeMap.set(primary, normalized);
        }
    }

    if (activeMap.size === 0) {
        return {
            detected: false,
            code: undefined,
            direction: 'auto',
            language: null,
        };
    }

    const fallbackPrimary = fallbackCode
        ? primarySubtag(fallbackCode.trim().toLowerCase())
        : null;

    const scriptCounts: ReadonlyArray<readonly [string, number]> = [
        ['arabic', countMatches(/\p{Script=Arabic}/gu, combined)],
        ['latin', countMatches(/\p{Script=Latin}/gu, combined)],
        ['cyrillic', countMatches(/\p{Script=Cyrillic}/gu, combined)],
        [
            'cjk_ja',
            countMatches(
                /[\p{Script=Han}\p{Script=Hiragana}\p{Script=Katakana}]/gu,
                combined,
            ),
        ],
        ['hangul', countMatches(/\p{Script=Hangul}/gu, combined)],
        ['hebrew', countMatches(/\p{Script=Hebrew}/gu, combined)],
        ['greek', countMatches(/\p{Script=Greek}/gu, combined)],
        ['devanagari', countMatches(/\p{Script=Devanagari}/gu, combined)],
        ['thai', countMatches(/\p{Script=Thai}/gu, combined)],
    ];

    let dominantScript: string | null = null;
    let dominantCount = 0;

    for (const [script, count] of scriptCounts) {
        if (count > dominantCount) {
            dominantCount = count;
            dominantScript = script;
        }
    }

    if (!dominantScript || dominantCount <= 0) {
        return {
            detected: false,
            code: undefined,
            direction: 'auto',
            language: null,
        };
    }

    let detectedCode: string | null = null;

    switch (dominantScript) {
        case 'arabic':
            detectedCode = detectArabicScriptCode(combined, activeMap);
            break;
        case 'latin':
            detectedCode = detectLatinScriptCode(
                combined,
                activeMap,
                fallbackPrimary,
            );
            break;
        case 'cyrillic':
            detectedCode = detectCyrillicScriptCode(combined, activeMap);
            break;
        case 'cjk_ja':
            detectedCode = /[\p{Script=Hiragana}\p{Script=Katakana}]/u.test(
                combined,
            )
                ? pickFirstActive(['ja', 'zh'], activeMap)
                : pickFirstActive(['zh', 'ja'], activeMap);
            break;
        case 'hangul':
            detectedCode = pickFirstActive(['ko'], activeMap);
            break;
        case 'hebrew':
            detectedCode = pickFirstActive(['he'], activeMap);
            break;
        case 'greek':
            detectedCode = pickFirstActive(['el'], activeMap);
            break;
        case 'devanagari':
            detectedCode = pickFirstActive(['hi'], activeMap);
            break;
        case 'thai':
            detectedCode = pickFirstActive(['th'], activeMap);
            break;
        default:
            detectedCode = null;
    }

    if (!detectedCode) {
        return {
            detected: false,
            code: undefined,
            direction: 'auto',
            language: null,
        };
    }

    const matchedLanguage =
        availableLanguages?.find(
            (item) =>
                item.code.trim().toLowerCase() === detectedCode ||
                primarySubtag(item.code.trim().toLowerCase()) === detectedCode,
        ) ?? null;

    const direction = getLocaleDirection(
        matchedLanguage?.code ?? detectedCode,
        matchedLanguage?.direction,
    );

    return {
        detected: true,
        code: matchedLanguage?.code ?? detectedCode,
        direction,
        language: matchedLanguage,
    };
}
