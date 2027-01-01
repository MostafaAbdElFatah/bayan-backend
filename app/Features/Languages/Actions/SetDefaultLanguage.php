<?php

declare(strict_types=1);

namespace App\Features\Languages\Actions;

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SetDefaultLanguage
{
    /**
     * Designate a language as the sole active default language inside a row-locked transaction (`FR-001`).
     */
    public function handle(User $actor, Language $language): Language
    {
        Gate::forUser($actor)->authorize('update', $language);

        return DB::transaction(static function () use ($language): Language {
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

            foreach ($lockedLanguages as $candidate) {
                if ($candidate->id !== $target->id && $candidate->is_default) {
                    $candidate->forceFill(['is_default' => false])->save();
                }
            }

            if (! $target->is_active || ! $target->is_default) {
                $target->forceFill([
                    'is_active' => true,
                    'is_default' => true,
                ])->save();
            }

            return $target;
        });
    }
}
