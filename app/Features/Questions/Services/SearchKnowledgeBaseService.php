<?php

declare(strict_types=1);

namespace App\Features\Questions\Services;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Languages\Models\Language;
use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use App\Shared\Localization\AvailableLanguageProvider;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * 4-vector multilingual knowledge-base search service.
 *
 * Searches strictly approved content in the active language across:
 * 1. question_translations (title, body)
 * 2. answer_translations (short_answer, detailed_answer) on non-deleted approved answers
 * 3. tag_translations (name)
 * 4. category_translations (name, description)
 *
 * Uses PostgreSQL GIN full-text expressions on `pgsql` and case-insensitive
 * LIKE parity queries on SQLite for fast local test execution.
 */
final class SearchKnowledgeBaseService
{
    private const string VECTOR_QUESTION = 'question';

    private const string VECTOR_ANSWER = 'answer';

    private const string VECTOR_TAG = 'tag';

    private const string VECTOR_CATEGORY = 'category';

    public function __construct(
        private readonly AvailableLanguageProvider $availableLanguageProvider,
    ) {}

    /**
     * Execute a paginated, strictly approved active-language search.
     *
     * @return LengthAwarePaginator<int, Question>
     */
    public function search(SearchFilterData $filters): LengthAwarePaginator
    {
        $languageId = $filters->languageId;
        $isPostgres = DB::connection()->getDriverName() === 'pgsql';
        $questionMorphAlias = (new Question)->getMorphClass();

        $query = Question::query()
            ->select([
                'questions.id',
                'questions.user_id',
                'questions.status',
                'questions.created_at',
            ])
            ->join('question_translations', static function (JoinClause $join) use ($languageId): void {
                $join->on('question_translations.question_id', '=', 'questions.id')
                    ->where('question_translations.language_id', '=', $languageId)
                    ->where('question_translations.status', '=', ContentStatus::Approved->value);
            })
            ->where('questions.status', ContentStatus::Approved->value)
            ->with([
                'author:id,name',
                'translations' => static function (HasMany $translationQuery) use ($languageId): void {
                    $translationQuery
                        ->select([
                            'id',
                            'question_id',
                            'language_id',
                            'title',
                            'body',
                            'status',
                            'reviewed_at',
                        ])
                        ->where('language_id', $languageId)
                        ->where('status', ContentStatus::Approved->value);
                },
            ]);

        if ($filters->categorySlug !== null) {
            $categorySlug = $filters->categorySlug;

            $query->whereExists(static function (QueryBuilder $subquery) use (
                $categorySlug,
                $languageId,
                $questionMorphAlias,
            ): void {
                $subquery->selectRaw('1')
                    ->from('categorizables')
                    ->join('categories', 'categories.id', '=', 'categorizables.category_id')
                    ->join('category_translations', 'category_translations.category_id', '=', 'categories.id')
                    ->where('categorizables.categorizable_type', $questionMorphAlias)
                    ->whereColumn('categorizables.categorizable_id', 'questions.id')
                    ->where('categories.slug', $categorySlug)
                    ->where('categories.type', CategoryType::Question->value)
                    ->where('category_translations.language_id', $languageId)
                    ->where('category_translations.status', ContentStatus::Approved->value);
            });
        }

        if ($filters->tagSlug !== null) {
            $tagSlug = $filters->tagSlug;

            $query->whereExists(static function (QueryBuilder $subquery) use ($tagSlug, $languageId): void {
                $subquery->selectRaw('1')
                    ->from('question_tags')
                    ->join('tags', 'tags.id', '=', 'question_tags.tag_id')
                    ->join('tag_translations', 'tag_translations.tag_id', '=', 'tags.id')
                    ->whereColumn('question_tags.question_id', 'questions.id')
                    ->where('tags.slug', $tagSlug)
                    ->where('tag_translations.language_id', $languageId)
                    ->where('tag_translations.status', ContentStatus::Approved->value);
            });
        }

        $hasSearchTerm = $filters->hasQuery();

        if ($hasSearchTerm && $filters->q !== null) {
            $searchTerm = $filters->q;
            [$questionVectorSql, $questionVectorBinding] = $this->buildJoinedQuestionVectorPredicate(
                $searchTerm,
                $isPostgres,
            );

            $query->selectRaw(
                "CASE WHEN {$questionVectorSql} THEN 1 ELSE 0 END AS matched_".self::VECTOR_QUESTION,
                [$questionVectorBinding],
            );

            [$rankSql, $rankBindings] = $this->buildQuestionRelevanceRankExpression(
                $searchTerm,
                $isPostgres,
            );
            $query->selectRaw("{$rankSql} AS search_rank", $rankBindings);

            $relatedVectorSubqueries = [
                self::VECTOR_ANSWER => $this->buildAnswerVectorSubquery($searchTerm, $languageId, $isPostgres),
                self::VECTOR_TAG => $this->buildTagVectorSubquery($searchTerm, $languageId, $isPostgres),
                self::VECTOR_CATEGORY => $this->buildCategoryVectorSubquery(
                    $searchTerm,
                    $languageId,
                    $isPostgres,
                    $questionMorphAlias,
                ),
            ];

            foreach ($relatedVectorSubqueries as $vector => $subquery) {
                $flagSubquery = (clone $subquery)->select(
                    DB::raw('CASE WHEN COUNT(*) > 0 THEN 1 ELSE 0 END'),
                );
                $query->selectSub($flagSubquery, "matched_{$vector}");
            }

            $query->where(static function (Builder $outerQuery) use (
                $questionVectorSql,
                $questionVectorBinding,
                $relatedVectorSubqueries,
            ): void {
                $outerQuery->whereRaw($questionVectorSql, [$questionVectorBinding]);

                foreach ($relatedVectorSubqueries as $subquery) {
                    $outerQuery->orWhereExists(clone $subquery);
                }
            });
        }

        $sortDirection = $filters->sort === SearchFilterData::SORT_OLDEST ? 'asc' : 'desc';

        if ($hasSearchTerm) {
            $query
                ->orderByDesc('matched_'.self::VECTOR_QUESTION)
                ->orderByDesc('search_rank')
                ->orderByDesc('matched_'.self::VECTOR_ANSWER)
                ->orderByDesc('matched_'.self::VECTOR_TAG)
                ->orderByDesc('matched_'.self::VECTOR_CATEGORY);
        }

        $paginator = $query
            ->orderBy('questions.created_at', $sortDirection)
            ->orderBy('questions.id', $sortDirection)
            ->paginate($filters->perPage);

        $languageModel = $paginator->isEmpty() ? null : $this->resolveLanguageModel($languageId);

        foreach ($paginator->getCollection() as $question) {
            if ($languageModel !== null && $question->relationLoaded('translations')) {
                /** @var Collection<int, QuestionTranslation> $translations */
                $translations = $question->getRelation('translations');

                foreach ($translations as $translation) {
                    $translation->setRelation('language', $languageModel);
                }
            }

            if ($hasSearchTerm) {
                $question->setAttribute('matched_vectors', $this->extractMatchedVectors($question));
            }
        }

        return $paginator;
    }

