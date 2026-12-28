import type { Auth, SharedFlash, SharedLocale } from '@/shared/types';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            locale?: SharedLocale;
            flash?: SharedFlash;
            sidebarOpen: boolean;
        };
    }
}
