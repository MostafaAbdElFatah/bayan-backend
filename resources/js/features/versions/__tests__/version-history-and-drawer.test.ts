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

import { versionsRoutes } from '../api/versions-api';
import VersionHistoryPage from '../pages/history';

describe('VersionHistoryPage timeline and Wayfinder versionsRoutes', () => {
    it('renders revision lineage timeline entries, snapshot fields, archived notice, and review comments in Arabic and English', async () => {
        const historyProps = {
            target: {
                versionable_type: 'question_translation' as const,
                versionable_id: 42,
                is_deleted: true,
                question_id: 10,
                label: 'ما ضوابط الاستدلال البرهاني؟',
            },
            versions: {
                data: [
                    {
                        id: 2,
                        versionable_type: 'question_translation' as const,
                        versionable_id: 42,
                        version_number: 2,
                        base_version_id: 1,
                        status: 'pending' as const,
                        snapshot: {
                            language_id: 1,
                            title: 'عنوان مقترح مدقَّق',
                            body: 'نص مقترح مع توثيق المصادر.',
                        },
                        submitted_by: 5,
                        submitter: { id: 5, name: 'Proposer Zayd' },
                        reviewed_by: null,
                        reviewer: null,
                        reviewed_at: null,
                        created_at: '2026-12-31T10:00:00Z',
                        comments: [
                            {
                                id: 77,
                                version_id: 2,
                                comment_type: 'change_request' as const,
                                body: 'يرجى تحديد رقم الطبعة في الهامش.',
                                author: { id: 9, name: 'Dr. Reviewer' },
                                created_at: '2026-12-31T11:00:00Z',
                            },
                        ],
                    },
                    {
                        id: 1,
                        versionable_type: 'question_translation' as const,
                        versionable_id: 42,
                        version_number: 1,
                        base_version_id: null,
                        status: 'approved' as const,
                        snapshot: {
                            language_id: 1,
                            title: 'ما ضوابط الاستدلال البرهاني؟',
                            body: 'النص الأصلي المعتمد.',
                        },
                        submitted_by: 3,
                        submitter: { id: 3, name: 'Ahmad' },
                        reviewed_by: 9,
                        reviewer: { id: 9, name: 'Dr. Reviewer' },
                        reviewed_at: '2026-12-30T09:00:00Z',
                        created_at: '2026-12-30T08:00:00Z',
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
                    total: 2,
                },
            },
        };

        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        const arabicHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(VersionHistoryPage, historyProps),
            ),
        );

        expect(arabicHtml).toContain('سجل الإصدارات والمراجعات');
        expect(arabicHtml).toContain(
            'data-test="deleted-target-history-banner"',
        );
        expect(arabicHtml).toContain('data-test="version-history-item-2"');
        expect(arabicHtml).toContain('data-test="version-history-item-1"');
        expect(arabicHtml).toContain('عنوان مقترح مدقَّق');
        expect(arabicHtml).toContain('يرجى تحديد رقم الطبعة في الهامش.');

        await instance.changeLanguage('en');
        await instance.loadNamespaces(['common']);

        const englishHtml = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(VersionHistoryPage, historyProps),
            ),
        );

        expect(englishHtml).toContain('Revision History');
        expect(englishHtml).toContain('Question Translation');
        expect(englishHtml).toContain('Submitted by Proposer Zayd');
        expect(englishHtml).toContain('Reviewed by Dr. Reviewer');
    });

    it('builds typed Wayfinder revision history and proposal URLs without hardcoded paths', () => {
        expect(versionsRoutes.historyUrl('question_translation', 42)).toBe(
            '/versions/question_translation/42',
        );
        expect(
            versionsRoutes.historyUrl('answer_translation', 55, 'en', 2),
        ).toBe('/versions/answer_translation/55?lang=en&page=2');
        expect(versionsRoutes.store.url()).toBe('/versions');
    });
});
