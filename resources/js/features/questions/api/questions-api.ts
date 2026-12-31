import { home, login } from '@/routes';
import { destroy as destroyAnswer } from '@/routes/answers';
import {
    destroy as destroyComment,
    update as updateComment,
} from '@/routes/comments';
import { create, destroy, index, show, store } from '@/routes/questions';
import { store as storeAnswer } from '@/routes/questions/answers';
import { store as storeComment } from '@/routes/questions/comments';
import type { QuestionSortOrder } from '../types/question.types';

export type QuestionBrowseQuery = {
    q?: string | null;
    category_slug?: string | null;
    tag_slug?: string | null;
    sort?: QuestionSortOrder | null;
    page?: number | null;
    lang?: string | null;
};

/**
 * Strip empty, null, and default query values before building a Wayfinder URL.
 */
function buildCleanQueryRecord(
    query: QuestionBrowseQuery,
): Record<string, string | number> {
    const cleaned: Record<string, string | number> = {};

    if (query.q && query.q.trim() !== '') {
        cleaned.q = query.q.trim();
    }

    if (query.category_slug && query.category_slug.trim() !== '') {
        cleaned.category_slug = query.category_slug.trim();
    }

    if (query.tag_slug && query.tag_slug.trim() !== '') {
        cleaned.tag_slug = query.tag_slug.trim();
    }

    if (query.sort && query.sort !== 'latest') {
        cleaned.sort = query.sort;
    }

    if (query.page && query.page > 1) {
        cleaned.page = query.page;
    }

    if (query.lang && query.lang.trim() !== '') {
        cleaned.lang = query.lang.trim();
    }

    return cleaned;
}

export const questionsRoutes = {
    home,
    login,
    index,
    indexForm: index.form,
    show,
    create,
    store,
    storeForm: store.form,
    destroy,
    destroyForm: destroy.form,
    storeAnswer,
    storeAnswerForm: storeAnswer.form,
    destroyAnswer,
    destroyAnswerForm: destroyAnswer.form,
    storeComment,
    storeCommentForm: storeComment.form,
    updateComment,
    updateCommentForm: updateComment.form,
    destroyComment,
    destroyCommentForm: destroyComment.form,
    browseUrl(query: QuestionBrowseQuery = {}): string {
        const cleaned = buildCleanQueryRecord(query);

        return Object.keys(cleaned).length > 0
            ? index.url({ query: cleaned })
            : index.url();
    },
    detailUrl(questionId: number, lang?: string | null): string {
        return lang && lang.trim() !== ''
            ? show.url(questionId, { query: { lang: lang.trim() } })
            : show.url(questionId);
    },
} as const;
