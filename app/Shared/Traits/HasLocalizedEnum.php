<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use BackedEnum;
use ValueError;

/**
 * Shared localized display labels, canonical wire strings, and legacy string resolution for backed enums.
 *
 * @phpstan-require-implements BackedEnum
 */
trait HasLocalizedEnum
{
    /**
     * Resolve the localized human-readable display label for this enum case.
     */
    public function label(?string $locale = null): string
    {
        $key = $this->translationKey();
        $translated = __($key, [], $locale);

        if (is_string($translated) && $translated !== $key) {
            return $translated;
        }

        return ucwords(str_replace('_', ' ', $this->caseSnakeKey()));
    }

    /**
     * Build the translation key in `lang/{locale}/enums.php` for this enum case.
     */
    public function translationKey(): string
    {
        $lastSeparator = strrpos(static::class, '\\');
        $shortClassName = $lastSeparator === false
            ? static::class
            : substr(static::class, $lastSeparator + 1);

        $enumGroup = self::toSnakeCase($shortClassName);

        return "enums.{$enumGroup}.{$this->caseSnakeKey()}";
    }

    /**
     * Get the canonical string representation used at external API, HTML, and notification boundaries.
     */
    public function wireValue(): string
    {
        $backed = $this->backedValue();

        return is_string($backed) ? $backed : $this->caseSnakeKey();
    }

    /**
     * Resolve a case from its canonical or legacy string representation, throwing a ValueError when unknown.
     */
    public static function fromLegacyString(string $value): static
    {
        return static::tryFromLegacyString($value)
            ?? throw new ValueError(sprintf('"%s" is not a valid legacy backing value for enum %s', $value, static::class));
    }

    /**
     * Safely resolve a case from its canonical or legacy string representation.
     */
    public static function tryFromLegacyString(?string $value): ?static
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));

        if ($normalized === '') {
            return null;
        }

        foreach (static::cases() as $case) {
            if (strtolower($case->wireValue()) === $normalized || $case->caseSnakeKey() === $normalized) {
                return $case;
            }
        }

        return null;
    }

    /**
     * Safely resolve a case from an enum instance, backing int/string value, numeric string, or legacy string.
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

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                return null;
            }

            $intCandidate = ctype_digit($trimmed) ? (int) $trimmed : null;

            foreach (static::cases() as $case) {
                $backed = $case->backedValue();

                if ($backed === $trimmed || ($intCandidate !== null && $backed === $intCandidate)) {
                    return $case;
                }
            }

            return static::tryFromLegacyString($trimmed);
        }

        return null;
    }

    /**
     * Return this case's scalar backing value typed across both int-backed and string-backed enums.
     */
    private function backedValue(): int|string
    {
        return $this->value;
    }

    /**
     * Convert this enum case name into normalized lowercase `snake_case`.
     */
    private function caseSnakeKey(): string
    {
        return self::toSnakeCase($this->name);
    }

    /**
     * Convert a `PascalCase` or `SCREAMING_SNAKE_CASE` identifier into lowercase `snake_case`.
     */
    private static function toSnakeCase(string $identifier): string
    {
        if (strtoupper($identifier) === $identifier) {
            return strtolower($identifier);
        }

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $identifier));
    }
}
