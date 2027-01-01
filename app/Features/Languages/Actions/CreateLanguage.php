<?php

declare(strict_types=1);

namespace App\Features\Languages\Actions;

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\TextDirection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateLanguage
{
    /**
     * Create a new language inside a transaction, atomically transferring the sole default flag when requested.
     *
     * @param  array{code: string, name: string, direction: int|string|TextDirection, is_active?: bool, is_default?: bool}  $attributes
     */
    public function handle(User $actor, array $attributes): Language
    {
        Gate::forUser($actor)->authorize('create', Language::class);

        $direction = TextDirection::tryFromMixed($attributes['direction']) ?? TextDirection::Ltr;
        $isActive = array_key_exists('is_active', $attributes) ? (bool) $attributes['is_active'] : true;
        $requestedDefault = array_key_exists('is_default', $attributes) && (bool) $attributes['is_default'];

        return DB::transaction(static function () use ($attributes, $direction, $isActive, $requestedDefault): Language {
            $currentDefaults = Language::query()
                ->where('is_default', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $makeDefault = $requestedDefault || ($isActive && $currentDefaults->isEmpty());
            $effectiveIsActive = $makeDefault ? true : $isActive;

            if ($makeDefault) {
                foreach ($currentDefaults as $existingDefault) {
                    $existingDefault->forceFill(['is_default' => false])->save();
                }
            }

            return Language::query()->create([
                'code' => strtolower(trim($attributes['code'])),
                'name' => trim($attributes['name']),
                'direction' => $direction,
                'is_active' => $effectiveIsActive,
                'is_default' => $makeDefault,
            ]);
        });
    }
}
