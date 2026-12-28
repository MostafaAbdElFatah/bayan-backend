import type { SearchVectorKey } from '../types/question.types';

export type QuestionsReaderCopy = {
    pageTitle: string;
    pageSubtitle: string;
    searchPlaceholder: string;
    searchButton: string;
    clearFilters: string;
    sortLabel: string;
    sortLatest: string;
    sortOldest: string;
    categoriesHeading: string;
    allCategories: string;
    tagsHeading: string;
    resultsSummary: (total: number) => string;
    matchedInLabel: string;
    vectorLabels: Record<SearchVectorKey, string>;
    emptyTitle: string;
    emptyDescription: string;
    previousPage: string;
    nextPage: string;
    pageIndicator: (current: number, last: number) => string;
    byAuthor: (name: string) => string;
    availableInLabel: string;
    answersHeading: (count: number) => string;
    noAnswersYet: string;
    shortAnswerTab: string;
    detailedAnswerTab: string;
    citationsHeading: string;
    methodologyHeading: string;
    stepLabel: (order: number) => string;
    relatedQuestionsHeading: string;
    noRelatedQuestions: string;
    commentsHeading: string;
    noComments: string;
    backToQuestions: string;
    fallbackTitle: string;
    fallbackBody: (requested: string, displayed: string) => string;
};

const ARABIC_COPY: QuestionsReaderCopy = {
    pageTitle: 'موسوعة الأسئلة والإجابات',
    pageSubtitle:
        'استعرض الأسئلة المعتمدة وابحث عبر النصوص والإجابات والوسوم والتصنيفات في لغة العرض المختارة.',
    searchPlaceholder: 'ابحث في الأسئلة، الإجابات، الوسوم، أو التصنيفات...',
    searchButton: 'بحث',
    clearFilters: 'مسح عوامل التصفية',
    sortLabel: 'الترتيب',
    sortLatest: 'الأحدث أولاً',
    sortOldest: 'الأقدم أولاً',
    categoriesHeading: 'التصنيفات الموضوعية',
    allCategories: 'جميع التصنيفات',
    tagsHeading: 'الوسوم',
    resultsSummary: (total) =>
        total === 0
            ? 'لا توجد نتائج مطابقة'
            : `إجمالي النتائج المعتمدة: ${total}`,
    matchedInLabel: 'تطابق في:',
    vectorLabels: {
        question: 'نص السؤال',
        answer: 'الإجابة',
        tag: 'الوسم',
        category: 'التصنيف',
    },
    emptyTitle: 'لم يُعثر على أسئلة منشورة تطابق بحثك',
    emptyDescription:
        'جرِّب تعديل عبارة البحث أو إزالة بعض محددات التصنيف والوسم في اللغة الحالية.',
    previousPage: 'السابق',
    nextPage: 'التالي',
    pageIndicator: (current, last) => `صفحة ${current} من ${last}`,
    byAuthor: (name) => `بواسطة ${name}`,
    availableInLabel: 'اللغات المعتمدة:',
    answersHeading: (count) => `الإجابات العلمية المعتمدة (${count})`,
    noAnswersYet: 'لا توجد إجابات منشورة لهذا السؤال حتى الآن.',
    shortAnswerTab: 'الإجابة المختصرة',
    detailedAnswerTab: 'التفصيل البرهاني',
    citationsHeading: 'المراجع والاستشهادات الموثقة',
    methodologyHeading: 'خطوات منهجية الاستدلال',
    stepLabel: (order) => `الخطوة ${order}`,
    relatedQuestionsHeading: 'أسئلة ذات صلة',
    noRelatedQuestions: 'لا توجد أسئلة مرتبطة منشورة حالياً.',
    commentsHeading: 'التعليقات المنشورة',
    noComments: 'لا توجد تعليقات على هذا السؤال بعد.',
    backToQuestions: 'العودة إلى الأسئلة',
    fallbackTitle: 'الترجمة بلغة العرض المطلوبة غير متوفرة بعد',
    fallbackBody: (requested, displayed) =>
        `لم تُعتمد ترجمة لهذا السؤال باللغة المطلوبة (${requested.toUpperCase()}) حتى الآن؛ يُعرض النص المعتمد باللغة الافتراضية للمنصة (${displayed.toUpperCase()}).`,
};

