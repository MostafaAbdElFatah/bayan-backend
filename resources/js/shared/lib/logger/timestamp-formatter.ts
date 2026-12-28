/**
 * Format a Date instance into `HH:mm:ss.SSS` 24-hour local wall-clock precision
 * (e.g., `17:45:20.123`).
 */
export function formatTimestamp(date: Date = new Date()): string {
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    const seconds = String(date.getSeconds()).padStart(2, '0');
    const milliseconds = String(date.getMilliseconds()).padStart(3, '0');

    return `${hours}:${minutes}:${seconds}.${milliseconds}`;
}

/**
 * Format a Date instance into a bracketed console timestamp token (e.g., `[17:45:20.123]`).
 */
export function formatBracketedTimestamp(date: Date = new Date()): string {
    return `[${formatTimestamp(date)}]`;
}
