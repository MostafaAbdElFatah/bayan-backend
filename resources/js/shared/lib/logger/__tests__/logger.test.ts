import { describe, expect, it, vi } from 'vite-plus/test';
import {
    CIRCULAR_PLACEHOLDER,
    CONSOLE_STYLES,
    createLogger,
    formatBracketedTimestamp,
    formatConsoleMessage,
    formatTimestamp,
    REDACTED_PLACEHOLDER,
    type ConsoleSink,
    type LogLevel,
} from '../index';

function createMockSink() {
    const debug = vi.fn<(...args: unknown[]) => void>();
    const info = vi.fn<(...args: unknown[]) => void>();
    const log = vi.fn<(...args: unknown[]) => void>();
    const warn = vi.fn<(...args: unknown[]) => void>();
    const error = vi.fn<(...args: unknown[]) => void>();
    const groupCollapsed = vi.fn<(...args: unknown[]) => void>();
    const groupEnd = vi.fn<() => void>();

    const sink: ConsoleSink = {
        debug,
        info,
        log,
        warn,
        error,
        groupCollapsed,
        groupEnd,
    };

    return {
        sink,
        spies: {
            debug,
            info,
            log,
            warn,
            error,
            groupCollapsed,
            groupEnd,
        },
    };
}

function makeLocalDate(
    hours: number,
    minutes: number,
    seconds: number,
    milliseconds: number,
): Date {
    const date = new Date(2026, 11, 28, hours, minutes, seconds, milliseconds);

    return date;
}

describe('Timestamp & %c CSS message formatting', () => {
    it('zero-pads hours, minutes, seconds, and milliseconds as [HH:mm:ss.SSS]', () => {
        const morning = makeLocalDate(7, 5, 9, 4);
        const evening = makeLocalDate(17, 45, 20, 123);

        expect(formatTimestamp(morning)).toBe('07:05:09.004');
        expect(formatBracketedTimestamp(evening)).toBe('[17:45:20.123]');
    });

    it('formats [TIMESTAMP] [APPLICATION] [LEVEL] Message with matching %c specifiers and distinct bold level styles', () => {
        const fixedClock = makeLocalDate(17, 45, 21, 456);
        const levels: readonly LogLevel[] = ['debug', 'info', 'warn', 'error'];
        const foregroundBackgroundPairs = new Set<string>();

        for (const level of levels) {
            const formatted = formatConsoleMessage({
                level,
                message: 'Questions loaded',
                applicationName: 'BAYAAN',
                timestamp: fixedClock,
            });

            const specifierMatches =
                formatted.formatTemplate.match(/%c/g) ?? [];
            const strippedText = formatted.formatTemplate.replace(/%c/g, '');
            const levelCss = CONSOLE_STYLES.levels[level];

            expect(specifierMatches).toHaveLength(formatted.styleArgs.length);
            expect(strippedText).toBe(
                `[17:45:21.456] [BAYAAN] [${level.toUpperCase()}] Questions loaded`,
            );
            expect(formatted.plainHeader).toBe(strippedText);
            expect(formatted.styleArgs).toEqual([
                CONSOLE_STYLES.timestamp,
                CONSOLE_STYLES.reset,
                CONSOLE_STYLES.application,
                CONSOLE_STYLES.reset,
                CONSOLE_STYLES.levels[level],
                CONSOLE_STYLES.reset,
                CONSOLE_STYLES.messages[level],
            ]);
            expect(levelCss).toContain('font-weight: 700');
            expect(levelCss).toContain('color:');
            expect(levelCss).toContain('background-color:');

            foregroundBackgroundPairs.add(levelCss);
        }

        expect(foregroundBackgroundPairs.size).toBe(4);
    });
});

