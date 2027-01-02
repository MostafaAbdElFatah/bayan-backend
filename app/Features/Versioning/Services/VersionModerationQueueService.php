<?php

declare(strict_types=1);

namespace App\Features\Versioning\Services;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator as ConcreteLengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Cohesive read service supplying permission-scoped moderation queue listings for both
 * `/api/v1/admin/moderation/versions` and the Inertia `/admin/moderation` dashboard.
 *
 * @phpstan-type ModerationScopeSummary array{
 *     canReviewContent: bool,
 *     canReviewTranslations: bool,
 *     canModerateQuestions: bool,
 *     canModerateAnswers: bool,
 * }
 * @phpstan-type PendingQuestionQueueItem array{
 *     id: int,
 *     title: string|null,
 *     language_code: string|null,
 *     author_name: string|null,
 *     created_at: string|null,
 * }
 * @phpstan-type PendingAnswerQueueItem array{
 *     id: int,
 *     question_id: int,
 *     question_title: string|null,
 *     short_answer: string|null,
 *     methodology_steps_count: int,
 *     author_name: string|null,
 *     created_at: string|null,
 * }
 */
final class VersionModerationQueueService
{
    private const int INITIAL_SUBMISSIONS_LIMIT = 30;

    /**
     * Resolve the actor's effective moderation capabilities across content versions, translations, questions, and answers.
     *
     * @return ModerationScopeSummary
     */
    public function resolveScope(User $actor): array
    {
        return [
            'canReviewContent' => Gate::forUser($actor)->allows('review', [Version::class, 'question']),
            'canReviewTranslations' => Gate::forUser($actor)->allows('review', [Version::class, 'question_translation']),
            'canModerateQuestions' => Gate::forUser($actor)->allows('moderate', Question::class),
            'canModerateAnswers' => Gate::forUser($actor)->allows('moderate', Answer::class),
        ];
    }

    /**
     * List the versionable morph aliases the actor is permitted to moderate.
     *
     * @return list<string>
     */
    public function allowedVersionableTypes(User $actor): array
    {
        $scope = $this->resolveScope($actor);

        if ($scope['canReviewContent']) {
            return VersionSnapshotSchema::supportedTypes();
        }

        if ($scope['canReviewTranslations']) {
            return VersionSnapshotSchema::TRANSLATION_TYPES;
        }

        return [];
    }

    /**
     * Resolve an optional `language` (code or ID) or `language_id` query filter to a Language ID.
     *
     * Returns:
     * - `null` when no language filter was provided,
     * - `-1` when a non-empty filter was provided that matches no active platform language,
     * - a positive integer `languages.id` when matched.
     */
    public function resolveFilterLanguageId(?string $languageFilter = null, ?string $languageIdFilter = null): ?int
    {
        $candidate = $languageFilter !== null && trim($languageFilter) !== ''
            ? trim($languageFilter)
            : ($languageIdFilter !== null && trim($languageIdFilter) !== '' ? trim($languageIdFilter) : null);

        if ($candidate === null) {
            return null;
        }

        if (ctype_digit($candidate)) {
            $id = (int) $candidate;
            $matchedId = Language::query()
                ->whereKey($id)
                ->where('is_active', true)
                ->value('id');

            return is_numeric($matchedId) ? (int) $matchedId : -1;
        }

        $matchedId = Language::query()
            ->where('code', strtolower($candidate))
            ->where('is_active', true)
            ->value('id');

        return is_numeric($matchedId) ? (int) $matchedId : -1;
    }

