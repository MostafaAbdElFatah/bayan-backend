<?php

declare(strict_types=1);

namespace App\Features\Languages\Actions;

use App\Features\Languages\Exceptions\DefaultLanguageProtectedException;
use App\Features\Languages\Exceptions\LanguageInUseConflictException;
use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DeleteLanguage
{
    /**
     * Delete an unused non-default language inside a row-locked transaction.
     *
     * @throws DefaultLanguageProtectedException
     * @throws LanguageInUseConflictException
     */
    public function handle(User $actor, Language $language): void
    {
        Gate::forUser($actor)->authorize('delete', $language);

        DB::transaction(function () use ($language): void {
            /** @var Language $locked */
            $locked = Language::query()
                ->whereKey($language->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->is_default) {
                throw new DefaultLanguageProtectedException($locked->id, $locked->code);
            }

            if ($this->isReferenced($locked->id)) {
                throw new LanguageInUseConflictException($locked->id, $locked->code);
            }

            $locked->delete();
        });
    }

    private function isReferenced(int $languageId): bool
    {
        foreach ([
            'question_translations',
            'answer_translations',
            'response_methodology_step_translations',
            'category_translations',
            'tag_translations',
        ] as $table) {
            if (DB::table($table)->where('language_id', $languageId)->exists()) {
                return true;
            }
        }

        return false;
    }
}
