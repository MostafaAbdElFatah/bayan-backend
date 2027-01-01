<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use BackedEnum;
use ValueError;

/**
 * Provides localization, canonical wire values, and backward-compatible
 * resolution for backed enums.
 *
 * @phpstan-require-implements BackedEnum
 */
trait HasLocalizedEnum
{
    /**
     * Get the localized human-readable label.
     */
    public function label(?string $locale = null): string
    {
        $key = $this->translationKey();
        $translation = __($key, [], $locale);

        if (is_string($translation) && $translation !== $key) {
            return $translation;
        }

        return self::humanize($this->caseSnakeKey());
    }

    /**
     * Get the translation key.
     *
     * Format: enums.{enum_name}.{case_name}
     */
    public function translationKey(): string
    {
        return sprintf(
            'enums.%s.%s',
            self::toSnakeCase(class_basename(static::class)),
            $this->caseSnakeKey(),
        );
    }

    /**
     * Get the canonical external representation.
     */
    public function wireValue(): string
    {
        $backed = $this->backedValue();

        return is_string($backed) ? $backed : $this->caseSnakeKey();
    }

    /**
     * Resolve an enum case from its canonical or legacy string value.
     *
     * @throws ValueError
     */
    public static function fromLegacyString(string $value): static
    {
        return static::tryFromLegacyString($value)
            ?? throw new ValueError(
                sprintf(
                    '"%s" is not a valid legacy backing value for enum %s',
                    $value,
                    static::class,
                ),
            );
    }

    /**
     * Safely resolve an enum case from its canonical or legacy string value.
     */
    public static function tryFromLegacyString(?string $value): ?static
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $normalized = strtolower(trim($value));

        foreach (static::cases() as $case) {
            if (
                strtolower($case->wireValue()) === $normalized
                || $case->caseSnakeKey() === $normalized
            ) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Safely resolve an enum case from supported mixed input.
     *
     * Supports:
     * - Enum instances
     * - Integer backing values
     * - String backing values
     * - Numeric strings for integer-backed enums
     * - Legacy string representations
     */
    public static function tryFromMixed(mixed $value): ?static
    {
        if ($value instanceof static) {
            return $value;
        }

        if (is_int($value)) {
            foreach (static::cases() as $case) {
                if ($case->backedValue() === $value) {
                    return $case;
                }
            }

            return null;
        }

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $intCandidate = ctype_digit($value) ? (int) $value : null;

        foreach (static::cases() as $case) {
            $backed = $case->backedValue();

            if ($backed === $value || ($intCandidate !== null && $backed === $intCandidate)) {
                return $case;
            }
        }

        return static::tryFromLegacyString($value);
    }

    /**
     * Return this case's scalar backing value typed across both int-backed and string-backed enums.
     */
    private function backedValue(): int|string
    {
        return $this->value;
    }

    /**
     * Convert the enum case name to snake_case.
     */
    private function caseSnakeKey(): string
    {
        return self::toSnakeCase($this->name);
    }

    /**
     * Convert PascalCase or SCREAMING_SNAKE_CASE to snake_case.
     */
    private static function toSnakeCase(string $value): string
    {
        if (strtoupper($value) === $value) {
            return strtolower($value);
        }

        return strtolower(
            (string) preg_replace('/(?<!^)[A-Z]/', '_$0', $value),
        );
    }

    /**
     * Convert snake_case into a human-readable label.
     */
    private static function humanize(string $value): string
    {
        return ucwords(str_replace('_', ' ', $value));
    }
}
