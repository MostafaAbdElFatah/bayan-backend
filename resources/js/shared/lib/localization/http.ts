import { http } from '@inertiajs/react';
import { resolveSupportedLocale } from './config';
import { getActiveAppLocale } from './language';

let detachInertiaHttpInterceptor: (() => void) | null = null;

function hasHeaderCaseInsensitive(
    headers: Record<string, unknown>,
    targetName: string,
): boolean {
    const lowerTarget = targetName.toLowerCase();

    return Object.keys(headers).some((key) => {
        if (key.toLowerCase() !== lowerTarget) {
            return false;
        }

        const value = headers[key];

        if (typeof value === 'string') {
            return value.trim() !== '';
        }

        return typeof value === 'number' || typeof value === 'boolean';
    });
}

/**
 * Construct canonical localization HTTP headers (`Accept-Language` and `X-Locale`)
 * for outgoing Laravel API requests.
 */
export function buildLocalizationHeaders(
    localeOverride?: string | null,
): Readonly<Record<string, string>> {
    const activeLocale =
        resolveSupportedLocale(localeOverride) ?? getActiveAppLocale();

    return {
        'Accept-Language': activeLocale,
        'X-Locale': activeLocale,
    };
}

/**
 * Merge `Accept-Language` (and default JSON `Accept` header) into a native `fetch` `RequestInit`
 * without overwriting caller-supplied headers.
 */
export function createLocalizedRequestInit(
    init: RequestInit = {},
    localeOverride?: string | null,
): RequestInit {
    const headers = new Headers(init.headers);
    const activeLocale =
        resolveSupportedLocale(localeOverride) ?? getActiveAppLocale();

    if (!headers.has('Accept-Language')) {
        headers.set('Accept-Language', activeLocale);
    }

    if (!headers.has('Accept')) {
        headers.set('Accept', 'application/json');
    }

    return {
        ...init,
        headers,
    };
}

/**
 * Execute a `fetch` request against a Laravel `/api/v1/*` endpoint with the active
 * `Accept-Language` header automatically attached.
 */
export function localizedFetch(
    input: RequestInfo | URL,
    init: RequestInit = {},
    localeOverride?: string | null,
): Promise<Response> {
    return fetch(input, createLocalizedRequestInit(init, localeOverride));
}

/**
 * Register a single idempotent Inertia v3 `http.onRequest` interceptor so standalone
 * `useHttp()` API requests and XHR visits include the selected `Accept-Language` header.
 */
export function registerLocalizedHttpInterceptor(): () => void {
    if (detachInertiaHttpInterceptor !== null) {
        return detachInertiaHttpInterceptor;
    }

    const unsubscribe = http.onRequest((requestConfig) => {
        const activeLocale = getActiveAppLocale();
        const existingHeaders: Record<string, unknown> = {
            ...requestConfig.headers,
        };

        if (!hasHeaderCaseInsensitive(existingHeaders, 'Accept-Language')) {
            existingHeaders['Accept-Language'] = activeLocale;
        }

        if (!hasHeaderCaseInsensitive(existingHeaders, 'X-Locale')) {
            existingHeaders['X-Locale'] = activeLocale;
        }

        return {
            ...requestConfig,
            headers: existingHeaders,
        };
    });

    detachInertiaHttpInterceptor = () => {
        unsubscribe();
        detachInertiaHttpInterceptor = null;
    };

    return detachInertiaHttpInterceptor;
}
