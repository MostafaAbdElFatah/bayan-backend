import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type NavigationTranslationKey =
    | 'navigation.questions'
    | 'navigation.mySubmissions'
    | 'navigation.moderationQueue'
    | 'navigation.taxonomyGovernance'
    | 'navigation.userGovernance'
    | 'navigation.roleGovernance'
    | 'navigation.dashboard'
    | 'navigation.dbmlStudio'
    | 'navigation.profile'
    | 'navigation.security'
    | 'navigation.appearance'
    | 'navigation.repository'
    | 'navigation.documentation';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    titleKey?: NavigationTranslationKey;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};
