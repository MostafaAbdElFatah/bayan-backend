<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Languages\Models\Language;
use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Resources\QuestionDetailResource;
use App\Features\Questions\Resources\QuestionSummaryResource;
use App\Features\Questions\Services\SearchKnowledgeBaseService;
use App\Shared\Enums\ContentStatus;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestionController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly SearchKnowledgeBaseService $searchKnowledgeBaseService,
    ) {}

    /**
     * Browse paginated published questions strictly having an approved translation in the active language.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;
        $requestFilters = SearchFilterData::fromRequest(
            $request,
            $activeLanguageId ?? 0,
            $this->paginationResolver,
        );

        $browseFilters = new SearchFilterData(
            q: null,
            languageId: $requestFilters->languageId,
            categorySlug: $requestFilters->categorySlug,
            tagSlug: $requestFilters->tagSlug,
            sort: $requestFilters->sort,
            perPage: $requestFilters->perPage,
        );

        $questions = $this->searchKnowledgeBaseService->search($browseFilters);

        return QuestionSummaryResource::collectionForLanguage($questions, $activeLanguageId)
            ->additional([
                'meta' => [
                    'active_language' => $activeLanguage !== null ? [
                        'code' => $activeLanguage['code'],
                        'direction' => $activeLanguage['direction'],
                        'is_default' => $activeLanguage['is_default'],
                    ] : null,
                ],
            ]);
    }

    /**
     * Display a published question with approved answers, ordered steps, related questions, comments, and Q3 fallback.
     */
    public function show(Request $request, Question $question): QuestionDetailResource
    {
        abort_if($question->trashed() || $question->status !== ContentStatus::Approved, 404);

        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;

        $this->loadPublishedTranslations($question);

        $displayedTranslation = $this->resolveDisplayedTranslation($question, $activeLanguageId);
        abort_if($displayedTranslation === null, 404);

        $this->loadPublishedDetailRelations($question, $displayedTranslation);

        return (new QuestionDetailResource($question))
            ->withActiveLanguagePayload($activeLanguage);
    }

    private function loadPublishedTranslations(Question $question): void
    {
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
    }

    private function resolveDisplayedTranslation(Question $question, ?int $activeLanguageId): ?QuestionTranslation
    {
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

    private function loadPublishedDetailRelations(Question $question, QuestionTranslation $displayedTranslation): void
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
            'relatedQuestions' => $constrainRelatedQuestions,
            'inverseRelatedQuestions' => $constrainRelatedQuestions,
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
            'comments' => static function (HasMany $commentQuery): void {
                $commentQuery
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->with('author:id,name');
            },
        ]);
    }

    /**
     * Determine the ordered language IDs (displayed language + active default fallback) using indexed integer filters.
     *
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
