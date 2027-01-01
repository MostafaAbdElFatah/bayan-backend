import { index, show } from '@/routes/admin/moderation';
import {
    approve,
    mergeResolve,
    reject,
} from '@/routes/admin/moderation/versions';
import { store as storeComment } from '@/routes/admin/moderation/versions/comments';
import { show as showQuestion } from '@/routes/questions';

export type ModerationQueueQuery = {
    status?: string | null;
    versionable_type?: string | null;
    page?: number | null;
};

export const moderationRoutes = {
    index,
    show,
    approve,
    approveForm: approve.form,
    reject,
    rejectForm: reject.form,
    mergeResolve,
    mergeResolveForm: mergeResolve.form,
    storeComment,
    storeCommentForm: storeComment.form,
    showQuestion,
    queueUrl(query: ModerationQueueQuery = {}): string {
        const cleaned: Record<string, string | number> = {};

        if (query.status && query.status !== 'pending') {
            cleaned.status = query.status;
        }

        if (query.versionable_type && query.versionable_type.trim() !== '') {
            cleaned.versionable_type = query.versionable_type.trim();
        }

        if (query.page && query.page > 1) {
            cleaned.page = query.page;
        }

        return Object.keys(cleaned).length > 0
            ? index.url({ query: cleaned })
            : index.url();
    },
    studioUrl(versionId: number): string {
        return show.url(versionId);
    },
} as const;
