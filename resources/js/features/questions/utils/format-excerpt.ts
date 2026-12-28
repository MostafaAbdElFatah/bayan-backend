/**
 * Normalize whitespace and truncate long editorial text bodies to a clean reader excerpt.
 */
export function formatExcerpt(body: string, maxLength = 210): string {
    const normalized = body.replace(/\s+/g, ' ').trim();

    if (normalized.length <= maxLength) {
        return normalized;
    }

    return `${normalized.slice(0, maxLength).trimEnd()}…`;
}
