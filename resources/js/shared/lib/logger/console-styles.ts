import type { LogLevel } from './log-levels';

export type ConsoleStylePalette = {
    readonly reset: string;
    readonly timestamp: string;
    readonly application: string;
    readonly levels: Readonly<Record<LogLevel, string>>;
    readonly messages: Readonly<Record<LogLevel, string>>;
    readonly contextLabel: string;
    readonly errorBadge: string;
};

const BADGE_BASE_CSS =
    'padding: 1px 6px; border-radius: 3px; line-height: 1.4;';

/**
 * Centralized `%c` CSS styles engineered for Chrome, Firefox, and Safari DevTools.
 * Uses standard inline CSS declarations without external styling dependencies.
 */
export const CONSOLE_STYLES: ConsoleStylePalette = {
    reset: '',
    timestamp:
        'color: #64748b; background-color: #f1f5f9; border: 1px solid #e2e8f0; font-weight: 500; padding: 1px 5px; border-radius: 3px;',
    application: `color: #f8fafc; background-color: #0f172a; font-weight: 600; ${BADGE_BASE_CSS}`,
    levels: {
        debug: `color: #0e7490; background-color: #ecfeff; border: 1px solid #a5f3fc; font-weight: 700; ${BADGE_BASE_CSS}`,
        info: `color: #ffffff; background-color: #2563eb; font-weight: 700; ${BADGE_BASE_CSS}`,
        warn: `color: #78350f; background-color: #fbbf24; font-weight: 700; ${BADGE_BASE_CSS}`,
        error: `color: #ffffff; background-color: #dc2626; font-weight: 700; ${BADGE_BASE_CSS}`,
    },
    messages: {
        debug: 'color: #475569; font-weight: 400;',
        info: 'color: inherit; font-weight: 400;',
        warn: 'color: #b45309; font-weight: 500;',
        error: 'color: #dc2626; font-weight: 600;',
    },
    contextLabel: 'color: #64748b; font-weight: 600;',
    errorBadge: `color: #dc2626; background-color: #fef2f2; border: 1px solid #fecaca; font-weight: 700; ${BADGE_BASE_CSS}`,
} as const;
