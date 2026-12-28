import type { ResolvedComponent } from '@inertiajs/react';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { bootstrapApplication } from '@/app/bootstrap';
import { resolvePageLayout } from '@/app/layouts/resolve-page-layout';
import { AppProviders } from '@/app/providers/app-providers';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) =>
        resolvePageComponent(
            `./features/${name}.tsx`,
            import.meta.glob<ResolvedComponent>('./features/**/pages/**/*.tsx'),
        ),
    layout: resolvePageLayout,
    strictMode: true,
    withApp(app) {
        return <AppProviders>{app}</AppProviders>;
    },
    progress: {
        color: '#4B5563',
    },
});

bootstrapApplication();
