import { CONSOLE_STYLES, type ConsoleStylePalette } from './console-styles';
import {
    LOG_LEVEL_DEFINITIONS,
    resolveRuntimeEnvironment,
    shouldEmitLog,
    type LogEnvironment,
    type LogLevel,
} from './log-levels';
import { formatConsoleMessage } from './message-formatter';
import {
    DEFAULT_GROUP_FIELD_THRESHOLD,
    isStructuredContextCandidate,
    normalizeLoggedError,
    sanitizeLogContext,
    shouldUseCollapsedGroup,
    type LogContext,
    type NormalizedLogError,
} from './metadata-error-formatter';

export const DEFAULT_APPLICATION_NAME = 'BAYAAN';

export type ConsoleSink = {
    debug?: (...args: unknown[]) => void;
    info?: (...args: unknown[]) => void;
    log: (...args: unknown[]) => void;
    warn: (...args: unknown[]) => void;
    error: (...args: unknown[]) => void;
    groupCollapsed?: (...args: unknown[]) => void;
    groupEnd?: () => void;
};

export type LoggerOptions = {
    readonly applicationName?: string;
    readonly environment?: LogEnvironment;
    readonly minLevel?: LogLevel;
    readonly enableGrouping?: boolean;
    readonly groupFieldThreshold?: number;
    readonly clock?: () => Date;
    readonly sink?: ConsoleSink;
    readonly styles?: ConsoleStylePalette;
    readonly defaultContext?: LogContext;
};

export type Logger = {
    debug: (message: string, context?: LogContext) => void;
    info: (message: string, context?: LogContext) => void;
    warn: (message: string, context?: LogContext) => void;
    error: (
        message: string,
        errorOrContext?: unknown,
        context?: LogContext,
    ) => void;
    withContext: (scopedContext: LogContext) => Logger;
};

function resolveConsoleMethod(
    sink: ConsoleSink,
    level: LogLevel,
): (...args: unknown[]) => void {
    const methodName = LOG_LEVEL_DEFINITIONS[level].consoleMethod;

    if (methodName === 'debug') {
        return sink.debug ? sink.debug.bind(sink) : sink.log.bind(sink);
    }

    if (methodName === 'info') {
        return sink.info ? sink.info.bind(sink) : sink.log.bind(sink);
    }

    if (methodName === 'warn') {
        return sink.warn.bind(sink);
    }

    return sink.error.bind(sink);
}

function mergeContexts(
    baseContext?: LogContext,
    callContext?: LogContext,
): LogContext | undefined {
    if (!baseContext && !callContext) {
        return undefined;
    }

    if (!baseContext) {
        return callContext;
    }

    if (!callContext) {
        return baseContext;
    }

    return {
        ...baseContext,
        ...callContext,
    };
}

/**
 * Create a styled, environment-aware browser console logger instance.
 */
export function createLogger(options: LoggerOptions = {}): Logger {
    const applicationName = options.applicationName ?? DEFAULT_APPLICATION_NAME;
    const enableGrouping = options.enableGrouping ?? true;
    const groupFieldThreshold =
        options.groupFieldThreshold ?? DEFAULT_GROUP_FIELD_THRESHOLD;
    const styles = options.styles ?? CONSOLE_STYLES;
    const clock = options.clock ?? (() => new Date());
    const baseContext = options.defaultContext;

    const getEnvironment = (): LogEnvironment =>
        options.environment ?? resolveRuntimeEnvironment();

    const getSink = (): ConsoleSink | null => {
        if (options.sink) {
            return options.sink;
        }

        return typeof console !== 'undefined' ? console : null;
    };

    const emit = (
        level: LogLevel,
        message: string,
        rawContext?: LogContext,
        normalizedError?: NormalizedLogError,
    ): void => {
        const activeEnvironment = getEnvironment();

        if (!shouldEmitLog(level, activeEnvironment, options.minLevel)) {
            return;
        }

        const sink = getSink();

        if (!sink) {
            return;
        }

        const sanitizedContext = sanitizeLogContext(
            mergeContexts(baseContext, rawContext),
        );

        const formatted = formatConsoleMessage({
            level,
            message,
            applicationName,
            timestamp: clock(),
            styles,
        });

        const targetMethod = resolveConsoleMethod(sink, level);
        const canGroup =
            enableGrouping &&
            typeof sink.groupCollapsed === 'function' &&
            typeof sink.groupEnd === 'function';

        const useCollapsedGroup =
            canGroup &&
            shouldUseCollapsedGroup({
                context: sanitizedContext,
                error: normalizedError,
                groupFieldThreshold,
            });

        if (useCollapsedGroup && sink.groupCollapsed && sink.groupEnd) {
            sink.groupCollapsed(
                formatted.formatTemplate,
                ...formatted.styleArgs,
            );

            try {
                if (normalizedError) {
                    const errorArgs: unknown[] = [
                        `%c${normalizedError.name}: ${normalizedError.message}`,
                        styles.errorBadge,
                        normalizedError.summary,
                    ];

                    if (normalizedError.originalError) {
                        errorArgs.push(normalizedError.originalError);
                    } else if (normalizedError.fallbackValue !== undefined) {
                        errorArgs.push(normalizedError.fallbackValue);
                    }

                    sink.error(...errorArgs);
                }

                if (sanitizedContext) {
                    targetMethod(
                        '%cContext',
                        styles.contextLabel,
                        sanitizedContext,
                    );
                }
            } finally {
                sink.groupEnd();
            }

            return;
        }

        const inlineArgs: unknown[] = [
            formatted.formatTemplate,
            ...formatted.styleArgs,
        ];

        if (normalizedError) {
            inlineArgs.push(normalizedError.summary);

            if (normalizedError.originalError) {
                inlineArgs.push(normalizedError.originalError);
            } else if (normalizedError.fallbackValue !== undefined) {
                inlineArgs.push(normalizedError.fallbackValue);
            }
        }

        if (sanitizedContext) {
            inlineArgs.push(sanitizedContext);
        }

        targetMethod(...inlineArgs);
    };

    return {
        debug(message: string, context?: LogContext): void {
            emit('debug', message, context);
        },

        info(message: string, context?: LogContext): void {
            emit('info', message, context);
        },

        warn(message: string, context?: LogContext): void {
            emit('warn', message, context);
        },

        error(
            message: string,
            errorOrContext?: unknown,
            context?: LogContext,
        ): void {
            if (context !== undefined) {
                const normalized =
                    errorOrContext !== undefined
                        ? normalizeLoggedError(errorOrContext)
                        : undefined;
                emit('error', message, context, normalized);

                return;
            }

            if (errorOrContext === undefined) {
                emit('error', message);

                return;
            }

            if (isStructuredContextCandidate(errorOrContext)) {
                emit('error', message, errorOrContext);

                return;
            }

            emit(
                'error',
                message,
                undefined,
                normalizeLoggedError(errorOrContext),
            );
        },

        withContext(scopedContext: LogContext): Logger {
            return createLogger({
                ...options,
                defaultContext: mergeContexts(baseContext, scopedContext),
            });
        },
    };
}

export const logger: Logger = createLogger();
