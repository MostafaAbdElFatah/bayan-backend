import { index as rolesPage } from '@/routes/admin/roles';
import { index as taxonomyPage } from '@/routes/admin/taxonomy';
import { index as usersPage } from '@/routes/admin/users';
import {
    destroy as destroyCategory,
    store as storeCategory,
    update as updateCategory,
} from '@/routes/api/v1/admin/categories';
import {
    defaultMethod as setDefaultLanguage,
    destroy as destroyLanguage,
    store as storeLanguage,
    update as updateLanguage,
} from '@/routes/api/v1/admin/languages';
import { index as listPermissions } from '@/routes/api/v1/admin/permissions';
import {
    destroy as unlinkRelatedQuestions,
    store as linkRelatedQuestions,
} from '@/routes/api/v1/admin/questions/related';
import {
    destroy as destroyRole,
    store as storeRole,
    update as updateRole,
} from '@/routes/api/v1/admin/roles';
import {
    destroy as destroyTag,
    store as storeTag,
    update as updateTag,
} from '@/routes/api/v1/admin/tags';
import { update as updateUserStatus } from '@/routes/api/v1/admin/users';
import { sync as syncUserAuthorization } from '@/routes/api/v1/admin/users/authorization';
import type { RouteDefinition } from '@/wayfinder';

export type UsersPageQuery = {
    q?: string | null;
    role?: string | null;
    is_active?: boolean | null;
    page?: number | null;
};

function readXsrfCookie(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    if (!match) {
        return null;
    }

    return decodeURIComponent(match.slice('XSRF-TOKEN='.length));
}

export async function sendGovernanceRequest(
    route: RouteDefinition<'post' | 'patch' | 'put' | 'delete'>,
    payload?: Record<string, unknown>,
): Promise<void> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const xsrfToken = readXsrfCookie();
    if (xsrfToken) {
        headers['X-XSRF-TOKEN'] = xsrfToken;
    }

    if (payload !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(route.url, {
        method: route.method.toUpperCase(),
        credentials: 'same-origin',
        headers,
        body: payload !== undefined ? JSON.stringify(payload) : undefined,
    });

    if (!response.ok) {
        let message = `Request failed (${response.status})`;

        try {
            const body = (await response.json()) as { message?: unknown };
            if (
                typeof body.message === 'string' &&
                body.message.trim() !== ''
            ) {
                message = body.message;
            }
        } catch {
            // Keep HTTP status fallback message when body is non-JSON.
        }

        throw new Error(message);
    }
}

export const governanceRoutes = {
    taxonomyPage,
    usersPage,
    rolesPage,
    storeLanguage,
    updateLanguage,
    setDefaultLanguage,
    destroyLanguage,
    storeCategory,
    updateCategory,
    destroyCategory,
    storeTag,
    updateTag,
    destroyTag,
    linkRelatedQuestions,
    unlinkRelatedQuestions,
    updateUserStatus,
    syncUserAuthorization,
    storeRole,
    updateRole: (roleId: number | string) => updateRole(String(roleId)),
    destroyRole: (roleId: number | string) => destroyRole(String(roleId)),
    listPermissions,
    usersPageUrl(query: UsersPageQuery = {}): string {
        const cleaned: Record<string, string | number> = {};

        if (query.q && query.q.trim() !== '') {
            cleaned.q = query.q.trim();
        }

        if (query.role && query.role.trim() !== '') {
            cleaned.role = query.role.trim();
        }

        if (typeof query.is_active === 'boolean') {
            cleaned.is_active = query.is_active ? 1 : 0;
        }

        if (query.page && query.page > 1) {
            cleaned.page = query.page;
        }

        return Object.keys(cleaned).length > 0
            ? usersPage.url({ query: cleaned })
            : usersPage.url();
    },
} as const;
