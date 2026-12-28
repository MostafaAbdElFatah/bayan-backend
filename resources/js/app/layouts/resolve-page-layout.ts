import { AuthLayout } from '@/features/auth';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

const SETTINGS_PAGES = new Set([
    'auth/pages/security',
    'users/pages/profile',
    'users/pages/appearance',
]);

export function resolvePageLayout(name: string) {
    if (name === 'dashboard/pages/welcome') {
        return null;
    }

    if (SETTINGS_PAGES.has(name)) {
        return [AppLayout, SettingsLayout];
    }

    if (name.startsWith('auth/pages/')) {
        return AuthLayout;
    }

    return AppLayout;
}