    /**
     * Build the SQL predicate and scalar binding for Vector 1 directly against the joined question_translations row.
     *
     * @return array{0: literal-string, 1: string}
     */
    private function buildJoinedQuestionVectorPredicate(string $term, bool $isPostgres): array
    {
        if ($isPostgres) {
            return [
                "to_tsvector('simple', coalesce(question_translations.title, '') || ' ' || coalesce(question_translations.body, '')) @@ plainto_tsquery('simple', ?)",
                $term,
            ];
        }

        return [
            "LOWER(coalesce(question_translations.title, '') || ' ' || coalesce(question_translations.body, '')) LIKE ? ESCAPE '\\'",
            $this->toLikePattern($term),
        ];
    }

    /**
     * Build the driver-specific relevance rank expression for matched question title/body content.
     *
     * @return array{0: literal-string, 1: list<string>}
     */
    private function buildQuestionRelevanceRankExpression(string $term, bool $isPostgres): array
    {
        if ($isPostgres) {
            return [
                "ts_rank(setweight(to_tsvector('simple', coalesce(question_translations.title, '')), 'A') || setweight(to_tsvector('simple', coalesce(question_translations.body, '')), 'B'), plainto_tsquery('simple', ?))",
                [$term],
            ];
        }

        $likePattern = $this->toLikePattern($term);

        return [
            "CASE WHEN LOWER(coalesce(question_translations.title, '')) LIKE ? ESCAPE '\\' THEN 2 WHEN LOWER(coalesce(question_translations.body, '')) LIKE ? ESCAPE '\\' THEN 1 ELSE 0 END",
            [$likePattern, $likePattern],
        ];
    }

