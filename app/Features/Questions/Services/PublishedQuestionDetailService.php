<?php

declare(strict_types=1);

namespace App\Features\Questions\Services;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use App\Shared\Localization\AvailableLanguageProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cohesive read service for published question detail graphs, Q3 language fallback, and cached discovery taxonomy filters.
 *
 * @phpstan-import-type LanguagePayload from AvailableLanguageProvider
 *
 * @phpstan-type CategoryTreeChildNode array{id: int, slug: string, name: string|null, description: string|null}
 * @phpstan-type CategoryTreeNode array{id: int, slug: string, name: string|null, description: string|null, children: list<CategoryTreeChildNode>}
 * @phpstan-type TagFilterOption array{id: int, slug: string, name: string|null}
 * @phpstan-type EntityRevisionMeta array{latest_approved_version_id: int|null, approved_versions_count: int}
 */
final class PublishedQuestionDetailService
{
    private const string CATEGORY_TREE_CACHE_PREFIX = 'questions.taxonomy.categories.';

    private const string CACHED_CATEGORY_LANGUAGES_KEY = 'questions.taxonomy.categories.languages';

    private const string TAG_OPTIONS_CACHE_PREFIX = 'questions.taxonomy.tags.';

    private const string CACHED_TAG_LANGUAGES_KEY = 'questions.taxonomy.tags.languages';

    /**
     * Lazily hydrated Language models keyed by ID alongside their source payload for staleness safety.
     *
     * @var array<int, array{payload: LanguagePayload, model: Language}>
     */
    private array $hydratedLanguages = [];

    public function __construct(
        private readonly AvailableLanguageProvider $availableLanguageProvider,
    ) {}

