import { createElement, type ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { I18nextProvider } from 'react-i18next';
import { describe, expect, it, vi } from 'vite-plus/test';
import { createLocalizationInstance } from '@/shared/lib/localization';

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
    http: {
        post: vi.fn(),
        patch: vi.fn(),
        put: vi.fn(),
        delete: vi.fn(),
    },
    router: {
        reload: vi.fn(),
        visit: vi.fn(),
    },
    setLayoutProps: vi.fn(),
}));

import RoleManagementPage from '../pages/roles/index';
import TaxonomyManagementPage from '../pages/taxonomy/index';
import UserManagementPage from '../pages/users/index';

describe('Phase 8 Admin Governance & Spatie RBAC Matrix Inertia Pages', () => {
    it('renders TaxonomyManagementPage with default-language lock protection in Arabic and English', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'ar',
            namespaces: ['common'],
        });

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(TaxonomyManagementPage, {
                    languages: [
                        {
                            id: 1,
                            code: 'ar',
                            name: 'العربية',
                            direction: 'rtl',
                            is_active: true,
                            is_default: true,
                        },
                        {
                            id: 2,
                            code: 'en',
                            name: 'English',
                            direction: 'ltr',
                            is_active: true,
                            is_default: false,
                        },
                    ],
                    categories: [],
                    tags: [],
                    relatedQuestions: [],
                    questionOptions: [],
                    capabilities: {
                        canManageLanguages: true,
                        canManageCategories: true,
                        canManageTags: true,
                        canManageRelatedQuestions: true,
                    },
                }),
            ),
        );

        expect(html).toContain('إدارة اللغات والتصنيفات والوسوم والروابط');
        expect(html).toContain('data-test="language-default-badge-ar"');
        expect(html).not.toContain('data-test="delete-language-ar"');
        expect(html).toContain('data-test="set-default-language-en"');
        expect(html).toContain('data-test="delete-language-en"');
    });

    it('renders UserManagementPage locking super-admin targets and direct permissions for non-super-admins', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['common'],
        });

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(UserManagementPage, {
                    users: {
                        data: [
                            {
                                id: 1,
                                name: 'Root Super Admin',
                                email: 'root@bayan.test',
                                is_active: true,
                                is_anonymized: false,
                                email_verified_at: '2026-12-31T00:00:00Z',
                                roles: ['super-admin'],
                                direct_permissions: [],
                                permissions: ['roles.manage'],
                                created_at: '2026-12-31T00:00:00Z',
                            },
                            {
                                id: 2,
                                name: 'Contributor Member',
                                email: 'member@bayan.test',
                                is_active: true,
                                is_anonymized: false,
                                email_verified_at: '2026-12-31T00:00:00Z',
                                roles: ['user'],
                                direct_permissions: [],
                                permissions: ['questions.submit'],
                                created_at: '2026-12-31T00:00:00Z',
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
                    availableRoles: [
                        {
                            id: 1,
                            name: 'super-admin',
                            is_system: true,
                            grants_roles_manage: true,
                        },
                        {
                            id: 2,
                            name: 'reviewer',
                            is_system: true,
                            grants_roles_manage: false,
                        },
                        {
                            id: 3,
                            name: 'user',
                            is_system: true,
                            grants_roles_manage: false,
                        },
                    ],
                    availablePermissions: [
                        {
                            name: 'categories.manage',
                            domain: 'categories',
                            label: 'Categories Manage',
                        },
                    ],
                    filters: {
                        q: null,
                        role: null,
                        is_active: null,
                    },
                    capabilities: {
                        isSuperAdmin: false,
                        canManageDirectPermissions: false,
                    },
                }),
            ),
        );

        expect(html).toContain('data-test="super-admin-locked-notice-1"');
        expect(html).not.toContain('data-test="save-user-auth-1"');
        expect(html).toContain('data-test="direct-permissions-locked-2"');
        expect(html).toContain('data-test="save-user-auth-2"');
    });

    it('renders RoleManagementPage with protected system roles read-only and custom roles editable', async () => {
        const instance = await createLocalizationInstance({
            initialLocale: 'en',
            namespaces: ['common'],
        });

        const html = renderToStaticMarkup(
            createElement(
                I18nextProvider,
                { i18n: instance },
                createElement(RoleManagementPage, {
                    roles: [
                        {
                            id: 1,
                            name: 'super-admin',
                            guard_name: 'web',
                            is_system: true,
                            permissions: ['categories.manage', 'roles.manage'],
                            users_count: 1,
                        },
                        {
                            id: 6,
                            name: 'taxonomy-curator',
                            guard_name: 'web',
                            is_system: false,
                            permissions: ['categories.manage'],
                            users_count: 2,
                        },
                    ],
                    permissions: [
                        {
                            name: 'categories.manage',
                            domain: 'categories',
                            label: 'Categories Manage',
                        },
                        {
                            name: 'roles.manage',
                            domain: 'roles',
                            label: 'Roles Manage',
                        },
                    ],
                }),
            ),
        );

        expect(html).toContain('data-test="system-role-badge-super-admin"');
        expect(html).not.toContain(
            'data-test="delete-custom-role-super-admin"',
        );
        expect(html).toContain(
            'data-test="custom-role-badge-taxonomy-curator"',
        );
        expect(html).toContain('data-test="save-custom-role-taxonomy-curator"');
        expect(html).toContain(
            'data-test="delete-custom-role-taxonomy-curator"',
        );
    });
});
