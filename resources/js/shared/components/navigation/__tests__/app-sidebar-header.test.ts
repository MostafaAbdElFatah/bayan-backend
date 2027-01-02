import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { SidebarProvider } from '@/shared/components/ui/sidebar/sidebar';
import { createLocalizationInstance } from '@/shared/lib/localization';
import type { User } from '@/shared/types';

let mockUser: User | null = null;

vi.mock('@inertiajs/react', () => ({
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
    usePage: () => ({
        url: '/questions',
        props: {
            name: 'BAYAN',
            auth: {
                user: mockUser,
            },
            locale: {
                active: {
                    code: 'ar',
                    name: 'العربية',
                    direction: 'rtl',
                },
                available: [
                    {
                        code: 'ar',
                        name: 'العربية',
                        direction: 'rtl',
                    },
                    {
                        code: 'en',
                        name: 'English',
                        direction: 'ltr',
                    },
                ],
            },
        },
    }),
}));

import { AppSidebarHeader } from '../app-sidebar-header';

async function renderHeader(locale: 'ar' | 'en' = 'ar') {
    const instance = await createLocalizationInstance({
        initialLocale: locale,
        namespaces: ['common'],
    });

    const html = renderToStaticMarkup(
        createElement(
            I18nextProvider,
            { i18n: instance },
            createElement(
                SidebarProvider,
                null,
                createElement(AppSidebarHeader),
            ),
        ),
    );

    return { html, instance };
}

describe('AppSidebarHeader', () => {
    it('renders the login link for guests in Arabic and English alongside the language switcher', async () => {
        mockUser = null;

        const { html: arabicHtml, instance } = await renderHeader('ar');

        expect(arabicHtml).toContain('data-test="language-switcher-trigger"');
        expect(arabicHtml).toContain('data-test="header-login-link"');
        expect(arabicHtml).toContain('href="/login"');
        expect(arabicHtml).toContain('تسجيل الدخول');

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(
                    SidebarProvider,
                    null,
                    createElement(AppSidebarHeader),
                ),
            ),
        );

        expect(englishHtml).toContain('data-test="header-login-link"');
        expect(englishHtml).toContain('href="/login"');
        expect(englishHtml).toContain('Log in');
    });

    it('hides the login link for authenticated users while keeping the language switcher', async () => {
        mockUser = {
            id: 1,
            name: 'Test User',
            email: 'test@example.com',
            email_verified_at: '2027-01-01T00:00:00Z',
        };

        const { html } = await renderHeader('ar');

        expect(html).toContain('data-test="language-switcher-trigger"');
        expect(html).not.toContain('data-test="header-login-link"');
        expect(html).not.toContain('href="/login"');
    });
});