    /**
     * Verify public visibility, load approved question translations, and resolve the displayed translation (with Q3 fallback).
     */
    public function resolveDisplayableTranslation(Question $question, ?int $activeLanguageId): ?QuestionTranslation
    {
        if ($question->trashed() || $question->status !== ContentStatus::Approved) {
            return null;
        }

        $activePayloadsById = $this->resolveActiveLanguagePayloadsById();

        if ($activePayloadsById === []) {
            return null;
        }

        $activeLanguageIds = array_keys($activePayloadsById);

        $question->load([
            'translations' => static function (HasMany $query) use ($activeLanguageIds): void {
                $query
                    ->select([
                        'id',
                        'question_id',
                        'language_id',
                        'title',
                        'body',
                        'status',
                        'reviewed_at',
                    ])
                    ->where('status', ContentStatus::Approved->value)
                    ->whereIn('language_id', $activeLanguageIds);
            },
        ]);

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $question->getRelation('translations');
        $this->attachLanguagesToTranslations($translations, $activePayloadsById);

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
        $activePayloadsById = $this->resolveActiveLanguagePayloadsById();
        $candidateLanguageIds = $this->resolveCandidateLanguageIds(
            $question,
            $displayedTranslation,
            $activePayloadsById,
        );
        $withFallbackLanguage = count($candidateLanguageIds) > 1;

        $question->loadMissing('author:id,name');

        $question->load([
            'categories' => function (MorphToMany $categoryQuery) use ($candidateLanguageIds): void {
                $categoryQuery
                    ->select(['categories.id', 'categories.slug'])
                    ->where('categories.type', CategoryType::Question->value)
                    ->whereHas(
                        'translations',
                        fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                    )
                    ->with([
                        'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                            $q,
                            $candidateLanguageIds,
                            ['id', 'category_id', 'language_id', 'name', 'status'],
                        ),
                    ])
                    ->orderBy('categories.slug');
            },
            'tags' => function (BelongsToMany $tagQuery) use ($candidateLanguageIds): void {
                $tagQuery
                    ->select(['tags.id', 'tags.slug'])
                    ->whereHas(
                        'translations',
                        fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                    )
                    ->with([
                        'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                            $q,
                            $candidateLanguageIds,
                            ['id', 'tag_id', 'language_id', 'name', 'status'],
                        ),
                    ])
                    ->orderBy('tags.slug');
            },
            'answers' => function (HasMany $answerQuery) use ($candidateLanguageIds): void {
                $answerQuery
                    ->select([
                        'answers.id',
                        'answers.question_id',
                        'answers.user_id',
                        'answers.status',
                        'answers.created_at',
                        'answers.deleted_at',
                    ])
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
                            [
                                'id',
                                'answer_id',
                                'language_id',
                                'short_answer',
                                'detailed_answer',
                                'status',
                                'reviewed_at',
                            ],
                        ),
                        'methodologySteps' => function (HasMany $stepQuery) use ($candidateLanguageIds): void {
                            $stepQuery
                                ->select(['id', 'answer_id', 'methodology_type', 'step_order'])
                                ->whereHas(
                                    'translations',
                                    fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                                )
                                ->orderBy('step_order')
                                ->with([
                                    'translations' => fn (HasMany $q) => $this->eagerApprovedTranslations(
                                        $q,
                                        $candidateLanguageIds,
                                        ['id', 'step_id', 'language_id', 'name', 'description', 'status'],
                                    ),
                                ]);
                        },
                    ]);
            },
        ]);

        if ($withFallbackLanguage) {
            /** @var Collection<int, Category> $categories */
            $categories = $question->getRelation('categories');
            foreach ($categories as $category) {
                $this->attachLanguagesToModelTranslations($category, $activePayloadsById);
            }

            /** @var Collection<int, Tag> $tags */
            $tags = $question->getRelation('tags');
            foreach ($tags as $tag) {
                $this->attachLanguagesToModelTranslations($tag, $activePayloadsById);
            }
        }

        /** @var Collection<int, Answer> $answers */
        $answers = $question->getRelation('answers');
        foreach ($answers as $answer) {
            $this->attachLanguagesToModelTranslations($answer, $activePayloadsById);

            if ($withFallbackLanguage && $answer->relationLoaded('methodologySteps')) {
                /** @var Collection<int, ResponseMethodologyStep> $steps */
                $steps = $answer->getRelation('methodologySteps');
                foreach ($steps as $step) {
                    $this->attachLanguagesToModelTranslations($step, $activePayloadsById);
                }
            }
        }
    }

    /**
     * Eager-load canonical bidirectional approved related questions.
     */
    public function loadRelatedQuestions(Question $question, QuestionTranslation $displayedTranslation): void
    {
        $activePayloadsById = $this->resolveActiveLanguagePayloadsById();
        $candidateLanguageIds = $this->resolveCandidateLanguageIds(
            $question,
            $displayedTranslation,
            $activePayloadsById,
        );
        $withFallbackLanguage = count($candidateLanguageIds) > 1;

        $constrainRelatedQuestions = function (BelongsToMany $relatedQuery) use ($candidateLanguageIds): void {
            $relatedQuery
                ->select(['questions.id', 'questions.status', 'questions.deleted_at'])
                ->where('questions.status', ContentStatus::Approved->value)
                ->whereHas(
                    'translations',
                    fn (Builder $q) => $this->scopeApprovedTranslations($q, $candidateLanguageIds),
                )
                ->with([
                    'translations' => fn (Relation $q) => $this->eagerApprovedTranslations(
                        $q,
                        $candidateLanguageIds,
                        ['id', 'question_id', 'language_id', 'title', 'status'],
                    ),
                ])
                ->orderBy('questions.id');
        };

        $question->load([
            'relatedQuestions' => $constrainRelatedQuestions,
            'inverseRelatedQuestions' => $constrainRelatedQuestions,
        ]);

        if ($withFallbackLanguage) {
            foreach (['relatedQuestions', 'inverseRelatedQuestions'] as $relation) {
                /** @var Collection<int, Question> $relatedQuestions */
                $relatedQuestions = $question->getRelation($relation);
                foreach ($relatedQuestions as $relatedQuestion) {
                    $this->attachLanguagesToModelTranslations($relatedQuestion, $activePayloadsById);
                }
            }
        }
    }

    /**
     * Eager-load non-deleted comments in chronological order with author summaries.
     */
    public function loadComments(Question $question): void
    {
        $question->load([
            'comments' => static function (HasMany $commentQuery): void {
                $commentQuery
                    ->select(['id', 'question_id', 'user_id', 'body', 'created_at', 'deleted_at'])
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->with('author:id,name');
            },
        ]);
    }

    /**
     * Batch-load approved revision lineage metadata and available answer languages for the detail page drawer.
     *
     * @return array{
     *     question: EntityRevisionMeta,
     *     question_translation: array<int, EntityRevisionMeta>,
     *     answer_translation: array<int, EntityRevisionMeta>,
     *     answer_available_languages: array<int, list<string>>,
     * }
     */
    public function loadRevisionSummary(Question $question, QuestionTranslation $displayedTranslation): array
    {
        $answerTranslationRows = DB::table('answers')
            ->join('answer_translations', 'answer_translations.answer_id', '=', 'answers.id')
            ->join('languages', 'languages.id', '=', 'answer_translations.language_id')
            ->where('answers.question_id', $question->id)
            ->whereNull('answers.deleted_at')
            ->where('answers.status', ContentStatus::Approved->value)
            ->where('answer_translations.status', ContentStatus::Approved->value)
            ->where('languages.is_active', true)
            ->get([
                'answers.id as answer_id',
                'answer_translations.id as translation_id',
                'languages.code as language_code',
            ]);

        /** @var list<int> $answerTranslationIds */
        $answerTranslationIds = [];
        /** @var array<int, list<string>> $answerAvailableLanguages */
        $answerAvailableLanguages = [];

        foreach ($answerTranslationRows as $row) {
            $answerId = (int) $row->answer_id;
            $translationId = (int) $row->translation_id;
            $languageCode = (string) $row->language_code;

            $answerTranslationIds[] = $translationId;
            $existingCodes = $answerAvailableLanguages[$answerId] ?? [];

            if (! in_array($languageCode, $existingCodes, true)) {
                $existingCodes[] = $languageCode;
                sort($existingCodes);
                $answerAvailableLanguages[$answerId] = $existingCodes;
            }
        }

        $versionRows = DB::table('versions')
            ->where('status', VersionStatus::Approved->value)
            ->where(static function (\Illuminate\Database\Query\Builder $query) use (
                $question,
                $displayedTranslation,
                $answerTranslationIds,
            ): void {
                $query->where(static function (\Illuminate\Database\Query\Builder $questionQuery) use ($question): void {
                    $questionQuery
                        ->where('versionable_type', 'question')
                        ->where('versionable_id', $question->id);
                })->orWhere(static function (\Illuminate\Database\Query\Builder $translationQuery) use ($displayedTranslation): void {
                    $translationQuery
                        ->where('versionable_type', 'question_translation')
                        ->where('versionable_id', $displayedTranslation->id);
                });

                if ($answerTranslationIds !== []) {
                    $query->orWhere(static function (\Illuminate\Database\Query\Builder $answerQuery) use ($answerTranslationIds): void {
                        $answerQuery
                            ->where('versionable_type', 'answer_translation')
                            ->whereIn('versionable_id', $answerTranslationIds);
                    });
                }
            })
            ->orderBy('version_number')
            ->orderBy('id')
            ->get(['id', 'versionable_type', 'versionable_id']);

        /** @var EntityRevisionMeta $questionMeta */
        $questionMeta = [
            'latest_approved_version_id' => null,
            'approved_versions_count' => 0,
        ];
        /** @var array<int, EntityRevisionMeta> $questionTranslationMeta */
        $questionTranslationMeta = [];
        /** @var array<int, EntityRevisionMeta> $answerTranslationMeta */
        $answerTranslationMeta = [];

        foreach ($versionRows as $versionRow) {
            $versionId = (int) $versionRow->id;
            $entityId = (int) $versionRow->versionable_id;
            $morphType = (string) $versionRow->versionable_type;

            if ($morphType === 'question') {
                $questionMeta['latest_approved_version_id'] = $versionId;
                $questionMeta['approved_versions_count']++;
            } elseif ($morphType === 'question_translation') {
                $current = $questionTranslationMeta[$entityId] ?? [
                    'latest_approved_version_id' => null,
                    'approved_versions_count' => 0,
                ];
                $current['latest_approved_version_id'] = $versionId;
                $current['approved_versions_count']++;
                $questionTranslationMeta[$entityId] = $current;
            } elseif ($morphType === 'answer_translation') {
                $current = $answerTranslationMeta[$entityId] ?? [
                    'latest_approved_version_id' => null,
                    'approved_versions_count' => 0,
                ];
                $current['latest_approved_version_id'] = $versionId;
                $current['approved_versions_count']++;
                $answerTranslationMeta[$entityId] = $current;
            }
        }

        return [
            'question' => $questionMeta,
            'question_translation' => $questionTranslationMeta,
            'answer_translation' => $answerTranslationMeta,
            'answer_available_languages' => $answerAvailableLanguages,
        ];
    }

    /**
     * List active platform languages ordered with the default language first from the memoized language cache.
     *
     * @return list<array{id: int, code: string, name: string, direction: string, is_default: bool}>
     */
    public function getActiveLanguageOptions(): array
    {
        return $this->availableLanguageProvider->getAvailableLanguages();
    }

    /**
     * Build and cache the hierarchical question category filter tree strictly for approved translations in the active language.
     *
     * @return list<CategoryTreeNode>
     */
    public function getQuestionCategoryTree(?int $activeLanguageId): array
    {
        if ($activeLanguageId === null || $activeLanguageId < 1) {
            return [];
        }

        $cacheKey = self::CATEGORY_TREE_CACHE_PREFIX.$activeLanguageId;
        $cached = Cache::memo()->get($cacheKey);

        if (is_array($cached)) {
            /** @var list<CategoryTreeNode> $cached */
            return $cached;
        }

        $rows = DB::table('categories')
            ->join('category_translations', 'category_translations.category_id', '=', 'categories.id')
            ->where('categories.type', CategoryType::Question->value)
            ->where('category_translations.language_id', $activeLanguageId)
            ->where('category_translations.status', ContentStatus::Approved->value)
            ->orderBy('categories.slug')
            ->get([
                'categories.id',
                'categories.parent_id',
                'categories.slug',
                'category_translations.name',
                'category_translations.description',
            ]);

        /** @var list<object{id: int|string, parent_id: int|string|null, slug: string, name: string|null, description: string|null}> $roots */
        $roots = [];
        /** @var array<int, list<CategoryTreeChildNode>> $childrenByParent */
        $childrenByParent = [];

        foreach ($rows as $row) {
            if ($row->parent_id === null) {
                $roots[] = $row;

                continue;
            }

            $parentId = (int) $row->parent_id;
            $childrenByParent[$parentId][] = [
                'id' => (int) $row->id,
                'slug' => (string) $row->slug,
                'name' => is_string($row->name) ? $row->name : null,
                'description' => is_string($row->description) ? $row->description : null,
            ];
        }

        $tree = [];

        foreach ($roots as $root) {
            $rootId = (int) $root->id;
            $tree[] = [
                'id' => $rootId,
                'slug' => (string) $root->slug,
                'name' => is_string($root->name) ? $root->name : null,
                'description' => is_string($root->description) ? $root->description : null,
                'children' => $childrenByParent[$rootId] ?? [],
            ];
        }

        Cache::memo()->forever($cacheKey, $tree);
        $this->registerCachedLanguage(self::CACHED_CATEGORY_LANGUAGES_KEY, $activeLanguageId);

        return $tree;
    }

    /**
     * List and cache active tag filter options strictly having an approved translation in the active language.
     *
     * @return list<TagFilterOption>
     */
    public function getTagFilterOptions(?int $activeLanguageId): array
    {
        if ($activeLanguageId === null || $activeLanguageId < 1) {
            return [];
        }

        $cacheKey = self::TAG_OPTIONS_CACHE_PREFIX.$activeLanguageId;
        $cached = Cache::memo()->get($cacheKey);

        if (is_array($cached)) {
            /** @var list<TagFilterOption> $cached */
            return $cached;
        }

        $rows = DB::table('tags')
            ->join('tag_translations', 'tag_translations.tag_id', '=', 'tags.id')
            ->where('tag_translations.language_id', $activeLanguageId)
            ->where('tag_translations.status', ContentStatus::Approved->value)
            ->orderBy('tags.slug')
            ->get([
                'tags.id',
                'tags.slug',
                'tag_translations.name',
            ]);

        $items = [];

        foreach ($rows as $row) {
            $items[] = [
                'id' => (int) $row->id,
                'slug' => (string) $row->slug,
                'name' => is_string($row->name) ? $row->name : null,
            ];
        }

        Cache::memo()->forever($cacheKey, $items);
        $this->registerCachedLanguage(self::CACHED_TAG_LANGUAGES_KEY, $activeLanguageId);

        return $items;
    }

    /**
     * Invalidate cached question category filter trees for one language or all cached languages.
     */
    public function clearQuestionCategoryCache(?int $languageId = null): void
    {
        $this->invalidateLanguageScopedCache(
            self::CACHED_CATEGORY_LANGUAGES_KEY,
            self::CATEGORY_TREE_CACHE_PREFIX,
            $languageId,
        );
    }

    /**
     * Invalidate cached tag filter options for one language or all cached languages.
     */
    public function clearTagFilterCache(?int $languageId = null): void
    {
        $this->invalidateLanguageScopedCache(
            self::CACHED_TAG_LANGUAGES_KEY,
            self::TAG_OPTIONS_CACHE_PREFIX,
            $languageId,
        );
    }

    /**
     * Invalidate both cached question category trees and tag filter options.
     */
    public function clearTaxonomyCache(?int $languageId = null): void
    {
        $this->clearQuestionCategoryCache($languageId);
        $this->clearTagFilterCache($languageId);
    }

    /**
     * Index cached active language scalar payloads by ID without hydrating Eloquent models.
     *
     * @return array<int, LanguagePayload>
     */
    private function resolveActiveLanguagePayloadsById(): array
    {
        $payloadsById = [];

        foreach ($this->availableLanguageProvider->getAvailableLanguages() as $payload) {
            $payloadsById[$payload['id']] = $payload;
        }

        return $payloadsById;
    }

    /**
     * Lazily hydrate and memoize a single Language model only when a loaded translation references it.
     *
     * @param  array<int, LanguagePayload>  $activePayloadsById
     */
    private function resolveHydratedLanguage(int $languageId, array $activePayloadsById): ?Language
    {
        if (! isset($activePayloadsById[$languageId])) {
            unset($this->hydratedLanguages[$languageId]);

            return null;
        }

        $payload = $activePayloadsById[$languageId];

        if (
            isset($this->hydratedLanguages[$languageId])
            && $this->hydratedLanguages[$languageId]['payload'] === $payload
        ) {
            return $this->hydratedLanguages[$languageId]['model'];
        }

        $direction = TextDirection::tryFromMixed($payload['direction']) ?? TextDirection::Rtl;

        /** @var Language $language */
        $language = (new Language)->newFromBuilder([
            'id' => $payload['id'],
            'code' => $payload['code'],
            'name' => $payload['name'],
            'direction' => $direction->value,
            'is_active' => true,
            'is_default' => $payload['is_default'],
        ]);

        $this->hydratedLanguages[$languageId] = [
            'payload' => $payload,
            'model' => $language,
        ];

        return $language;
    }

    /**
     * Attach lazily hydrated Language models onto an already-loaded translations collection.
     *
     * @param  iterable<int, Model>  $translations
     * @param  array<int, LanguagePayload>  $activePayloadsById
     */
    private function attachLanguagesToTranslations(iterable $translations, array $activePayloadsById): void
    {
        foreach ($translations as $translation) {
            $languageId = (int) $translation->getAttribute('language_id');
            $language = $this->resolveHydratedLanguage($languageId, $activePayloadsById);

            if ($language !== null) {
                $translation->setRelation('language', $language);
            }
        }
    }

    /**
     * Attach lazily hydrated Language models onto a parent model's loaded `translations` relationship.
     *
     * @param  array<int, LanguagePayload>  $activePayloadsById
     */
    private function attachLanguagesToModelTranslations(Model $model, array $activePayloadsById): void
    {
        if (! $model->relationLoaded('translations')) {
            return;
        }

        $translations = $model->getRelation('translations');

        if (is_iterable($translations)) {
            /** @var iterable<int, Model> $translations */
            $this->attachLanguagesToTranslations($translations, $activePayloadsById);
        }
    }

    /**
     * @param  array<int, LanguagePayload>  $activePayloadsById
     * @return list<int>
     */
    private function resolveCandidateLanguageIds(
        Question $question,
        QuestionTranslation $displayedTranslation,
        array $activePayloadsById,
    ): array {
        $displayedLanguageId = $displayedTranslation->language_id;

        if ($displayedTranslation->relationLoaded('language') && $displayedTranslation->language->is_default) {
            return [$displayedLanguageId];
        }

        if ($question->relationLoaded('translations')) {
            /** @var Collection<int, QuestionTranslation> $translations */
            $translations = $question->getRelation('translations');

            foreach ($translations as $translation) {
                if ($translation->relationLoaded('language') && $translation->language->is_default) {
                    return array_values(array_unique([$displayedLanguageId, $translation->language_id]));
                }
            }
        }

        foreach ($activePayloadsById as $languageId => $payload) {
            if ($payload['is_default'] && $languageId !== $displayedLanguageId) {
                return [$displayedLanguageId, $languageId];
            }
        }

        return [$displayedLanguageId];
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
     * @param  list<string>  $columns
     */
    private function eagerApprovedTranslations(
        Relation $translationQuery,
        array $candidateLanguageIds,
        array $columns,
    ): void {
        $translationQuery
            ->select($columns)
            ->whereIn('language_id', $candidateLanguageIds)
            ->where('status', ContentStatus::Approved->value);
    }

    /**
     * Track a language ID in the cached-languages index so full invalidation works on stores without cache tags.
     */
    private function registerCachedLanguage(string $indexKey, int $languageId): void
    {
        $existing = Cache::get($indexKey);
        /** @var array<int, true> $indexed */
        $indexed = is_array($existing) ? $existing : [];

        if (isset($indexed[$languageId])) {
            return;
        }

        $indexed[$languageId] = true;
        Cache::memo()->forever($indexKey, $indexed);
    }

    /**
     * Forget either a single language cache key or every tracked language key under an index.
     */
    private function invalidateLanguageScopedCache(
        string $indexKey,
        string $keyPrefix,
        ?int $languageId,
    ): void {
        if ($languageId !== null) {
            if ($languageId > 0) {
                Cache::memo()->forget($keyPrefix.$languageId);
            }

            return;
        }

        $tracked = Cache::get($indexKey);

        if (is_array($tracked)) {
            foreach (array_keys($tracked) as $cachedLanguageId) {
                if (is_int($cachedLanguageId) || is_numeric($cachedLanguageId)) {
                    Cache::memo()->forget($keyPrefix.(int) $cachedLanguageId);
                }
            }
        }

        foreach ($this->availableLanguageProvider->getAvailableLanguages() as $language) {
            Cache::memo()->forget($keyPrefix.$language['id']);
        }

        Cache::memo()->forget($indexKey);
    }
}
