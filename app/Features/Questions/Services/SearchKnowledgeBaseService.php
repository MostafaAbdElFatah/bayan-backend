<?php

declare(strict_types=1);

namespace App\Features\Questions\Services;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Shared\Enums\ContentStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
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

    /**
     * Execute a paginated, strictly approved active-language search.
     *
     * @return LengthAwarePaginator<int, Question>
     */
    public function search(SearchFilterData $filters): LengthAwarePaginator
    {
        $languageId = $filters->languageId;
        $isPostgres = DB::connection()->getDriverName() === 'pgsql';

        $query = Question::query()
            ->select('questions.*')
            ->where('questions.status', ContentStatus::Approved->value)
            ->whereHas(
                'translations',
                static fn (Builder $translationQuery): Builder => $translationQuery
                    ->where('language_id', $languageId)
                    ->where('status', ContentStatus::Approved->value),
            )
            ->with([
                'author:id,name',
                'translations' => static function (HasMany $translationQuery) use ($languageId): void {
                    $translationQuery
                        ->where('language_id', $languageId)
                        ->where('status', ContentStatus::Approved->value)
                        ->with('language:id,code,name,direction,is_default');
                },
            ]);

        if ($filters->categorySlug !== null) {
            $categorySlug = $filters->categorySlug;

            $query->whereHas(
                'categories',
                static fn (Builder $categoryQuery): Builder => $categoryQuery
                    ->where('categories.slug', $categorySlug)
                    ->where('categories.type', CategoryType::Question->value)
                    ->whereHas(
                        'translations',
                        static fn (Builder $translationQuery): Builder => $translationQuery
                            ->where('language_id', $languageId)
                            ->where('status', ContentStatus::Approved->value),
                    ),
            );
        }

        if ($filters->tagSlug !== null) {
            $tagSlug = $filters->tagSlug;

            $query->whereHas(
                'tags',
                static fn (Builder $tagQuery): Builder => $tagQuery
                    ->where('tags.slug', $tagSlug)
                    ->whereHas(
                        'translations',
                        static fn (Builder $translationQuery): Builder => $translationQuery
                            ->where('language_id', $languageId)
                            ->where('status', ContentStatus::Approved->value),
                    ),
            );
        }

        $hasSearchTerm = $filters->hasQuery();

        if ($hasSearchTerm && $filters->q !== null) {
            $searchTerm = $filters->q;

            $vectorSubqueries = [
                self::VECTOR_QUESTION => $this->buildQuestionVectorSubquery($searchTerm, $languageId, $isPostgres),
                self::VECTOR_ANSWER => $this->buildAnswerVectorSubquery($searchTerm, $languageId, $isPostgres),
                self::VECTOR_TAG => $this->buildTagVectorSubquery($searchTerm, $languageId, $isPostgres),
                self::VECTOR_CATEGORY => $this->buildCategoryVectorSubquery($searchTerm, $languageId, $isPostgres),
            ];

            foreach ($vectorSubqueries as $vector => $subquery) {
                $query->selectSub((clone $subquery)->limit(1), "matched_{$vector}");
            }

            $query->where(static function (Builder $outerQuery) use ($vectorSubqueries): void {
                foreach ($vectorSubqueries as $subquery) {
                    $outerQuery->orWhereExists(clone $subquery);
                }
            });
        }

        $sortDirection = $filters->sort === SearchFilterData::SORT_OLDEST ? 'asc' : 'desc';

        $paginator = $query
            ->orderBy('questions.created_at', $sortDirection)
            ->orderBy('questions.id', $sortDirection)
            ->paginate($filters->perPage);

        if ($hasSearchTerm) {
            foreach ($paginator->getCollection() as $question) {
                $question->setAttribute('matched_vectors', $this->extractMatchedVectors($question));
            }
        }

        return $paginator;
    }

    /**
     * Build the correlated subquery for Vector 1: approved question translations.
     */
    private function buildQuestionVectorSubquery(string $term, int $languageId, bool $isPostgres): QueryBuilder
    {
        $subquery = DB::table('question_translations')
            ->selectRaw('1')
            ->whereColumn('question_translations.question_id', 'questions.id')
            ->where('question_translations.language_id', $languageId)
            ->where('question_translations.status', ContentStatus::Approved->value);

        if ($isPostgres) {
            return $subquery->whereRaw(
                "to_tsvector('simple', coalesce(question_translations.title, '') || ' ' || coalesce(question_translations.body, '')) @@ plainto_tsquery('simple', ?)",
                [$term],
            );
        }

        return $subquery->whereRaw(
            "LOWER(coalesce(question_translations.title, '') || ' ' || coalesce(question_translations.body, '')) LIKE ? ESCAPE '\\'",
            [$this->toLikePattern($term)],
        );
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
    private function buildCategoryVectorSubquery(string $term, int $languageId, bool $isPostgres): QueryBuilder
    {
        $subquery = DB::table('categorizables')
            ->selectRaw('1')
            ->join('category_translations', 'category_translations.category_id', '=', 'categorizables.category_id')
            ->where('categorizables.categorizable_type', (new Question)->getMorphClass())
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
