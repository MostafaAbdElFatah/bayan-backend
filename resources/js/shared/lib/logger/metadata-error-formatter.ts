export type LogContext = Record<string, unknown>;

export const REDACTED_PLACEHOLDER = '[REDACTED]';
export const CIRCULAR_PLACEHOLDER = '[Circular]';
export const DEFAULT_GROUP_FIELD_THRESHOLD = 4;

const EXACT_SENSITIVE_KEYS = new Set([
    'password',
    'passwd',
    'pwd',
    'passwordconfirmation',
    'currentpassword',
    'newpassword',
    'secret',
    'clientsecret',
    'token',
    'accesstoken',
    'refreshtoken',
    'idtoken',
    'apitoken',
    'apikey',
    'privatekey',
    'authorization',
    'cookie',
    'setcookie',
    'xsrftoken',
    'csrftoken',
    'twofactorsecret',
    'twofactorrecoverycodes',
    'recoverycode',
    'recoverycodes',
    'passkey',
    'credential',
    'credentials',
    'creditcard',
    'cardnumber',
    'cvv',
    'cvc',
    'ssn',
]);

const SENSITIVE_KEY_SUBSTRINGS = [
    'password',
    'passwd',
    'secret',
    'token',
    'apikey',
    'privatekey',
    'authorization',
    'cookie',
    'recoverycode',
    'credential',
] as const;

export type NormalizedLogError = {
    readonly name: string;
    readonly message: string;
    readonly summary: Record<string, unknown>;
    readonly originalError: Error | null;
    readonly fallbackValue?: unknown;
};

/**
 * Determine whether a metadata property name represents sensitive credentials or PII.
 */
export function isSensitiveMetadataKey(key: string): boolean {
    const normalized = key.toLowerCase().replace(/[^a-z0-9]/g, '');

    if (normalized === '') {
        return false;
    }

    if (EXACT_SENSITIVE_KEYS.has(normalized)) {
        return true;
    }

    return SENSITIVE_KEY_SUBSTRINGS.some((fragment) =>
        normalized.includes(fragment),
    );
}

function isPlainRecord(value: unknown): value is Record<string, unknown> {
    if (typeof value !== 'object' || value === null || Array.isArray(value)) {
        return false;
    }

    const prototype: unknown = Object.getPrototypeOf(value);

    return prototype === Object.prototype || prototype === null;
}

function sanitizeValue(value: unknown, seen: WeakSet<object>): unknown {
    if (value === null || typeof value !== 'object') {
        return value;
    }

    if (value instanceof Error || value instanceof Date) {
        return value;
    }

    if (seen.has(value)) {
        return CIRCULAR_PLACEHOLDER;
    }

    seen.add(value);

    if (Array.isArray(value)) {
        return value.map((entry) => sanitizeValue(entry, seen));
    }

    if (isPlainRecord(value)) {
        const sanitizedRecord: Record<string, unknown> = {};

        for (const [key, entryValue] of Object.entries(value)) {
            sanitizedRecord[key] = isSensitiveMetadataKey(key)
                ? REDACTED_PLACEHOLDER
                : sanitizeValue(entryValue, seen);
        }

        return sanitizedRecord;
    }

    return value;
}

/**
 * Sanitize structured metadata while preserving expandable object references
 * (never flattening metadata into JSON strings) and redacting sensitive keys.
 */
export function sanitizeLogContext(
    context?: LogContext,
): LogContext | undefined {
    if (!context || !isPlainRecord(context)) {
        return undefined;
    }

    const keys = Object.keys(context);

    if (keys.length === 0) {
        return undefined;
    }

    const seen = new WeakSet<object>();

    return sanitizeValue(context, seen) as LogContext;
}

/**
 * Format an Error or unknown thrown exception safely while preserving the
 * original Error instance so browser DevTools stack traces stay expandable.
 */