const ENGLISH_COPY: QuestionsReaderCopy = {
    pageTitle: 'Published Questions & Knowledge Base',
    pageSubtitle:
        'Browse peer-reviewed questions and search across questions, answers, tags, and categories in your selected language.',
    searchPlaceholder: 'Search questions, answers, tags, or categories...',
    searchButton: 'Search',
    clearFilters: 'Clear filters',
    sortLabel: 'Sort',
    sortLatest: 'Newest first',
    sortOldest: 'Oldest first',
    categoriesHeading: 'Categories',
    allCategories: 'All categories',
    tagsHeading: 'Tags',
    resultsSummary: (total) =>
        total === 1 ? '1 published question' : `${total} published questions`,
    matchedInLabel: 'Matched in:',
    vectorLabels: {
        question: 'Question',
        answer: 'Answer',
        tag: 'Tag',
        category: 'Category',
    },
    emptyTitle: 'No published questions match your current filters',
    emptyDescription:
        'Try broadening your search terms or clearing active category and tag filters for this language.',
    previousPage: 'Previous',
    nextPage: 'Next',
    pageIndicator: (current, last) => `Page ${current} of ${last}`,
    byAuthor: (name) => `By ${name}`,
    availableInLabel: 'Available languages:',
    answersHeading: (count) => `Peer-Reviewed Answers (${count})`,
    noAnswersYet:
        'No approved answers have been published for this question yet.',
    shortAnswerTab: 'Short Answer',
    detailedAnswerTab: 'Detailed Analysis',
    citationsHeading: 'Verified Citations & References',
    methodologyHeading: 'Response Methodology Steps',
    stepLabel: (order) => `Step ${order}`,
    relatedQuestionsHeading: 'Related Questions',
    noRelatedQuestions: 'No published related questions are linked yet.',
    commentsHeading: 'Reader Comments',
    noComments: 'No comments have been posted on this question yet.',
    backToQuestions: 'Back to Questions',
    fallbackTitle: 'Translation not yet available in your requested language',
    fallbackBody: (requested, displayed) =>
        `An approved ${requested.toUpperCase()} translation is not available yet. Showing the approved default-language (${displayed.toUpperCase()}) edition instead.`,
};

const METHODOLOGY_LABELS: Record<number, { ar: string; en: string }> = {
    1: { ar: 'المنهج الوصفي', en: 'Descriptive' },
    2: { ar: 'المنهج التجريبي', en: 'Experimental' },
    3: { ar: 'المنهج التحليلي', en: 'Analytical' },
    4: { ar: 'المنهج المقارن', en: 'Comparative' },
    5: { ar: 'المنهج التاريخي', en: 'Historical' },
    6: { ar: 'المنهج الاستقرائي', en: 'Inductive' },
    7: { ar: 'المنهج الاستنباطي', en: 'Deductive' },
};

export function getQuestionsCopy(localeCode?: string): QuestionsReaderCopy {
    return localeCode === 'ar' ? ARABIC_COPY : ENGLISH_COPY;
}

export function getMethodologyBadgeLabel(
    value: number,
    fallbackKey: string,
    localeCode?: string,
): string {
    const entry = METHODOLOGY_LABELS[value];

    if (!entry) {
        return fallbackKey;
    }

    return localeCode === 'ar' ? entry.ar : entry.en;
}

export function formatExcerpt(body: string, maxLength = 210): string {
    const normalized = body.replace(/\s+/g, ' ').trim();

    if (normalized.length <= maxLength) {
        return normalized;
    }

    return `${normalized.slice(0, maxLength).trimEnd()}…`;
}
