<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reusable translation relation helpers for localized Eloquent models.
 *
 * @phpstan-require-extends Model
 */
trait HasTranslations
{
    /**
     * Get the Eloquent model class for this entity's translations.
     *
     * @return class-string<Model>
     */
    abstract protected function translationModel(): string;

    /**
     * Get the foreign key linking translations back to this entity.
     */
    protected function translationForeignKey(): string
    {
        return $this->getForeignKey();
    }

    /**
     * Get all translation records for this entity.
     *
     * @return HasMany<Model, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(
            $this->translationModel(),
            $this->translationForeignKey()
        );
    }

    /**
     * Retrieve the translation for the given language, reusing eager-loaded records when available.
     */
    public function translationForLanguage(int $languageId): ?Model
    {
        if ($this->relationLoaded('translations')) {
            /** @var Collection<int, Model> $translations */
            $translations = $this->getRelation('translations');

            return $translations->first(
                static fn (Model $translation): bool => (int) $translation->getAttribute('language_id') === $languageId,
            );
        }

        return $this->translations()
            ->where('language_id', $languageId)
            ->first();
    }

    /**
     * Retrieve the approved translation for the given language, reusing eager-loaded records when available.
     */
    public function approvedTranslationForLanguage(int $languageId): ?Model
    {
        if ($this->relationLoaded('translations')) {
            /** @var Collection<int, Model> $translations */
            $translations = $this->getRelation('translations');

            return $translations->first(static function (Model $translation) use ($languageId): bool {
                $status = $translation->getAttribute('status');

                return (int) $translation->getAttribute('language_id') === $languageId
                    && ($status === ContentStatus::Approved || $status === ContentStatus::Approved->value);
            });
        }

        return $this->translations()
            ->where('language_id', $languageId)
            ->where('status', ContentStatus::Approved->value)
            ->first();
    }

    /**
     * Scope the query to records that have an approved translation in the given language.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithApprovedTranslationForLanguage(Builder $query, int $languageId): Builder
    {
        return $query->whereHas(
            'translations',
            static fn (Builder $translationQuery): Builder => $translationQuery
                ->where('language_id', $languageId)
                ->where('status', ContentStatus::Approved->value),
        );
    }
}
