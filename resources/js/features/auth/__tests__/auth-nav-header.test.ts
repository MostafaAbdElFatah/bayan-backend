import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';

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
    router: {
        delete: vi.fn(),
    },
    usePage: () => ({
        url: '/login',
        props: {
            name: 'BAYAN',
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

import { AuthNavHeader } from '../components/auth-nav-header';

describe('AuthNavHeader', () => {
    it('renders the home icon link and language switcher in Arabic and English', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        const arabicHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AuthNavHeader),
            ),
        );

        expect(arabicHtml).toContain('data-test="auth-nav-header"');
        expect(arabicHtml).toContain('data-test="auth-home-link"');
        expect(arabicHtml).toContain('href="/"');
        expect(arabicHtml).toContain('aria-label="الرئيسية"');
        expect(arabicHtml).toContain('data-test="language-switcher-trigger"');
        expect(arabicHtml).toContain('aria-label="تغيير لغة العرض"');

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(AuthNavHeader),
            ),
        );

        expect(englishHtml).toContain('aria-label="Home"');
        expect(englishHtml).toContain('aria-label="Switch display language"');
    });
});
