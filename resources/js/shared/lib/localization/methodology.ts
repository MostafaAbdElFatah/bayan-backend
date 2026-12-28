/**
 * Canonical methodology translation keys stored in `locales/<locale>/methodology.json`.
 */
export const METHODOLOGY_TRANSLATION_KEYS = [
    'descriptive',
    'experimental',
    'analytical',
    'comparative',
    'historical',
    'inductive',
    'deductive',
] as const;

export type MethodologyTranslationKey =
    (typeof METHODOLOGY_TRANSLATION_KEYS)[number];

export type BackendMethodologyEnumKey =
    | Uppercase<MethodologyTranslationKey>
    | Capitalize<MethodologyTranslationKey>
    | MethodologyTranslationKey;

/**
 * Type-safe mapping from stable backend `MethodologyType` enum identifiers to JSON translation keys.
 * Decoupled completely from numeric database or enum values.
 */
export const METHODOLOGY_ENUM_TO_TRANSLATION_KEY: Readonly<
    Record<Uppercase<MethodologyTranslationKey>, MethodologyTranslationKey>
> = {
    DESCRIPTIVE: 'descriptive',
    EXPERIMENTAL: 'experimental',
    ANALYTICAL: 'analytical',
    COMPARATIVE: 'comparative',
    HISTORICAL: 'historical',
    INDUCTIVE: 'inductive',
    DEDUCTIVE: 'deductive',
} as const;

/**
 * Resolve a backend `MethodologyType` identifier (e.g. `DESCRIPTIVE`, `Descriptive`, or `descriptive`)
 * into its strongly typed `methodology` namespace translation key, or null when unrecognized.
 */
export function resolveMethodologyTranslationKey(
    identifier: string | null | undefined,
): MethodologyTranslationKey | null {
    if (typeof identifier !== 'string') {
        return null;
    }

    const normalized = identifier.trim().toUpperCase();

    if (
        normalized !== '' &&
        Object.hasOwn(METHODOLOGY_ENUM_TO_TRANSLATION_KEY, normalized)
    ) {
        return METHODOLOGY_ENUM_TO_TRANSLATION_KEY[
            normalized as Uppercase<MethodologyTranslationKey>
        ];
    }

    return null;
}