    /**
     * Paginate moderation queue `Version` records strictly scoped to the actor's `review` permissions.
     *
     * @return LengthAwarePaginator<int, Version>
     */
    public function paginateScopedVersions(
        User $actor,
        int $perPage,
        ?string $statusFilter = null,
        ?string $versionableTypeFilter = null,
        ?int $filterLanguageId = null,
    ): LengthAwarePaginator {
        $allowedMorphTypes = $this->allowedVersionableTypes($actor);

        if ($allowedMorphTypes === []) {
            return new ConcreteLengthAwarePaginator([], 0, $perPage, 1);
        }

        if ($versionableTypeFilter !== null && $versionableTypeFilter !== '') {
            $allowedMorphTypes = in_array($versionableTypeFilter, $allowedMorphTypes, true)
                ? [$versionableTypeFilter]
                : [];
        }

        if ($allowedMorphTypes === [] || ($filterLanguageId !== null && $filterLanguageId < 1)) {
            return new ConcreteLengthAwarePaginator([], 0, $perPage, 1);
        }

        $resolvedStatus = $statusFilter !== null && $statusFilter !== ''
            ? (VersionStatus::tryFromMixed($statusFilter) ?? VersionStatus::Pending)
            : VersionStatus::Pending;

        $query = Version::query()
            ->whereIn('versionable_type', $allowedMorphTypes)
            ->where('status', $resolvedStatus->value);

        if ($filterLanguageId !== null) {
            $this->applyVersionLanguageFilter($query, $allowedMorphTypes, $filterLanguageId);
        }

        return $query
            ->with([
                'submitter:id,name',
                'reviewer:id,name',
                'comments' => static function (HasMany $commentQuery): void {
                    $commentQuery
                        ->orderBy('created_at')
                        ->orderBy('id')
                        ->with('author:id,name');
                },
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Load pending initial `Question` submissions when the actor holds `questions.moderate`.
     *
     * @return list<PendingQuestionQueueItem>
     */
    public function listPendingQuestions(
        User $actor,
        ?int $activeLanguageId = null,
        ?int $filterLanguageId = null,
    ): array {
        if (! Gate::forUser($actor)->allows('moderate', Question::class)) {
            return [];
        }

        if ($filterLanguageId !== null && $filterLanguageId < 1) {
            return [];
        }

        $query = Question::query()
            ->where('status', ContentStatus::Pending->value);

        if ($filterLanguageId !== null) {
            $query->whereHas(
                'translations',
                static fn (Builder $translationQuery): Builder => $translationQuery->where('language_id', $filterLanguageId),
            );
        }

        /** @var EloquentCollection<int, Question> $questions */
        $questions = $query
            ->with(['author:id,name', 'translations.language'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::INITIAL_SUBMISSIONS_LIMIT)
            ->get();

        $items = [];

        foreach ($questions as $question) {
            $translation = $this->pickTranslation($question, $filterLanguageId ?? $activeLanguageId);
            $questionTranslation = $translation instanceof QuestionTranslation ? $translation : null;
            $author = $question->relationLoaded('author') ? $question->getRelation('author') : null;

            $items[] = [
                'id' => $question->id,
                'title' => $questionTranslation?->title,
                'language_code' => $questionTranslation !== null && $questionTranslation->relationLoaded('language')
                    ? $questionTranslation->language->code
                    : null,
                'author_name' => $author instanceof User ? $author->name : null,
                'created_at' => $question->created_at?->toIso8601ZuluString(),
            ];
        }

        return $items;
    }

    /**
     * Load pending initial `Answer` submissions when the actor holds `answers.moderate`.
     *
     * @return list<PendingAnswerQueueItem>
     */
    public function listPendingAnswers(
        User $actor,
        ?int $activeLanguageId = null,
        ?int $filterLanguageId = null,
    ): array {
        if (! Gate::forUser($actor)->allows('moderate', Answer::class)) {
            return [];
        }

        if ($filterLanguageId !== null && $filterLanguageId < 1) {
            return [];
        }

        $query = Answer::query()
            ->where('status', ContentStatus::Pending->value);

        if ($filterLanguageId !== null) {
            $query->whereHas(
                'translations',
                static fn (Builder $translationQuery): Builder => $translationQuery->where('language_id', $filterLanguageId),
            );
        }

        /** @var EloquentCollection<int, Answer> $answers */
        $answers = $query
            ->with(['author:id,name', 'translations', 'question.translations'])
            ->withCount('methodologySteps')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::INITIAL_SUBMISSIONS_LIMIT)
            ->get();

        $items = [];

        foreach ($answers as $answer) {
            $translation = $this->pickTranslation($answer, $filterLanguageId ?? $activeLanguageId);
            $answerTranslation = $translation instanceof AnswerTranslation ? $translation : null;
            $question = $answer->relationLoaded('question') ? $answer->getRelation('question') : null;
            $questionTranslation = $question instanceof Question
                ? $this->pickTranslation($question, $filterLanguageId ?? $activeLanguageId)
                : null;
            $resolvedQuestionTranslation = $questionTranslation instanceof QuestionTranslation
                ? $questionTranslation
                : null;
            $author = $answer->relationLoaded('author') ? $answer->getRelation('author') : null;
            $stepsCount = $answer->getAttribute('methodology_steps_count');

            $items[] = [
                'id' => $answer->id,
                'question_id' => $answer->question_id,
                'question_title' => $resolvedQuestionTranslation?->title,
                'short_answer' => $answerTranslation?->short_answer,
                'methodology_steps_count' => is_numeric($stepsCount) ? (int) $stepsCount : 0,
                'author_name' => $author instanceof User ? $author->name : null,
                'created_at' => $answer->created_at?->toIso8601ZuluString(),
            ];
        }

        return $items;
    }

    /**
     * Constrain a `Version` query to versions targeting entities or translations in `$languageId`.
     *
     * @param  Builder<Version>  $query
     * @param  list<string>  $allowedMorphTypes
     */
    private function applyVersionLanguageFilter(
        Builder $query,
        array $allowedMorphTypes,
        int $languageId,
    ): void {
        $tableMap = [
            'question_translation' => ['table' => 'question_translations', 'column' => 'id'],
            'answer_translation' => ['table' => 'answer_translations', 'column' => 'id'],
            'methodology_step_translation' => ['table' => 'response_methodology_step_translations', 'column' => 'id'],
            'category_translation' => ['table' => 'category_translations', 'column' => 'id'],
            'tag_translation' => ['table' => 'tag_translations', 'column' => 'id'],
            'question' => ['table' => 'question_translations', 'column' => 'question_id'],
            'answer' => ['table' => 'answer_translations', 'column' => 'answer_id'],
            'methodology_step' => ['table' => 'response_methodology_step_translations', 'column' => 'step_id'],
        ];

        $query->where(static function (Builder $languageGroup) use ($allowedMorphTypes, $languageId, $tableMap): void {
            $appliedAny = false;

            foreach ($allowedMorphTypes as $morphType) {
                if ($morphType === 'comment') {
                    $languageGroup->orWhere(static function (Builder $branch) use ($languageId): void {
                        $branch->where('versionable_type', 'comment')
                            ->whereIn(
                                'versionable_id',
                                DB::table('comments')
                                    ->join('question_translations', 'question_translations.question_id', '=', 'comments.question_id')
                                    ->where('question_translations.language_id', $languageId)
                                    ->select('comments.id'),
                            );
                    });
                    $appliedAny = true;

                    continue;
                }

                if (! isset($tableMap[$morphType])) {
                    continue;
                }

                $definition = $tableMap[$morphType];
                $languageGroup->orWhere(static function (Builder $branch) use ($morphType, $definition, $languageId): void {
                    $branch->where('versionable_type', $morphType)
                        ->whereIn(
                            'versionable_id',
                            DB::table($definition['table'])
                                ->where('language_id', $languageId)
                                ->select($definition['column']),
                        );
                });
                $appliedAny = true;
            }

            if (! $appliedAny) {
                $languageGroup->whereRaw('1 = 0');
            }
        });
    }

    private function pickTranslation(Model $model, ?int $activeLanguageId): ?Model
    {
        if (! $model->relationLoaded('translations')) {
            return null;
        }

        $translations = $model->getRelation('translations');

        if (! is_iterable($translations)) {
            return null;
        }

        $first = null;

        foreach ($translations as $translation) {
            if (! $translation instanceof Model) {
                continue;
            }

            if ($first === null) {
                $first = $translation;
            }

            if ($activeLanguageId !== null && (int) $translation->getAttribute('language_id') === $activeLanguageId) {
                return $translation;
            }
        }

        return $first;
    }
}
