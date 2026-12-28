import { CONSOLE_STYLES, type ConsoleStylePalette } from './console-styles';
import { LOG_LEVEL_DEFINITIONS, type LogLevel } from './log-levels';
import { formatBracketedTimestamp } from './timestamp-formatter';

export type MessageFormatInput = {
    readonly level: LogLevel;
    readonly message: string;
    readonly applicationName: string;
    readonly timestamp?: Date;
    readonly styles?: ConsoleStylePalette;
};

export type FormattedConsoleMessage = {
    readonly formatTemplate: string;
    readonly styleArgs: readonly string[];
    readonly plainHeader: string;
};

/**
 * Build the `%c`-styled console format string and corresponding CSS style arguments.
 *
 * Visual layout:
 * `[TIMESTAMP] [APPLICATION] [LEVEL] Message`
 *
 * Reset `%c` tokens isolate pill backgrounds so badge colors do not bleed across
 * separating spaces in Chrome, Firefox, or Safari developer consoles.
 */
export function formatConsoleMessage({
    level,
    message,
    applicationName,
    timestamp = new Date(),
    styles = CONSOLE_STYLES,
}: MessageFormatInput): FormattedConsoleMessage {
    const bracketedTimestamp = formatBracketedTimestamp(timestamp);
    const normalizedApp = applicationName.trim().toUpperCase() || 'BAYAAN';
    const levelLabel = LOG_LEVEL_DEFINITIONS[level].label;
    const trimmedMessage = message.trim();

    const plainHeader = `${bracketedTimestamp} [${normalizedApp}] [${levelLabel}] ${trimmedMessage}`;
    const formatTemplate = `%c${bracketedTimestamp}%c %c[${normalizedApp}]%c %c[${levelLabel}]%c %c${trimmedMessage}`;

    const styleArgs: readonly string[] = [
        styles.timestamp,
        styles.reset,
        styles.application,
        styles.reset,
        styles.levels[level],
        styles.reset,
        styles.messages[level],
    ];

    return {
        formatTemplate,
        styleArgs,
        plainHeader,
    };
}
