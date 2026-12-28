import {
    BookOpen,
    BookOpenText,
    Folder,
    FolderGit2,
    LayoutGrid,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { index as questionsIndex } from '@/routes/questions';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/shared/types/navigation';

export const MOBILE_BREAKPOINT = 768;
export const APPEARANCE_STORAGE_KEY = 'appearance';

export const MAIN_NAV_ITEMS: NavItem[] = [
    {
        title: 'Questions',
        href: questionsIndex(),
        icon: BookOpenText,
    },
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

export const HEADER_EXTERNAL_NAV_ITEMS: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: Folder,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export const SIDEBAR_FOOTER_NAV_ITEMS: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export const SETTINGS_NAV_ITEMS: NavItem[] = [
    {
        title: 'Profile',
        href: editProfile(),
        icon: null,
    },
    {
        title: 'Security',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
];