describe('Structured expandable context & sensitive metadata redaction', () => {
    it('passes simple structured metadata as an expandable object without stringifying or grouping', () => {
        const { sink, spies } = createMockSink();
        const testLogger = createLogger({
            environment: 'development',
            sink,
            clock: () => makeLocalDate(17, 45, 21, 456),
        });

        testLogger.info('Questions loaded', {
            count: 20,
            page: 1,
            duration: 120,
        });

        expect(spies.groupCollapsed).not.toHaveBeenCalled();
        expect(spies.info).toHaveBeenCalledTimes(1);

        const callArgs = spies.info.mock.calls[0] ?? [];
        const formatString = callArgs[0];
        const metadataArg = callArgs[callArgs.length - 1];

        expect(formatString).toBe(
            '%c[17:45:21.456]%c %c[BAYAAN]%c %c[INFO]%c %cQuestions loaded',
        );
        expect(typeof metadataArg).toBe('object');
        expect(metadataArg).toEqual({
            count: 20,
            page: 1,
            duration: 120,
        });
    });

    it('recursively redacts sensitive credentials and handles circular references safely', () => {
        const { sink, spies } = createMockSink();
        const testLogger = createLogger({
            environment: 'development',
            enableGrouping: false,
            sink,
            clock: () => makeLocalDate(17, 45, 22, 789),
        });

        const circularContext: Record<string, unknown> = {
            userId: 42,
            password: 'super-secret-password',
            nested: {
                Authorization: 'Bearer eyJhbGciOi...',
                apiKey: 'live-key-123',
                safeLocale: 'ar',
            },
        };
        circularContext.self = circularContext;

        testLogger.warn('Outgoing request diagnostics', circularContext);

        expect(spies.warn).toHaveBeenCalledTimes(1);
        const loggedContext = (spies.warn.mock.calls[0] ?? []).at(-1) as Record<
            string,
            unknown
        >;

        expect(loggedContext).toEqual({
            userId: 42,
            password: REDACTED_PLACEHOLDER,
            nested: {
                Authorization: REDACTED_PLACEHOLDER,
                apiKey: REDACTED_PLACEHOLDER,
                safeLocale: 'ar',
            },
            self: CIRCULAR_PLACEHOLDER,
        });
    });
});

describe('Error formatting & unknown exception safety', () => {
    it('uses red styling, includes error name and message, and preserves the original Error object for expandable stack traces', () => {
        const { sink, spies } = createMockSink();
        const testLogger = createLogger({
            environment: 'development',
            sink,
            clock: () => makeLocalDate(17, 45, 23, 12),
        });

        const originalError = new TypeError('Network socket closed');

        testLogger.error('Failed to fetch questions', originalError);

        expect(spies.groupCollapsed).not.toHaveBeenCalled();
        expect(spies.error).toHaveBeenCalledTimes(1);

        const callArgs = spies.error.mock.calls[0] ?? [];

        expect(callArgs[0]).toBe(
            '%c[17:45:23.012]%c %c[BAYAAN]%c %c[ERROR]%c %cFailed to fetch questions',
        );
        expect(callArgs[5]).toBe(CONSOLE_STYLES.levels.error);
        expect(callArgs[7]).toBe(CONSOLE_STYLES.messages.error);
        expect(callArgs[8]).toEqual({
            name: 'TypeError',
            message: 'Network socket closed',
        });
        expect(callArgs[9]).toBe(originalError);
    });

    it('handles unknown non-Error exceptions (strings, objects, null) safely without throwing', () => {
        const { sink, spies } = createMockSink();
        const testLogger = createLogger({
            environment: 'development',
            sink,
            clock: () => makeLocalDate(17, 45, 23, 500),
        });

        testLogger.error('String exception', 'Gateway timeout');
        testLogger.error('Null exception', null);
        testLogger.error('Object exception', {
            name: 'HttpError',
            message: 'Upstream 503',
            access_token: 'secret-token',
        });

        expect(spies.error).toHaveBeenCalledTimes(3);
        expect((spies.error.mock.calls[0] ?? [])[8]).toEqual({
            name: 'NonErrorException',
            message: 'Gateway timeout',
        });
        expect((spies.error.mock.calls[1] ?? [])[8]).toEqual({
            name: 'NonErrorException',
            message: 'Null exception value',
        });
        expect((spies.error.mock.calls[2] ?? [])[8]).toEqual({
            name: 'HttpError',
            message: 'Upstream 503',
        });
        expect((spies.error.mock.calls[2] ?? [])[9]).toEqual({
            name: 'HttpError',
            message: 'Upstream 503',
            access_token: REDACTED_PLACEHOLDER,
        });
    });
});

