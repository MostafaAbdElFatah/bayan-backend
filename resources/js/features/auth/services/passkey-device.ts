const BROWSER_PATTERNS: ReadonlyArray<{ pattern: RegExp; name: string }> = [
    { pattern: /Edg|Edge/, name: 'Edge' },
    { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
    { pattern: /Firefox|FxiOS/, name: 'Firefox' },
    { pattern: /Chrome|CriOS/, name: 'Chrome' },
    { pattern: /Safari/, name: 'Safari' },
];

const OS_PATTERNS: ReadonlyArray<{ pattern: RegExp; name: string }> = [
    { pattern: /iPhone/, name: 'iPhone' },
    { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
    { pattern: /Android/, name: 'Android' },
    { pattern: /Mac/, name: 'Mac' },
    { pattern: /Windows/, name: 'Windows' },
];

export function detectDefaultPasskeyName(userAgent?: string): string {
    const resolvedUserAgent =
        userAgent ??
        (typeof navigator !== 'undefined' ? navigator.userAgent : '');

    if (!resolvedUserAgent) {
        return '';
    }

    const browser = BROWSER_PATTERNS.find(({ pattern }) =>
        pattern.test(resolvedUserAgent),
    )?.name;

    const operatingSystem = OS_PATTERNS.find(({ pattern }) =>
        pattern.test(resolvedUserAgent),
    )?.name;

    return [browser, operatingSystem].filter(Boolean).join(' on ') || '';
}
