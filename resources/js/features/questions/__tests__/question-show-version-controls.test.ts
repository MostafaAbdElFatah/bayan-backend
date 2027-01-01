import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';

let mockedPageProps: Record<string, unknown> = {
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

import QuestionShowPage from '../pages/show';

describe('QuestionShowPage revision history links and suggest-edit proposal triggers', () => {
    it('exposes revision history links to guests while restricting suggest-edit triggers to contributors with proposal permissions', async () => {
        const showProps = {
            question: {
                id: 10,
                status: 'approved',
                author: { id: 3, name: 'Ahmad' },
                translation: {
                    id: 42,
                    language: { code: 'ar', direction: 'rtl' as const },
                    title: 'سؤال علمي منشور',
                    body: 'تفصيل السؤال المنشور.',
                    reviewed_at: '2026-12-30T09:00:00Z',
                },
                available_languages: ['ar'],
                categories: [],
                tags: [],
                created_at: '2026-12-30T08:00:00Z',
                can_delete: false,
            },
            fallbackNotice: {
                applied: false,
                requestedCode: 'ar',
                displayedCode: 'ar',
            },
            answers: [
                {
                    id: 15,
                    author: { id: 9, name: 'Dr. Reviewer' },
                    translation: {
                        id: 55,
                        language: { code: 'ar', direction: 'rtl' as const },
                        short_answer: 'خلاصة الإجابة.',
                        detailed_answer: 'تفصيل الإجابة.',
                        citation_anchors: [],
                        reviewed_at: '2026-12-30T10:00:00Z',
                    },
                    methodology_steps: [],
                },
            ],
        };

        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: [
                'common',
                'questions',
                'answers',
                'comments',
                'methodology',
            ],
        });

        mockedPageProps = {
            ...mockedPageProps,
            auth: { user: null },
        };

        const guestHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(QuestionShowPage, showProps),
            ),
        );

        expect(guestHtml).toContain(
            'data-test="question-revision-history-link"',
        );
        expect(guestHtml).toContain('data-test="answer-15-history-link"');
        expect(guestHtml).not.toContain(
            'data-test="suggest-question-edit-trigger"',
        );
        expect(guestHtml).not.toContain(
            'data-test="suggest-answer-edit-trigger-15"',
        );

        mockedPageProps = {
            ...mockedPageProps,
            auth: {
                user: {
                    id: 7,
                    name: 'Contributor',
                    email: 'contributor@bayan.local',
                    roles: ['user'],
                    permissions: ['versions.propose', 'translations.submit'],
                    is_active: true,
                    unread_notifications_count: 0,
                },
            },
        };

        const contributorHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(QuestionShowPage, showProps),
            ),
        );

        expect(contributorHtml).toContain(
            'data-test="suggest-question-edit-trigger"',
        );
        expect(contributorHtml).toContain(
            'data-test="suggest-answer-edit-trigger-15"',
        );
    });
});
