<?php

declare(strict_types=1);

namespace App\Features\Questions\Services;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Cohesive read service for published question detail graphs, Q3 language fallback, and discovery taxonomy filters.
 */
final class PublishedQuestionDetailService
{
    /**
     * Verify public visibility, load approved question translations, and resolve the displayed translation (with Q3 fallback).
     */
    public function resolveDisplayableTranslation(Question $question, ?int $activeLanguageId): ?QuestionTranslation
    {
        if ($question->trashed() || $question->status !== ContentStatus::Approved) {
            return null;
        }

        $question->load([
            'author:id,name',
            'translations' => static function (HasMany $query): void {
                $query
                    ->where('status', ContentStatus::Approved->value)
                    ->whereHas(
                        'language',
                        static fn (Builder $languageQuery): Builder => $languageQuery->where('is_active', true),
                    )
                    ->with('language:id,code,name,direction,is_default');
            },
        ]);

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $question->getRelation('translations');

        foreach ($translations as $translation) {
            if ($activeLanguageId === null || $translation->language_id === $activeLanguageId) {
                return $translation;
            }
        }

        foreach ($translations as $translation) {
            if ($translation->relationLoaded('language') && $translation->language->is_default) {
                return $translation;
            }
        }

        return null;
    }

    /**
     * Eager-load approved categories, tags, answers, and ordered methodology steps for the displayed language (with default fallback).
     */
    public function loadCoreDetailRelations(Question $question, QuestionTranslation $displayedTranslation): void
    {
        $candidateLanguageIds = $this->resolveCandidateLanguageIds($question, $displayedTranslation);
        $withFallbackLanguage = count($candidateLanguageIds) > 1;

        $question->load([
            'categories' => function (MorphToMany $categoryQuery) use ($candidateLanguageIds, $withFallbackLanguage): void {
                $categoryQuery
                    ->where('categories.type', CategoryType::Question->value)
                    ->whereHas(
                        'translations',
                        fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                    )
                    ->with([
                        'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                            $q,
                            $candidateLanguageIds,
                            $withFallbackLanguage,
                        ),
                    ])
                    ->orderBy('categories.slug');
            },
            'tags' => function (BelongsToMany $tagQuery) use ($candidateLanguageIds, $withFallbackLanguage): void {
                $tagQuery
                    ->whereHas(
                        'translations',
                        fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                    )
                    ->with([
                        'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                            $q,
                            $candidateLanguageIds,
                            $withFallbackLanguage,
                        ),
                    ])
                    ->orderBy('tags.slug');
            },
            'answers' => function (HasMany $answerQuery) use ($candidateLanguageIds, $withFallbackLanguage): void {
                $answerQuery
                    ->where('answers.status', ContentStatus::Approved->value)
                    ->whereHas(
                        'translations',
                        fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                    )
                    ->orderBy('answers.created_at')
                    ->orderBy('answers.id')
                    ->with([
                        'author:id,name',
                        'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                            $q,
                            $candidateLanguageIds,
                            true,
                        ),
                        'methodologySteps' => function (HasMany $stepQuery) use (
                            $candidateLanguageIds,
                            $withFallbackLanguage,
                        ): void {
                            $stepQuery
                                ->whereHas(
                                    'translations',
                                    fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                                )
                                ->orderBy('step_order')
                                ->with([
                                    'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                                        $q,
                                        $candidateLanguageIds,
                                        $withFallbackLanguage,
                                    ),
                                ]);
                        },
                    ]);
            },
        ]);
    }

    /**
     * Eager-load canonical bidirectional approved related questions.
     */
    public function loadRelatedQuestions(Question $question, QuestionTranslation $displayedTranslation): void
    {
        $candidateLanguageIds = $this->resolveCandidateLanguageIds($question, $displayedTranslation);
        $withFallbackLanguage = count($candidateLanguageIds) > 1;

        $constrainRelatedQuestions = function (BelongsToMany $relatedQuery) use (
            $candidateLanguageIds,
            $withFallbackLanguage,
        ): void {
            $relatedQuery
                ->where('questions.status', ContentStatus::Approved->value)
                ->whereHas(
                    'translations',
                    fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                )
                ->with([
                    'translations' => fn (Relation $q) => $this->eagerApprovedTranslations(
                        $q,
                        $candidateLanguageIds,
                        $withFallbackLanguage,
                    ),
                ])
                ->orderBy('questions.id');
        };

        $question->load([
            'relatedQuestions' => $constrainRelatedQuestions,
            'inverseRelatedQuestions' => $constrainRelatedQuestions,
        ]);
    }

    /**
     * Eager-load non-deleted comments in chronological order with author summaries.
     */
    public function loadComments(Question $question): void
    {
        $question->load([
            'comments' => static function (HasMany $commentQuery): void {
                $commentQuery
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->with('author:id,name');
            },
        ]);
    }

    /**
     * List active platform languages ordered with the default language first.
     *
     * @return list<array{id: int, code: string, name: string, direction: string, is_default: bool}>
     */
    public function getActiveLanguageOptions(): array
    {
        $languages = Language::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'direction', 'is_default']);

        $options = [];

        foreach ($languages as $language) {
            $options[] = [
                'id' => $language->id,
                'code' => $language->code,
                'name' => $language->name,
                'direction' => $language->direction->wireValue(),
                'is_default' => $language->is_default,
            ];
        }

        return $options;
    }

    /**
     * Build the hierarchical question category filter tree strictly for approved translations in the active language.
     *
     * @return list<array{id: int, slug: string, name: string|null, description: string|null, children: list<array{id: int, slug: string, name: string|null, description: string|null}>}>
     */
    public function getQuestionCategoryTree(?int $activeLanguageId): array
    {
        $languageFilterId = $activeLanguageId ?? 0;

        $categories = Category::query()
            ->whereNull('parent_id')
            ->where('type', CategoryType::Question->value)
            ->whereHas(
                'translations',
                static fn (Builder $q): Builder => $q
                    ->where('language_id', $languageFilterId)
                    ->where('status', ContentStatus::Approved->value),
            )
            ->with([
                'translations' => static function (HasMany $q) use ($languageFilterId): void {
                    $q->where('language_id', $languageFilterId)
                        ->where('status', ContentStatus::Approved->value);
                },
                'children' => static function (HasMany $childrenQuery) use ($languageFilterId): void {
                    $childrenQuery
                        ->where('type', CategoryType::Question->value)
                        ->whereHas(
                            'translations',
                            static fn (Builder $q): Builder => $q
                                ->where('language_id', $languageFilterId)
                                ->where('status', ContentStatus::Approved->value),
                        )
                        ->with([
                            'translations' => static function (HasMany $q) use ($languageFilterId): void {
                                $q->where('language_id', $languageFilterId)
                                    ->where('status', ContentStatus::Approved->value);
                            },
                        ])
                        ->orderBy('slug');
                },
            ])
            ->orderBy('slug')
            ->get();

        $tree = [];

        foreach ($categories as $category) {
            /** @var Collection<int, CategoryTranslation> $translations */
            $translations = $category->getRelation('translations');
            $translation = $translations->first();

            /** @var Collection<int, Category> $children */
            $children = $category->getRelation('children');
            $childNodes = [];

            foreach ($children as $child) {
                /** @var Collection<int, CategoryTranslation> $childTranslations */
                $childTranslations = $child->getRelation('translations');
                $childTranslation = $childTranslations->first();

                $childNodes[] = [
                    'id' => $child->id,
                    'slug' => $child->slug,
                    'name' => $childTranslation?->name,
                    'description' => $childTranslation?->description,
                ];
            }

            $tree[] = [
                'id' => $category->id,
                'slug' => $category->slug,
                'name' => $translation?->name,
                'description' => $translation?->description,
                'children' => $childNodes,
            ];
        }

        return $tree;
    }

    /**
     * List active tag filter options strictly having an approved translation in the active language.
     *
     * @return list<array{id: int, slug: string, name: string|null}>
     */
    public function getTagFilterOptions(?int $activeLanguageId): array
    {
        $languageFilterId = $activeLanguageId ?? 0;

        $tags = Tag::query()
            ->whereHas(
                'translations',
                static fn (Builder $q): Builder => $q
                    ->where('language_id', $languageFilterId)
                    ->where('status', ContentStatus::Approved->value),
            )
            ->with([
                'translations' => static function (HasMany $q) use ($languageFilterId): void {
                    $q->where('language_id', $languageFilterId)
                        ->where('status', ContentStatus::Approved->value);
                },
            ])
            ->orderBy('slug')
            ->get();

        $items = [];

        foreach ($tags as $tag) {
            /** @var Collection<int, TagTranslation> $translations */
            $translations = $tag->getRelation('translations');
            $translation = $translations->first();

            $items[] = [
                'id' => $tag->id,
                'slug' => $tag->slug,
                'name' => $translation?->name,
            ];
        }

        return $items;
    }

    /**
     * @return list<int>
     */
    private function resolveCandidateLanguageIds(Question $question, QuestionTranslation $displayedTranslation): array
    {
        $displayedLanguageId = $displayedTranslation->language_id;

        if ($displayedTranslation->relationLoaded('language') && $displayedTranslation->language->is_default) {
            return [$displayedLanguageId];
        }

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $question->getRelation('translations');

        foreach ($translations as $translation) {
            if ($translation->relationLoaded('language') && $translation->language->is_default) {
                return array_values(array_unique([$displayedLanguageId, $translation->language_id]));
            }
        }

        $defaultLanguageId = Language::query()->active()->default()->value('id');

        return is_int($defaultLanguageId) && $defaultLanguageId !== $displayedLanguageId
            ? [$displayedLanguageId, $defaultLanguageId]
            : [$displayedLanguageId];
    }

    /**
     * @param  Builder<*>  $translationQuery
     * @param  list<int>  $candidateLanguageIds
     */
    private function scopeApprovedTranslations(Builder $translationQuery, array $candidateLanguageIds): void
    {
        $translationQuery
            ->whereIn('language_id', $candidateLanguageIds)
            ->where('status', ContentStatus::Approved->value);
    }

    /**
     * @param  Relation<*, *, *>  $translationQuery
     * @param  list<int>  $candidateLanguageIds
     */
    private function eagerApprovedTranslations(
        Relation $translationQuery,
        array $candidateLanguageIds,
        bool $withLanguage,
    ): void {
        $translationQuery
            ->whereIn('language_id', $candidateLanguageIds)
            ->where('status', ContentStatus::Approved->value);

        if ($withLanguage) {
            $translationQuery->with('language:id,code,name,direction,is_default');
        }
    }
}