export function normalizeLoggedError(input: unknown): NormalizedLogError {
    if (input instanceof Error) {
        const name = input.name.trim() !== '' ? input.name : 'Error';
        const message =
            input.message.trim() !== '' ? input.message : 'Unexpected error';

        const summary: Record<string, unknown> = {
            name,
            message,
        };

        if ('cause' in input && input.cause !== undefined) {
            summary.cause =
                input.cause instanceof Error
                    ? {
                          name: input.cause.name,
                          message: input.cause.message,
                      }
                    : sanitizeValue(input.cause, new WeakSet<object>());
        }

        return {
            name,
            message,
            summary,
            originalError: input,
        };
    }

    if (typeof input === 'string') {
        const message =
            input.trim() !== '' ? input : 'Unknown string exception';

        return {
            name: 'NonErrorException',
            message,
            summary: {
                name: 'NonErrorException',
                message,
            },
            originalError: null,
        };
    }

    if (isPlainRecord(input)) {
        const sanitizedRecord = sanitizeLogContext(input) ?? {};
        const candidateName =
            typeof sanitizedRecord.name === 'string' &&
            sanitizedRecord.name.trim() !== ''
                ? sanitizedRecord.name
                : 'NonErrorException';
        const candidateMessage =
            typeof sanitizedRecord.message === 'string' &&
            sanitizedRecord.message.trim() !== ''
                ? sanitizedRecord.message
                : 'Thrown non-Error object';

        return {
            name: candidateName,
            message: candidateMessage,
            summary: {
                name: candidateName,
                message: candidateMessage,
            },
            originalError: null,
            fallbackValue: sanitizedRecord,
        };
    }

    let primitiveMessage: string;

    if (input === undefined) {
        primitiveMessage = 'Undefined exception value';
    } else if (input === null) {
        primitiveMessage = 'Null exception value';
    } else if (
        typeof input === 'number' ||
        typeof input === 'boolean' ||
        typeof input === 'bigint' ||
        typeof input === 'symbol'
    ) {
        primitiveMessage = String(input);
    } else if (typeof input === 'function') {
        primitiveMessage = `Thrown function ${input.name || 'anonymous'}`;
    } else {
        const constructorName =
            (input as { constructor?: { name?: string } }).constructor?.name ??
            'Object';
        primitiveMessage = `Thrown ${constructorName} instance`;
    }

    return {
        name: 'NonErrorException',
        message: primitiveMessage,
        summary: {
            name: 'NonErrorException',
            message: primitiveMessage,
        },
        originalError: null,
        fallbackValue: input,
    };
}

/**
 * Check whether an unknown value passed to `logger.error(msg, arg)` is a plain
 * structured context object rather than an Error or error-shaped payload.
 */
export function isStructuredContextCandidate(
    value: unknown,
): value is LogContext {
    if (!isPlainRecord(value)) {
        return false;
    }

    const hasErrorSignature =
        typeof value.stack === 'string' ||
        (typeof value.name === 'string' && typeof value.message === 'string');

    return !hasErrorSignature;
}

function hasNestedStructuredValue(context: LogContext): boolean {
    return Object.values(context).some((entry) => {
        if (isPlainRecord(entry) && Object.keys(entry).length > 0) {
            return true;
        }

        if (Array.isArray(entry)) {
            return entry.some((item) => isPlainRecord(item));
        }

        return false;
    });
}

/**
 * Determine whether `console.groupCollapsed()` should wrap a log entry.
 *
 * Simple logs (no context, or small flat 1..3-key metadata objects, or a lone error)
 * emit inline on a single line. Complex diagnostics (multi-field `>= threshold`,
 * nested object payloads, or combined error + context) use `console.groupCollapsed()`.
 */
export function shouldUseCollapsedGroup(options: {
    readonly context?: LogContext;
    readonly error?: NormalizedLogError;
    readonly groupFieldThreshold?: number;
}): boolean {
    const threshold =
        options.groupFieldThreshold ?? DEFAULT_GROUP_FIELD_THRESHOLD;
    const { context, error } = options;

    if (error && context) {
        return true;
    }

    if (!context) {
        return false;
    }

    const fieldCount = Object.keys(context).length;

    if (fieldCount >= threshold) {
        return true;
    }

    return hasNestedStructuredValue(context);
}