    /**
     * Build the correlated subquery for Vector 2: approved, non-deleted answer translations.
     */
    private function buildAnswerVectorSubquery(string $term, int $languageId, bool $isPostgres): QueryBuilder
    {
        $subquery = DB::table('answers')
            ->selectRaw('1')
            ->join('answer_translations', 'answer_translations.answer_id', '=', 'answers.id')
            ->whereColumn('answers.question_id', 'questions.id')
            ->whereNull('answers.deleted_at')
            ->where('answers.status', ContentStatus::Approved->value)
            ->where('answer_translations.language_id', $languageId)
            ->where('answer_translations.status', ContentStatus::Approved->value);

        if ($isPostgres) {
            return $subquery->whereRaw(
                "to_tsvector('simple', coalesce(answer_translations.short_answer, '') || ' ' || coalesce(answer_translations.detailed_answer, '')) @@ plainto_tsquery('simple', ?)",
                [$term],
            );
        }

        return $subquery->whereRaw(
            "LOWER(coalesce(answer_translations.short_answer, '') || ' ' || coalesce(answer_translations.detailed_answer, '')) LIKE ? ESCAPE '\\'",
            [$this->toLikePattern($term)],
        );
    }

    /**
     * Build the correlated subquery for Vector 3: approved tag translations.
     */
    private function buildTagVectorSubquery(string $term, int $languageId, bool $isPostgres): QueryBuilder
    {
        $subquery = DB::table('question_tags')
            ->selectRaw('1')
            ->join('tag_translations', 'tag_translations.tag_id', '=', 'question_tags.tag_id')
            ->whereColumn('question_tags.question_id', 'questions.id')
            ->where('tag_translations.language_id', $languageId)
            ->where('tag_translations.status', ContentStatus::Approved->value);

        if ($isPostgres) {
            return $subquery->whereRaw(
                "to_tsvector('simple', coalesce(tag_translations.name, '')) @@ plainto_tsquery('simple', ?)",
                [$term],
            );
        }

        return $subquery->whereRaw(
            "LOWER(coalesce(tag_translations.name, '')) LIKE ? ESCAPE '\\'",
            [$this->toLikePattern($term)],
        );
    }

    /**
     * Build the correlated subquery for Vector 4: approved category translations.
     */
    private function buildCategoryVectorSubquery(
        string $term,
        int $languageId,
        bool $isPostgres,
        string $questionMorphAlias,
    ): QueryBuilder {
        $subquery = DB::table('categorizables')
            ->selectRaw('1')
            ->join('category_translations', 'category_translations.category_id', '=', 'categorizables.category_id')
            ->where('categorizables.categorizable_type', $questionMorphAlias)
            ->whereColumn('categorizables.categorizable_id', 'questions.id')
            ->where('category_translations.language_id', $languageId)
            ->where('category_translations.status', ContentStatus::Approved->value);

        if ($isPostgres) {
            return $subquery->whereRaw(
                "to_tsvector('simple', coalesce(category_translations.name, '') || ' ' || coalesce(category_translations.description, '')) @@ plainto_tsquery('simple', ?)",
                [$term],
            );
        }

        return $subquery->whereRaw(
            "LOWER(coalesce(category_translations.name, '') || ' ' || coalesce(category_translations.description, '')) LIKE ? ESCAPE '\\'",
            [$this->toLikePattern($term)],
        );
    }

    /**
     * Resolve the active Language model from memoized cache without hitting the languages table.
     */
    private function resolveLanguageModel(int $languageId): ?Language
    {
        if ($languageId < 1) {
            return null;
        }

        foreach ($this->availableLanguageProvider->getAvailableLanguages() as $payload) {
            if ($payload['id'] !== $languageId) {
                continue;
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

            return $language;
        }

        return Language::query()->find($languageId, ['id', 'code', 'name', 'direction', 'is_default']);
    }

    /**
     * Convert a raw search term into a lowercased, wildcard-escaped SQL LIKE pattern.
     */
    private function toLikePattern(string $term): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term));

        return '%'.$escaped.'%';
    }

    /**
     * Extract ordered matched vector names from hydrated scalar subquery attributes.
     *
     * @return list<string>
     */
    private function extractMatchedVectors(Question $question): array
    {
        $vectors = [];

        foreach ([
            self::VECTOR_QUESTION,
            self::VECTOR_ANSWER,
            self::VECTOR_TAG,
            self::VECTOR_CATEGORY,
        ] as $vector) {
            if ((int) $question->getAttribute("matched_{$vector}") === 1) {
                $vectors[] = $vector;
            }
        }

        return $vectors;
    }
}
