import { AuthLayout } from '@/features/auth';
import AppLayout from '@/shared/layouts/app-layout';
import SettingsLayout from '@/shared/layouts/settings/layout';

const SETTINGS_PAGES = new Set([
    'auth/security',
    'users/profile',
    'users/appearance',
]);

export function resolvePageLayout(name: string) {
    if (name === 'dashboard/welcome') {
        return null;
    }

    if (SETTINGS_PAGES.has(name)) {
        return [AppLayout, SettingsLayout];
    }

    if (name.startsWith('auth/')) {
        return AuthLayout;
    }

    return AppLayout;
}
