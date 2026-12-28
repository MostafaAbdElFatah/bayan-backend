import type { ResolvedComponent } from '@inertiajs/react';
import { createInertiaApp } from '@inertiajs/react';
import { bootstrapApplication } from '@/app/bootstrap';
import { resolveInertiaPage } from '@/app/inertia/resolve-inertia-page';
import { resolvePageLayout } from '@/app/layouts/resolve-page-layout';
import { AppProviders } from '@/app/providers/app-providers';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const featurePages = import.meta.glob<ResolvedComponent>(
    './features/*/pages/**/*.tsx',
);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => resolveInertiaPage(name, featurePages),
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
