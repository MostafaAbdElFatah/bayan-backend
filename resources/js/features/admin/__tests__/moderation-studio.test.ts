import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';

const mockedPageProps: Record<string, unknown> = {
    auth: { user: null },
    locale: {
        active: {
            id: 1,
            code: 'ar',
            name: 'العربية',
            direction: 'rtl',
            is_default: true,
        },
        available: [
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
        ],
    },
};

vi.mock('@inertiajs/react', () => ({
    Form: ({
        children,
        action,
        method,
        ...props
    }: {
        children:
            | ReactNode
            | ((state: {
                  errors: Record<string, string | undefined>;
                  processing: boolean;
              }) => ReactNode);
        action?: string;
        method?: string;
        [key: string]: unknown;
    }) =>
        createElement(
            'form',
            { action, method, ...props },
            typeof children === 'function'
                ? children({ errors: {}, processing: false })
                : children,
        ),
    Head: () => null,
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children?: ReactNode;
        [key: string]: unknown;
    }) =>
        createElement(
            'a',
            { href: typeof href === 'string' ? href : href.url, ...props },
            children,
        ),
    setLayoutProps: vi.fn(),
    router: {
        reload: vi.fn(),
        visit: vi.fn(),
    },
    usePage: () => ({ props: mockedPageProps }),
    useForm: (initialValues: Record<string, unknown>) => ({
        data: initialValues,
        setData: vi.fn(),
        post: vi.fn(),
        processing: false,
        errors: {},
        clearErrors: vi.fn(),
        reset: vi.fn(),
    }),
}));

import ModerationQueuePage from '../pages/moderation/index';
import ModerationStudioShowPage from '../pages/moderation/show';