describe('Conditional console.groupCollapsed() behavior', () => {
    it('uses console.groupCollapsed for multi-field or combined error+context diagnostics and closes the group', () => {
        const { sink, spies } = createMockSink();
        const testLogger = createLogger({
            environment: 'development',
            sink,
            clock: () => makeLocalDate(17, 45, 20, 123),
        });

        testLogger.debug('Fetching questions', {
            endpoint: '/api/v1/questions',
            locale: 'ar',
            page: 1,
            perPage: 15,
        });

        expect(spies.groupCollapsed).toHaveBeenCalledTimes(1);
        expect(spies.groupCollapsed.mock.calls[0]?.[0]).toBe(
            '%c[17:45:20.123]%c %c[BAYAAN]%c %c[DEBUG]%c %cFetching questions',
        );
        expect(spies.debug).toHaveBeenCalledWith(
            '%cContext',
            CONSOLE_STYLES.contextLabel,
            {
                endpoint: '/api/v1/questions',
                locale: 'ar',
                page: 1,
                perPage: 15,
            },
        );
        expect(spies.groupEnd).toHaveBeenCalledTimes(1);

        const apiError = new Error('Request failed with status 500');
        testLogger.error('Search request failed', apiError, {
            query: 'causality',
            secretToken: 'hidden',
        });

        expect(spies.groupCollapsed).toHaveBeenCalledTimes(2);
        expect(spies.error).toHaveBeenCalledWith(
            '%cError: Request failed with status 500',
            CONSOLE_STYLES.errorBadge,
            {
                name: 'Error',
                message: 'Request failed with status 500',
            },
            apiError,
        );
        expect(spies.error).toHaveBeenCalledWith(
            '%cContext',
            CONSOLE_STYLES.contextLabel,
            {
                query: 'causality',
                secretToken: REDACTED_PLACEHOLDER,
            },
        );
        expect(spies.groupEnd).toHaveBeenCalledTimes(2);
    });
});

describe('Environment-based filtering & production safety', () => {
    it('suppresses DEBUG and INFO in production while keeping WARN and ERROR visible with redacted metadata', () => {
        const { sink, spies } = createMockSink();
        const clockSpy = vi.fn(() => makeLocalDate(17, 45, 22, 789));

        const prodLogger = createLogger({
            environment: 'production',
            // Attempted minLevel override must NEVER bypass production DEBUG/INFO suppression.
            minLevel: 'debug',
            sink,
            clock: clockSpy,
        });

        prodLogger.debug('Fetching questions', { page: 1 });
        prodLogger.info('Questions loaded', { count: 20 });

        expect(spies.debug).not.toHaveBeenCalled();
        expect(spies.info).not.toHaveBeenCalled();
        expect(spies.log).not.toHaveBeenCalled();
        expect(spies.groupCollapsed).not.toHaveBeenCalled();
        expect(clockSpy).not.toHaveBeenCalled();

        const prodError = new Error('Database timeout');
        prodLogger.warn('Slow API response', {
            durationMs: 850,
            api_key: 'prod-secret',
        });
        prodLogger.error('Failed to fetch questions', prodError);

        expect(spies.warn).toHaveBeenCalledTimes(1);
        expect((spies.warn.mock.calls[0] ?? []).at(-1)).toEqual({
            durationMs: 850,
            api_key: REDACTED_PLACEHOLDER,
        });
        expect(spies.error).toHaveBeenCalledTimes(1);
        expect(spies.error.mock.calls[0]).toContain(prodError);
    });
});
