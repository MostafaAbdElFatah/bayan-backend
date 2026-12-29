<?php

declare(strict_types=1);

namespace App\Shared\Localization;

use App\Shared\Enums\TextDirection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Retrieve and cache active platform languages from persistent storage.
 *
 * @phpstan-type LanguagePayload array{id: int, code: string, name: string, direction: string, is_default: bool}
 */
class AvailableLanguageProvider
{
    private const string CACHE_KEY = 'languages.active';

    /**
     * Retrieve all active languages ordered with the default language first, then alphabetically by code.
     *
     * @return list<LanguagePayload>
     */
    public function getAvailableLanguages(): array
    {
        /** @var list<LanguagePayload> $languages */
        $languages = Cache::memo()->rememberForever(
            self::CACHE_KEY,
            static function (): array {
                return DB::table('languages')
                    ->select(['id', 'code', 'name', 'direction', 'is_default'])
                    ->where('is_active', true)
                    ->orderByDesc('is_default')
                    ->orderBy('code')
                    ->get()
                    ->map(static fn (object $row): array => [
                        'id' => (int) $row->id,
                        'code' => (string) $row->code,
                        'name' => (string) $row->name,
                        'direction' => (TextDirection::tryFromMixed($row->direction) ?? TextDirection::Rtl)->wireValue(),
                        'is_default' => (bool) $row->is_default,
                    ])
                    ->values()
                    ->all();
            },
        );

        return $languages;
    }

    /**
     * Invalidate the cached active languages payload.
     */
    public function clearCache(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }
}