describe('ModerationQueuePage and Editorial Diff Studio rendering', () => {
    it('renders translator-scoped vs full-reviewer moderation queues in Arabic and English', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        const translatorHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(ModerationQueuePage, {
                    versions: {
                        data: [
                            {
                                id: 12,
                                versionable_type: 'question_translation',
                                versionable_id: 44,
                                version_number: 2,
                                base_version_id: 11,
                                status: 'pending',
                                snapshot: null,
                                submitted_by: 4,
                                submitter: { id: 4, name: 'Translator One' },
                                reviewed_by: null,
                                reviewer: null,
                                reviewed_at: null,
                                created_at: '2026-12-31T10:00:00Z',
                                comments: [],
                            },
                        ],
                        links: {
                            first: null,
                            last: null,
                            prev: null,
                            next: null,
                        },
                        meta: {
                            current_page: 1,
                            last_page: 1,
                            per_page: 15,
                            total: 1,
                        },
                    },
                    pendingQuestions: [],
                    pendingAnswers: [],
                    scope: {
                        canReviewContent: false,
                        canReviewTranslations: true,
                        canModerateQuestions: false,
                        canModerateAnswers: false,
                    },
                    filters: {
                        status: 'pending',
                        versionable_type: null,
                    },
                }),
            ),
        );

        expect(translatorHtml).toContain('قائمة المراجعة التحريرية');
        expect(translatorHtml).toContain('نطاق مراجعة الترجمات فقط');
        expect(translatorHtml).toContain('data-test="moderation-type-filter"');
        expect(translatorHtml).toContain(
            'data-test="moderation-language-filter"',
        );
        expect(translatorHtml).toContain('data-test="open-diff-studio-12"');
        expect(translatorHtml).not.toContain(
            'data-test="moderation-pending-questions-panel"',
        );

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common']);

        const reviewerHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(ModerationQueuePage, {
                    versions: {
                        data: [],
                        links: {
                            first: null,
                            last: null,
                            prev: null,
                            next: null,
                        },
                        meta: {
                            current_page: 1,
                            last_page: 1,
                            per_page: 15,
                            total: 0,
                        },
                    },
                    pendingQuestions: [
                        {
                            id: 5,
                            title: 'Pending Inquiry',
                            language_code: 'en',
                            author_name: 'Contributor',
                            created_at: '2026-12-31T10:00:00Z',
                        },
                    ],
                    pendingAnswers: [
                        {
                            id: 8,
                            question_id: 5,
                            question_title: 'Pending Inquiry',
                            short_answer:
                                'Draft community answer without steps',
                            methodology_steps_count: 0,
                            author_name: 'Contributor Two',
                            created_at: '2026-12-31T10:05:00Z',
                        },
                    ],
                    scope: {
                        canReviewContent: true,
                        canReviewTranslations: true,
                        canModerateQuestions: true,
                        canModerateAnswers: true,
                    },
                    filters: {
                        status: 'pending',
                        versionable_type: null,
                    },
                }),
            ),
        );

        expect(reviewerHtml).toContain('Full Content &amp; Translation Scope');
        expect(reviewerHtml).toContain(
            'data-test="moderation-pending-questions-panel"',
        );
        expect(reviewerHtml).toContain('Pending Inquiry');
        expect(reviewerHtml).toContain(
            'data-test="approve-initial-question-5"',
        );
        expect(reviewerHtml).toContain(
            'data-test="toggle-reject-initial-question-5"',
        );
        expect(reviewerHtml).toContain(
            'data-test="toggle-add-step-initial-answer-8"',
        );
        expect(reviewerHtml).toContain(
            'data-test="pending-answer-missing-steps-8"',
        );
    });

    it('renders side-by-side field diffs, Q2 stale-base conflict merge controls, and Q5 completeness warnings in Editorial Diff Studio', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['common'],
        });

        const conflictedStudioHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(ModerationStudioShowPage, {
                    diff: {
                        version_id: 21,
                        versionable_type: 'answer_translation',
                        versionable_id: 9,
                        version_number: 3,
                        status: 'pending',
                        base_version_id: 19,
                        base_version_number: 1,
                        latest_approved_version_id: 20,
                        latest_approved_version_number: 2,
                        has_base_conflict: true,
                        is_target_deleted: false,
                        base_snapshot: {
                            language_id: 2,
                            short_answer: 'V1 short',
                            detailed_answer: 'V1 detailed',
                        },
                        proposed_snapshot: {
                            language_id: 2,
                            short_answer: 'V3 competing short',
                            detailed_answer: 'V3 expanded detailed',
                        },
                        latest_approved_snapshot: {
                            language_id: 2,
                            short_answer: 'V2 live short',
                            detailed_answer: 'V1 detailed',
                        },
                        field_diffs: [
                            {
                                field: 'short_answer',
                                before: 'V1 short',
                                after: 'V3 competing short',
                                current_live: 'V2 live short',
                                changed: true,
                                conflicted: true,
                            },
                            {
                                field: 'detailed_answer',
                                before: 'V1 detailed',
                                after: 'V3 expanded detailed',
                                current_live: 'V1 detailed',
                                changed: true,
                                conflicted: false,
                            },
                        ],
                        answer_publishability: {
                            is_publishable: false,
                            missing_requirements: ['methodology_steps'],
                        },
                        submitted_by: 4,
                        submitter: { id: 4, name: 'Submitter B' },
                        reviewed_by: null,
                        reviewer: null,
                        reviewed_at: null,
                        created_at: '2026-12-31T10:00:00Z',
                        comments: [],
                    },
                    scope: {
                        canReviewContent: true,
                        canReviewTranslations: true,
                        canModerateQuestions: true,
                        canModerateAnswers: true,
                    },
                }),
            ),
        );

        expect(conflictedStudioHtml).toContain(
            'data-test="side-by-side-snapshot-diff"',
        );
        expect(conflictedStudioHtml).toContain(
            'data-test="diff-stale-base-conflict-alert"',
        );
        expect(conflictedStudioHtml).toContain(
            'data-test="diff-answer-unpublishable-alert"',
        );
        expect(conflictedStudioHtml).toContain(
            'data-test="manual-merge-resolve-section"',
        );
        expect(conflictedStudioHtml).not.toContain(
            'data-test="direct-approve-version-section"',
        );
    });
});
