export type LogLevel = 'debug' | 'info' | 'warn' | 'error';

export type LogLevelLabel = 'DEBUG' | 'INFO' | 'WARN' | 'ERROR';

export type LogEnvironment = 'development' | 'production' | 'test';

export type ConsoleMethodName = 'debug' | 'info' | 'warn' | 'error';

export type LogLevelDefinition = {
    readonly level: LogLevel;
    readonly label: LogLevelLabel;
    readonly priority: number;
    readonly consoleMethod: ConsoleMethodName;
};

export const LOG_LEVEL_DEFINITIONS: Readonly<
    Record<LogLevel, LogLevelDefinition>
> = {
    debug: {
        level: 'debug',
        label: 'DEBUG',
        priority: 10,
        consoleMethod: 'debug',
    },
    info: {
        level: 'info',
        label: 'INFO',
        priority: 20,
        consoleMethod: 'info',
    },
    warn: {
        level: 'warn',
        label: 'WARN',
        priority: 30,
        consoleMethod: 'warn',
    },
    error: {
        level: 'error',
        label: 'ERROR',
        priority: 40,
        consoleMethod: 'error',
    },
} as const;

export const PRODUCTION_MIN_LOG_LEVEL: LogLevel = 'warn';
export const DEVELOPMENT_MIN_LOG_LEVEL: LogLevel = 'debug';

/**
 * Detect the current runtime environment safely across Vite browser, SSR, and test runtimes.
 */
export function resolveRuntimeEnvironment(): LogEnvironment {
    const metaEnv = import.meta.env as
        | { PROD?: boolean; MODE?: string }
        | undefined;

    if (metaEnv?.PROD === true || metaEnv?.MODE === 'production') {
        return 'production';
    }

    if (metaEnv?.MODE === 'test') {
        return 'test';
    }

    return 'development';
}

/**
 * Resolve the effective minimum log level for an environment.
 *
 * In production, `DEBUG` and `INFO` are strictly suppressed regardless of
 * any requested `minLevel` override so styling or local configuration can
 * never bypass production filtering.
 */
export function resolveMinimumLogLevel(
    environment: LogEnvironment,
    requestedMinLevel?: LogLevel,
): LogLevel {
    if (environment === 'production') {
        if (!requestedMinLevel) {
            return PRODUCTION_MIN_LOG_LEVEL;
        }

        return LOG_LEVEL_DEFINITIONS[requestedMinLevel].priority >=
            LOG_LEVEL_DEFINITIONS[PRODUCTION_MIN_LOG_LEVEL].priority
            ? requestedMinLevel
            : PRODUCTION_MIN_LOG_LEVEL;
    }

    return requestedMinLevel ?? DEVELOPMENT_MIN_LOG_LEVEL;
}

/**
 * Determine whether a message at `level` is permitted to emit in `environment`.
 */
export function shouldEmitLog(
    level: LogLevel,
    environment: LogEnvironment,
    requestedMinLevel?: LogLevel,
): boolean {
    const effectiveMinLevel = resolveMinimumLogLevel(
        environment,
        requestedMinLevel,
    );

    return (
        LOG_LEVEL_DEFINITIONS[level].priority >=
        LOG_LEVEL_DEFINITIONS[effectiveMinLevel].priority
    );
}
