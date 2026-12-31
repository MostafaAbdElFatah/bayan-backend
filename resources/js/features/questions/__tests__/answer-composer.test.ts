import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';
import type { User } from '@/shared/types';

let mockedAuthUser: User | null = null;

vi.mock('@inertiajs/react', () => ({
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
    useForm: <T extends Record<string, unknown>>(initialValues: T) => ({
        data: initialValues,
        errors: {},
        processing: false,
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
    }),
    usePage: () => ({
        url: '/questions/42',
        props: {
            auth: { user: mockedAuthUser },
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

import { AnswerComposer } from '../components/answer-composer';

describe('AnswerComposer role visibility and localization', () => {
    it('renders sign-in prompt for guests in Arabic and English', async () => {
        mockedAuthUser = null;

        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'answers', 'methodology'],
        });

        const arabicHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AnswerComposer, { questionId: 42 }),
            ),
        );

        expect(arabicHtml).toContain(
            'data-test="answer-composer-guest-prompt"',
        );
        expect(arabicHtml).toContain(
            'سجّل الدخول للمساهمة بإجابة علمية على هذا السؤال.',
        );

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common', 'answers', 'methodology']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AnswerComposer, { questionId: 42 }),
            ),
        );

        expect(englishHtml).toContain(
            'Sign in to contribute an answer to this question.',
        );
    });

    it('hides publish_immediately for regular contributors while showing dual-tier inputs and step builder', async () => {
        mockedAuthUser = {
            id: 10,
            name: 'Contributor',
            email: 'contributor@bayan.local',
            email_verified_at: '2026-12-30T00:00:00Z',
            is_active: true,
            roles: ['user'],
            permissions: ['answers.submit'],
        };

        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common', 'answers', 'methodology'],
        });

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AnswerComposer, { questionId: 42 }),
            ),
        );

        expect(html).toContain('data-test="answer-composer-form"');
        expect(html).toContain('data-test="answer-short-input"');
        expect(html).toContain('data-test="answer-detailed-input"');
        expect(html).toContain('data-test="add-methodology-step-button"');
        expect(html).toContain('data-test="answer-pending-notice"');
        expect(html).not.toContain(
            'data-test="answer-publish-immediately-checkbox"',
        );
    });

    it('shows publish_immediately checkbox for admins holding answers.publish', async () => {
        mockedAuthUser = {
            id: 1,
            name: 'Admin',
            email: 'admin@bayan.local',
            email_verified_at: '2026-12-30T00:00:00Z',
            is_active: true,
            roles: ['admin'],
            permissions: ['answers.submit', 'answers.publish'],
        };

        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['common', 'answers', 'methodology'],
        });

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AnswerComposer, { questionId: 42 }),
            ),
        );

        expect(html).toContain(
            'data-test="answer-publish-immediately-checkbox"',
        );
        expect(html).toContain('Publish officially right away');
    });
});
