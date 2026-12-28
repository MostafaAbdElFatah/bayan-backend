import type { ResolvedComponent } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

export type FeaturePageModuleMap = Record<
    string,
    () => Promise<ResolvedComponent>
>;

/**
 * Translate a canonical Laravel Inertia page name into ordered Vite glob keys
 * inside `resources/js/features/<feature>/pages/**`.
 *
 * Examples:
 * - `auth/login` -> `['./features/auth/pages/login.tsx']`
 * - `questions/moderation/review` -> `['./features/questions/pages/moderation/review.tsx']`
 * - `dashboard` -> `['./features/dashboard/pages/dashboard.tsx', './features/dashboard/pages/index.tsx']`
 */
export function buildInertiaPageCandidates(name: string): readonly string[] {
    const normalizedName = name.trim().replace(/^\/+|\/+$/g, '');

    if (normalizedName === '' || normalizedName.includes('..')) {
        throw new Error(`Invalid Inertia page name "${name}".`);
    }

    if (
        normalizedName.startsWith('pages/') ||
        normalizedName.includes('/pages/')
    ) {
        throw new Error(
            `Inertia page name "${name}" must not expose the internal "/pages/" segment. Use "<feature>/<page>" instead.`,
        );
    }

    const firstSlashIndex = normalizedName.indexOf('/');

    if (firstSlashIndex === -1) {
        return [
            `./features/${normalizedName}/pages/${normalizedName}.tsx`,
            `./features/${normalizedName}/pages/index.tsx`,
        ];
    }

    const featureName = normalizedName.slice(0, firstSlashIndex);
    const pagePath = normalizedName.slice(firstSlashIndex + 1);

    if (featureName === '' || pagePath === '') {
        throw new Error(`Invalid Inertia page name "${name}".`);
    }

    return [`./features/${featureName}/pages/${pagePath}.tsx`];
}

export function resolveInertiaPage(
    name: string,
    pages: FeaturePageModuleMap,
): Promise<ResolvedComponent> {
    const candidates = buildInertiaPageCandidates(name);
    const matchedCandidate = candidates.find((candidate) =>
        Object.hasOwn(pages, candidate),
    );

    if (!matchedCandidate) {
        const expectedLocations = candidates
            .map((candidate) => candidate.replace(/^\.\//, 'resources/js/'))
            .join(' or ');

        throw new Error(
            `Inertia page "${name}" could not be resolved. Expected page component at: ${expectedLocations}`,
        );
    }

    return resolvePageComponent(matchedCandidate, pages);
}
