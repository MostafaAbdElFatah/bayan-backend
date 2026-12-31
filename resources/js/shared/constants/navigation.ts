import {
    BookOpen,
    BookOpenText,
    ClipboardList,
    Database,
    Folder,
    LayoutGrid,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { index as dbmlIndex } from '@/routes/dbml';
import { edit as editProfile } from '@/routes/profile';
import { index as questionsIndex } from '@/routes/questions';
import { edit as editSecurity } from '@/routes/security';
import { index as submissionsIndex } from '@/routes/submissions';
import type { NavItem } from '@/shared/types/navigation';

export const MOBILE_BREAKPOINT = 768;
export const APPEARANCE_STORAGE_KEY = 'appearance';

export const MAIN_NAV_ITEMS: NavItem[] = [
    {
        title: 'Questions',
        titleKey: 'navigation.questions',
        href: questionsIndex(),
        icon: BookOpenText,
    },
    {
        title: 'My Submissions',
        titleKey: 'navigation.mySubmissions',
        href: submissionsIndex(),
        icon: ClipboardList,
    },
    {
        title: 'Dashboard',
        titleKey: 'navigation.dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    ...(import.meta.env.DEV
        ? [
              {
                  title: 'DBML Studio',
                  titleKey: 'navigation.dbmlStudio' as const,
                  href: dbmlIndex(),
                  icon: Database,
              },
          ]
        : []),
];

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
