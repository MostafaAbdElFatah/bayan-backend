import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';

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
}));

import SubmissionsIndexPage from '../pages/index';

describe('SubmissionsIndexPage tracker rendering', () => {
    it('renders submitted questions, answers, versions, reviewer attribution, delete buttons, and feedback in Arabic and English', async () => {
        const props = {
            questions: [
                {
                    id: 1,
                    status: 'approved' as const,
                    title: 'سؤال معتمد للنشر',
                    language_code: 'ar',
                    created_at: '2026-12-30T10:00:00Z',
                    reviewed_at: '2026-12-30T11:00:00Z',
                    reviewer: { id: 9, name: 'Dr. Reviewer' },
                    feedback: [],
                },
            ],
            answers: [
                {
                    id: 2,
                    question_id: 1,
                    question_title: 'سؤال معتمد للنشر',
                    status: 'rejected' as const,
                    short_answer: 'خلاصة إجابة تحتاج لتوثيق.',
                    language_code: 'ar',
                    methodology_steps_count: 1,
                    can_delete: true,
                    created_at: '2026-12-30T10:05:00Z',
                    reviewed_at: '2026-12-30T11:10:00Z',
                    reviewer: { id: 9, name: 'Dr. Reviewer' },
                    feedback: [
                        {
                            id: 50,
                            comment_type: 'change_request' as const,
                            body: 'يرجى إضافة رقم الصفحة من المصدر المعتمد.',
                            author_name: 'Dr. Reviewer',
                            created_at: '2026-12-30T11:10:00Z',
                        },
                    ],
                },
            ],
            versions: [
                {
                    id: 3,
                    versionable_type: 'answer',
                    versionable_id: 2,
                    version_number: 1,
                    status: 'pending' as const,
                    created_at: '2026-12-30T10:05:00Z',
                    reviewed_at: null,
                    reviewer: null,
                    comments: [],
                },
            ],
        };

        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        const arabicHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(SubmissionsIndexPage, props),
            ),
        );

        expect(arabicHtml).toContain('مشاركاتي');
        expect(arabicHtml).toContain('سؤال معتمد للنشر');
        expect(arabicHtml).toContain('خلاصة إجابة تحتاج لتوثيق.');
        expect(arabicHtml).toContain(
            'يرجى إضافة رقم الصفحة من المصدر المعتمد.',
        );
        expect(arabicHtml).toContain('data-test="delete-submitted-answer-2"');
        expect(arabicHtml).toContain('data-test="submissions-filter-pending"');
        expect(arabicHtml).toContain('data-test="submissions-filter-approved"');
        expect(arabicHtml).toContain('data-test="submissions-filter-rejected"');

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(SubmissionsIndexPage, props),
            ),
        );

        expect(englishHtml).toContain('My Submissions');
        expect(englishHtml).toContain('Reviewer Feedback');
        expect(englishHtml).toContain('Change Request');
        expect(englishHtml).toContain('Reviewed by Dr. Reviewer');
    });
});
