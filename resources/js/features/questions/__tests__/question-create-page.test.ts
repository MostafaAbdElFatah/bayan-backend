import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';
import type { User } from '@/shared/types';

let mockedAuthUser: User | null = null;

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
        prefetch: _prefetch,
        preserveScroll: _preserveScroll,
        ...props
    }: {
        href: string | { url: string };
        children?: ReactNode;
        prefetch?: boolean;
        preserveScroll?: boolean;
        [key: string]: unknown;
    }) =>
        createElement(
            'a',
            {
                href: typeof href === 'string' ? href : href.url,
                ...props,
            },
            children,
        ),
    setLayoutProps: vi.fn(),
    usePage: () => ({
        url: '/questions/create',
        props: {
            auth: {
                user: mockedAuthUser,
            },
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
        },
    }),
}));

import QuestionCreatePage from '../pages/create';

const EDITORIAL_PROPS = {
    languages: [
        {
            id: 1,
            code: 'ar',
            name: 'العربية',
            direction: 'rtl' as const,
            is_default: true,
        },
        {
            id: 2,
            code: 'en',
            name: 'English',
            direction: 'ltr' as const,
            is_default: false,
        },
    ],
    questionCategories: [
        {
            id: 10,
            slug: 'theology',
            name: 'العقيدة',
            description: null,
            children: [
                {
                    id: 11,
                    slug: 'epistemology',
                    name: 'نظرية المعرفة',
                    description: null,
                },
            ],
        },
    ],
    tags: [
        {
            id: 20,
            slug: 'verification',
            name: 'التحقيق',
        },
    ],
};

describe('QuestionCreatePage editorial metadata visibility', () => {
    it('hides language, category, tag, and direct-publish controls for regular contributors', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'questions'],
        });

        mockedAuthUser = {
            id: 1,
            name: 'Contributor',
            email: 'contributor@bayan.local',
            email_verified_at: '2026-12-29T00:00:00Z',
            is_active: true,
            roles: ['user'],
            permissions: ['questions.submit'],
        };

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(QuestionCreatePage, {
                    canAssignEditorialMetadata: false,
                    languages: [],
                    questionCategories: [],
                    tags: [],
                }),
            ),
        );

        expect(html).toContain('إرسال سؤال جديد');
        expect(html).toContain('data-test="question-title-input"');
        expect(html).toContain('data-test="question-body-input"');
        expect(html).not.toContain('data-test="question-language-select"');
        expect(html).not.toContain('question-category-checkbox-');
        expect(html).not.toContain('question-tag-checkbox-');
        expect(html).not.toContain('data-test="publish-immediately-checkbox"');
    });

    it('renders language, category, and tag controls for questions.moderate reviewers without direct-publish checkbox', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'questions'],
        });

        mockedAuthUser = {
            id: 2,
            name: 'Reviewer',
            email: 'reviewer@bayan.local',
            email_verified_at: '2026-12-29T00:00:00Z',
            is_active: true,
            roles: ['reviewer'],
            permissions: ['questions.submit', 'questions.moderate'],
        };

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(QuestionCreatePage, {
                    canAssignEditorialMetadata: true,
                    ...EDITORIAL_PROPS,
                }),
            ),
        );

        expect(html).toContain('data-test="question-language-select"');
        expect(html).toContain('اكتشاف تلقائي من نص السؤال');
        expect(html).toContain('data-test="question-category-checkbox-10"');
        expect(html).toContain('data-test="question-category-checkbox-11"');
        expect(html).toContain('data-test="question-tag-checkbox-20"');
        expect(html).not.toContain('data-test="publish-immediately-checkbox"');
    });

    it('renders language, category, tag, and direct-publish controls for admin users', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'questions'],
        });

        mockedAuthUser = {
            id: 3,
            name: 'Admin',
            email: 'admin@bayan.local',
            email_verified_at: '2026-12-29T00:00:00Z',
            is_active: true,
            roles: ['admin'],
            permissions: [
                'questions.submit',
                'questions.moderate',
                'questions.publish',
            ],
        };

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(QuestionCreatePage, {
                    canAssignEditorialMetadata: true,
                    ...EDITORIAL_PROPS,
                }),
            ),
        );

        expect(html).toContain('data-test="question-language-select"');
        expect(html).toContain('data-test="question-category-checkbox-10"');
        expect(html).toContain('data-test="question-tag-checkbox-20"');
        expect(html).toContain('data-test="publish-immediately-checkbox"');
    });
});
