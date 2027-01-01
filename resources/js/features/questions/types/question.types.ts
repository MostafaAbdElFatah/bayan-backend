import type { QuestionRevisionSummary } from '@/features/versions';

export type TextDirection = 'rtl' | 'ltr';

export type SearchVectorKey = 'question' | 'answer' | 'tag' | 'category';

export type AuthorSummary = {
    id: number;
    name: string;
};

export type TranslationLanguageBadge = {
    code: string;
    direction: TextDirection;
};

export type QuestionTranslationPayload = {
    id: number;
    language: TranslationLanguageBadge | null;
    title: string;
    body: string;
    reviewed_at: string | null;
};

export type QuestionSummaryItem = {
    id: number;
    status: string;
    author?: AuthorSummary;
    translation: QuestionTranslationPayload | null;
    matched_vectors?: SearchVectorKey[];
    created_at: string | null;
};

export type PaginationMetaLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type PaginatedQuestions = {
    data: QuestionSummaryItem[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from?: number | null;
        last_page?: number;
        links?: PaginationMetaLink[];
        path?: string;
        per_page: number;
        to?: number | null;
        total: number;
    };
};

export type QuestionCategoryChildNode = {
    id: number;
    slug: string;
    name: string | null;
    description: string | null;
};

export type QuestionCategoryNode = {
    id: number;
    slug: string;
    name: string | null;
    description: string | null;
    children: QuestionCategoryChildNode[];
};

export type QuestionTagOption = {
    id: number;
    slug: string;
    name: string | null;
};

export type QuestionSortOrder = 'latest' | 'oldest';

export type QuestionDiscoveryFilters = {
    q: string | null;
    category?: string | null;
    category_slug: string | null;
    tag?: string | null;
    tag_slug: string | null;
    sort: QuestionSortOrder;
};

export type FallbackNotice = {
    applied: boolean;
    requestedCode: string | null;
    displayedCode: string | null;
};

export type MethodologyTypeValue = 1 | 2 | 3 | 4 | 5 | 6 | 7;

export type MethodologyTypeKey =
    | 'Descriptive'
    | 'Experimental'
    | 'Analytical'
    | 'Comparative'
    | 'Historical'
    | 'Inductive'
    | 'Deductive'
    | 'DESCRIPTIVE'
    | 'EXPERIMENTAL'
    | 'ANALYTICAL'
    | 'COMPARATIVE'
    | 'HISTORICAL'
    | 'INDUCTIVE'
    | 'DEDUCTIVE';

export type MethodologyTypePayload = {
    value: MethodologyTypeValue;
    key: MethodologyTypeKey;
};

export type MethodologyStepItem = {
    id: number;
    step_order: number;
    methodology_type: MethodologyTypePayload;
    name: string | null;
    description: string | null;
};

export type AnswerTranslationPayload = {
    id: number;
    language: TranslationLanguageBadge | null;
    short_answer: string;
    detailed_answer: string;
    citation_anchors: string[];
    reviewed_at: string | null;
};

export type PublishedAnswerItem = {
    id: number;
    author: AuthorSummary | null;
    translation: AnswerTranslationPayload | null;
    methodology_steps: MethodologyStepItem[];
};

export type TaxonomySummaryChip = {
    id: number;
    slug: string;
    name: string | null;
};

export type QuestionDetailPayload = {
    id: number;
    status: string;
    author: AuthorSummary | null;
    translation: QuestionTranslationPayload | null;
    available_languages: string[];
    categories: TaxonomySummaryChip[];
    tags: TaxonomySummaryChip[];
    created_at: string | null;
    can_delete?: boolean;
};

export type RelatedQuestionItem = {
    id: number;
    title: string | null;
};

export type QuestionCommentItem = {
    id: number;
    body: string;
    author: AuthorSummary | null;
    created_at: string | null;
};

export type QuestionsIndexPageProps = {
    questions: PaginatedQuestions;
    categories: QuestionCategoryNode[];
    tags: QuestionTagOption[];
    filters: QuestionDiscoveryFilters;
};

export type QuestionLanguageOption = {
    id: number;
    code: string;
    name: string;
    direction: TextDirection;
    is_default: boolean;
};

export type QuestionCreatePageProps = {
    canAssignEditorialMetadata?: boolean;
    languages?: QuestionLanguageOption[];
    questionCategories?: QuestionCategoryNode[];
    tags?: QuestionTagOption[];
};

export type QuestionShowPageProps = {
    question: QuestionDetailPayload;
    fallbackNotice: FallbackNotice;
    answers: PublishedAnswerItem[];
    relatedQuestions?: RelatedQuestionItem[];
    comments?: QuestionCommentItem[];
    revisionSummary?: QuestionRevisionSummary;
};

export type FallbackTranslationBannerProps = {
    fallbackNotice: FallbackNotice;
    availableLanguages?: string[];
    localeCode?: string;
};

export type MethodologyStepsTimelineProps = {
    steps: MethodologyStepItem[];
    localeCode?: string;
};
