<?php

declare(strict_types=1);

namespace App\Features\Languages\Actions;

use App\Features\Languages\Exceptions\DefaultLanguageProtectedException;
use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\TextDirection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateLanguage
{
    /**
     * Update a language record inside a row-locked transaction, protecting the sole default language (`409`).
     *
     * @param  array{code?: string, name?: string, direction?: int|string|TextDirection, is_active?: bool, is_default?: bool}  $attributes
     *
     * @throws DefaultLanguageProtectedException
     */
    public function handle(User $actor, Language $language, array $attributes): Language
    {
        Gate::forUser($actor)->authorize('update', $language);

        return DB::transaction(static function () use ($language, $attributes): Language {
            /** @var Collection<int, Language> $lockedLanguages */
            $lockedLanguages = Language::query()
                ->whereKey($language->id)
                ->orWhere('is_default', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $target = $lockedLanguages->firstWhere('id', $language->id);

            if (! $target instanceof Language) {
                throw (new ModelNotFoundException)->setModel(Language::class, [$language->id]);
            }

            if ($target->is_default) {
                if (
                    (array_key_exists('is_active', $attributes) && ! (bool) $attributes['is_active'])
                    || (array_key_exists('is_default', $attributes) && ! (bool) $attributes['is_default'])
                ) {
                    throw new DefaultLanguageProtectedException($target->id, $target->code);
                }
            }

            $updates = [];

            if (array_key_exists('code', $attributes)) {
                $updates['code'] = strtolower(trim($attributes['code']));
            }

            if (array_key_exists('name', $attributes)) {
                $updates['name'] = trim($attributes['name']);
            }

            if (array_key_exists('direction', $attributes)) {
                $resolvedDirection = TextDirection::tryFromMixed($attributes['direction']);

                if ($resolvedDirection !== null) {
                    $updates['direction'] = $resolvedDirection;
                }
            }

            if (array_key_exists('is_active', $attributes)) {
                $updates['is_active'] = (bool) $attributes['is_active'];
            }

            $promoteToDefault = ! $target->is_default
                && array_key_exists('is_default', $attributes)
                && (bool) $attributes['is_default'];

            if ($promoteToDefault) {
                foreach ($lockedLanguages as $candidate) {
                    if ($candidate->id !== $target->id && $candidate->is_default) {
                        $candidate->forceFill(['is_default' => false])->save();
                    }
                }

                $updates['is_active'] = true;
                $updates['is_default'] = true;
            }

            if ($updates !== []) {
                $target->forceFill($updates)->save();
            }

            return $target;
        });
    }
}
