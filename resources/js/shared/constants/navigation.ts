import {
    BookOpen,
    BookOpenText,
    ClipboardList,
    Database,
    Folder,
    FolderTree,
    GitCompareArrows,
    LayoutGrid,
    ShieldCheck,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as adminModerationIndex } from '@/routes/admin/moderation';
import { index as adminRolesIndex } from '@/routes/admin/roles';
import { index as adminTaxonomyIndex } from '@/routes/admin/taxonomy';
import { index as adminUsersIndex } from '@/routes/admin/users';
import { edit as editAppearance } from '@/routes/appearance';
import { index as dbmlIndex } from '@/routes/dbml';
import { edit as editProfile } from '@/routes/profile';
import { index as questionsIndex } from '@/routes/questions';
import { edit as editSecurity } from '@/routes/security';
import { index as submissionsIndex } from '@/routes/submissions';
import type { NavItem } from '@/shared/types/navigation';
import type { User } from '@/shared/types/session';

export const MOBILE_BREAKPOINT = 768;
export const APPEARANCE_STORAGE_KEY = 'appearance';

const QUESTIONS_NAV_ITEM: NavItem = {
    title: 'Questions',
    titleKey: 'navigation.questions',
    href: questionsIndex(),
    icon: BookOpenText,
};

const MY_SUBMISSIONS_NAV_ITEM: NavItem = {
    title: 'My Submissions',
    titleKey: 'navigation.mySubmissions',
    href: submissionsIndex(),
    icon: ClipboardList,
};

const DASHBOARD_NAV_ITEM: NavItem = {
    title: 'Dashboard',
    titleKey: 'navigation.dashboard',
    href: dashboard(),
    icon: LayoutGrid,
};

const DBML_STUDIO_NAV_ITEM: NavItem = {
    title: 'DBML Studio',
    titleKey: 'navigation.dbmlStudio',
    href: dbmlIndex(),
    icon: Database,
};

export const MAIN_NAV_ITEMS: NavItem[] = [
    QUESTIONS_NAV_ITEM,
    MY_SUBMISSIONS_NAV_ITEM,
    DASHBOARD_NAV_ITEM,
    ...(import.meta.env.DEV ? [DBML_STUDIO_NAV_ITEM] : []),
];

function userHasAnyPermission(
    user: User,
    requiredPermissions: readonly string[],
): boolean {
    if (user.is_active === false) {
        return false;
    }

    if ((user.roles ?? []).includes('super-admin')) {
        return true;
    }

    const granted = user.permissions ?? [];

    return requiredPermissions.some((permission) =>
        granted.includes(permission),
    );
}

/**
 * Resolve primary navigation items tailored to the visitor's authentication and Spatie RBAC scope.
 */
export function resolveMainNavItems(user: User | null | undefined): NavItem[] {
    if (!user) {
        return [QUESTIONS_NAV_ITEM];
    }

    const items: NavItem[] = [
        QUESTIONS_NAV_ITEM,
        MY_SUBMISSIONS_NAV_ITEM,
        DASHBOARD_NAV_ITEM,
    ];

    if (
        userHasAnyPermission(user, [
            'versions.review.content',
            'versions.review.translations',
            'questions.moderate',
            'answers.moderate',
        ])
    ) {
        items.push({
            title: 'Moderation Queue',
            titleKey: 'navigation.moderationQueue',
            href: adminModerationIndex(),
            icon: GitCompareArrows,
        });
    }

    if (
        userHasAnyPermission(user, [
            'languages.manage',
            'categories.manage',
            'tags.manage',
            'related-questions.manage',
        ])
    ) {
        items.push({
            title: 'Taxonomy & Languages',
            titleKey: 'navigation.taxonomyGovernance',
            href: adminTaxonomyIndex(),
            icon: FolderTree,
        });
    }

    if (userHasAnyPermission(user, ['users.manage'])) {
        items.push({
            title: 'Users & Access',
            titleKey: 'navigation.userGovernance',
            href: adminUsersIndex(),
            icon: Users,
        });
    }

    if (userHasAnyPermission(user, ['roles.manage'])) {
        items.push({
            title: 'Roles & Permissions',
            titleKey: 'navigation.roleGovernance',
            href: adminRolesIndex(),
            icon: ShieldCheck,
        });
    }

    if (import.meta.env.DEV) {
        items.push(DBML_STUDIO_NAV_ITEM);
    }

    return items;
}

export const HEADER_EXTERNAL_NAV_ITEMS: NavItem[] = [
    {
        title: 'Repository',
        titleKey: 'navigation.repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: Folder,
    },
    {
        title: 'Documentation',
        titleKey: 'navigation.documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export const SETTINGS_NAV_ITEMS: NavItem[] = [
    {
        title: 'Profile',
        titleKey: 'navigation.profile',
        href: editProfile(),
        icon: null,
    },
    {
        title: 'Security',
        titleKey: 'navigation.security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        titleKey: 'navigation.appearance',
        href: editAppearance(),
        icon: null,
    },
];
