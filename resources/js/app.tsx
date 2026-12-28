import type { ResolvedComponent } from '@inertiajs/react';
import { createInertiaApp } from '@inertiajs/react';
import { bootstrapApplication } from '@/app/bootstrap';
import { resolveInertiaPage } from '@/app/inertia/resolve-inertia-page';
import { resolvePageLayout } from '@/app/layouts/resolve-page-layout';
import { AppProviders } from '@/app/providers/app-providers';
import {
    applyDocumentLocaleAttributes,
    initializeLocalization,
    resolveFeatureNamespaces,
} from '@/shared/lib/localization';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
const featurePages = import.meta.glob<ResolvedComponent>(
    './features/*/pages/**/*.tsx',
);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name, page) => {
        const sharedLocale = page?.props.locale;
        const availableCodes =
            sharedLocale?.available.map((language) => language.code) ?? [];

        await initializeLocalization({
            initialLocale: sharedLocale?.active.code,
            namespaces: resolveFeatureNamespaces(name),
            additionalSupportedLocales: availableCodes,
        });

        if (sharedLocale?.active.code) {
            applyDocumentLocaleAttributes(
                sharedLocale.active.code,
                sharedLocale.active.direction,
            );
        }

        return resolveInertiaPage(name, featurePages);
    },
    layout: resolvePageLayout,
    strictMode: true,
    withApp(app, { page }) {
        return (
            <AppProviders initialLocale={page.props.locale}>{app}</AppProviders>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

bootstrapApplication();
