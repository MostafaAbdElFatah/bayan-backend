import {
    index as questionsIndex,
    show as showQuestion,
} from '@/routes/questions';
import { history, store } from '@/routes/versions';
import type { VersionableMorphType } from '../types/version.types';

export const versionsRoutes = {
    history,
    store,
    storeForm: store.form,
    historyUrl(
        versionableType: VersionableMorphType,
        versionableId: number,
        lang?: string | null,
        page?: number | null,
    ): string {
        const query: Record<string, string | number> = {};

        if (lang && lang.trim() !== '') {
            query.lang = lang.trim();
        }

        if (page && page > 1) {
            query.page = page;
        }

        return Object.keys(query).length > 0
            ? history.url({ versionableType, versionableId }, { query })
            : history.url({ versionableType, versionableId });
    },
    questionUrl(questionId: number, lang?: string | null): string {
        return lang && lang.trim() !== ''
            ? showQuestion.url(questionId, { query: { lang: lang.trim() } })
            : showQuestion.url(questionId);
    },
    questionsIndexUrl(lang?: string | null): string {
        return lang && lang.trim() !== ''
            ? questionsIndex.url({ query: { lang: lang.trim() } })
            : questionsIndex.url();
    },
} as const;
