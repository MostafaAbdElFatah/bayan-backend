<?php

declare(strict_types=1);

namespace App\Shared\Localization;

class TranslationService
{
    /**
     * Resolve a localized string.
     *
     * @param  array<string, string|int|float>  $replace
     */
    public function translate(string $key, array $replace = []): string
    {
        $translated = __($key, $replace);

        return is_string($translated) ? $translated : $key;
    }
}
