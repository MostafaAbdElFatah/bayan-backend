<?php

declare(strict_types=1);

namespace App\Features\Versioning\Services;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Cohesive read service supplying a contributor's own questions, answers, and version proposals
 * with attached reviewer VersionComment feedback for both `/api/v1/me/submissions` and `/my/submissions`.
 *
 * @phpstan-type ReviewerSummary array{id: int, name: string}
 * @phpstan-type FeedbackItem array{id: int, comment_type: string, body: string, author_name: string|null, created_at: string|null}
 * @phpstan-type SubmittedQuestionItem array{
 *     id: int,
 *     status: string,
 *     title: string|null,
 *     language_code: string|null,
 *     created_at: string|null,
 *     reviewed_at: string|null,
 *     reviewer: ReviewerSummary|null,
 *     feedback: list<FeedbackItem>,
 * }
 * @phpstan-type SubmittedAnswerItem array{
 *     id: int,
 *     question_id: int,
 *     question_title: string|null,
 *     status: string,
 *     short_answer: string|null,
 *     language_code: string|null,
 *     methodology_steps_count: int,
 *     can_delete: bool,
 *     created_at: string|null,
 *     reviewed_at: string|null,
 *     reviewer: ReviewerSummary|null,
 *     feedback: list<FeedbackItem>,
 * }
 * @phpstan-type SubmittedVersionItem array{
 *     id: int,
 *     versionable_type: string,
 *     versionable_id: int,
 *     version_number: int,
 *     status: string,
 *     created_at: string|null,
 *     reviewed_at: string|null,
 *     reviewer: ReviewerSummary|null,
 *     comments: list<FeedbackItem>,
 * }
 */
final class ContributorSubmissionsService
{
    private const int LIMIT = 50;

    /**
     * Load the authenticated user's latest questions, answers, and version proposals with reviewer feedback.
     *
     * @return array{
     *     questions: list<SubmittedQuestionItem>,
     *     answers: list<SubmittedAnswerItem>,
     *     versions: list<SubmittedVersionItem>,
     * }
     */
    public function forUser(User $user, ?int $activeLanguageId = null): array
    {
        $questions = Question::query()
            ->where('user_id', $user->id)
            ->with(['translations.language', 'reviewer:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        $answers = Answer::query()
            ->where('user_id', $user->id)
            ->with(['translations.language', 'question.translations', 'reviewer:id,name'])
            ->withCount('methodologySteps')
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        $versions = Version::query()
            ->where('submitted_by', $user->id)
            ->with(['reviewer:id,name', 'comments.author:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        /** @var list<int> $questionIds */
        $questionIds = array_values(array_map(
            static fn (Question $question): int => $question->id,
            $questions->all(),
        ));
        /** @var list<int> $answerIds */
        $answerIds = array_values(array_map(
            static fn (Answer $answer): int => $answer->id,
            $answers->all(),
        ));

        $questionFeedback = $this->loadFeedbackByEntity('question', $questionIds);
        $answerFeedback = $this->loadFeedbackByEntity('answer', $answerIds);

        return [
            'questions' => $this->mapQuestions($questions, $activeLanguageId, $questionFeedback),
            'answers' => $this->mapAnswers($user, $answers, $activeLanguageId, $answerFeedback),
            'versions' => $this->mapVersions($versions),
        ];
    }

    /**
     * @param  EloquentCollection<int, Question>  $questions
     * @param  array<int, list<FeedbackItem>>  $feedbackByQuestionId
     * @return list<SubmittedQuestionItem>
     */
    private function mapQuestions(
        EloquentCollection $questions,
        ?int $activeLanguageId,
        array $feedbackByQuestionId,
    ): array {
        $items = [];

        foreach ($questions as $question) {
            $translation = $this->pickTranslation($question, $activeLanguageId);
            $questionTranslation = $translation instanceof QuestionTranslation ? $translation : null;
            $reviewer = $question->relationLoaded('reviewer') ? $question->reviewer : null;

            $items[] = [
                'id' => $question->id,
                'status' => $question->status->wireValue(),
                'title' => $questionTranslation?->title,
                'language_code' => $questionTranslation !== null && $questionTranslation->relationLoaded('language')
                    ? $questionTranslation->language->code
                    : null,
                'created_at' => $question->created_at?->toIso8601ZuluString(),
                'reviewed_at' => $question->reviewed_at?->toIso8601ZuluString(),
                'reviewer' => $reviewer instanceof User ? [
                    'id' => $reviewer->id,
                    'name' => $reviewer->name,
                ] : null,
                'feedback' => $feedbackByQuestionId[$question->id] ?? [],
            ];
        }

        return $items;
    }

    /**
     * @param  EloquentCollection<int, Answer>  $answers
     * @param  array<int, list<FeedbackItem>>  $feedbackByAnswerId
     * @return list<SubmittedAnswerItem>
     */
    private function mapAnswers(
        User $user,
        EloquentCollection $answers,
        ?int $activeLanguageId,
        array $feedbackByAnswerId,
    ): array {
        $items = [];

        foreach ($answers as $answer) {
            $translation = $this->pickTranslation($answer, $activeLanguageId);
            $answerTranslation = $translation instanceof AnswerTranslation ? $translation : null;
            $question = $answer->relationLoaded('question') ? $answer->question : null;
            $questionTranslation = $question instanceof Question
                ? $this->pickTranslation($question, $activeLanguageId)
                : null;
            $resolvedQuestionTranslation = $questionTranslation instanceof QuestionTranslation
                ? $questionTranslation
                : null;
            $reviewer = $answer->relationLoaded('reviewer') ? $answer->reviewer : null;
            $stepsCount = $answer->getAttribute('methodology_steps_count');

            $items[] = [
                'id' => $answer->id,
                'question_id' => $answer->question_id,
                'question_title' => $resolvedQuestionTranslation?->title,
                'status' => $answer->status->wireValue(),
                'short_answer' => $answerTranslation?->short_answer,
                'language_code' => $answerTranslation !== null && $answerTranslation->relationLoaded('language')
                    ? $answerTranslation->language->code
                    : null,
                'methodology_steps_count' => is_numeric($stepsCount) ? (int) $stepsCount : 0,
                'can_delete' => Gate::forUser($user)->allows('delete', $answer),
                'created_at' => $answer->created_at?->toIso8601ZuluString(),
                'reviewed_at' => $answer->reviewed_at?->toIso8601ZuluString(),
                'reviewer' => $reviewer instanceof User ? [
                    'id' => $reviewer->id,
                    'name' => $reviewer->name,
                ] : null,
                'feedback' => $feedbackByAnswerId[$answer->id] ?? [],
            ];
        }

        return $items;
    }

    /**
     * @param  EloquentCollection<int, Version>  $versions
     * @return list<SubmittedVersionItem>
     */
    private function mapVersions(EloquentCollection $versions): array
    {
        $items = [];

        foreach ($versions as $version) {
            $reviewer = $version->relationLoaded('reviewer') ? $version->reviewer : null;
            /** @var EloquentCollection<int, VersionComment> $comments */
            $comments = $version->relationLoaded('comments')
                ? $version->getRelation('comments')
                : new EloquentCollection;

            $items[] = [
                'id' => $version->id,
                'versionable_type' => $version->versionable_type,
                'versionable_id' => $version->versionable_id,
                'version_number' => $version->version_number,
                'status' => $version->status->wireValue(),
                'created_at' => $version->created_at->toIso8601ZuluString(),
                'reviewed_at' => $version->reviewed_at?->toIso8601ZuluString(),
                'reviewer' => $reviewer instanceof User ? [
                    'id' => $reviewer->id,
                    'name' => $reviewer->name,
                ] : null,
                'comments' => $this->mapComments($comments),
            ];
        }

        return $items;
    }

    /**
     * Batch-load all VersionComments attached to the latest versions of the specified entities.
     *
     * @param  list<int>  $entityIds
     * @return array<int, list<FeedbackItem>>
     */
    private function loadFeedbackByEntity(string $morphType, array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }

        $versions = Version::query()
            ->where('versionable_type', $morphType)
            ->whereIn('versionable_id', $entityIds)
            ->with(['comments.author:id,name'])
            ->orderByDesc('version_number')
            ->get();

        /** @var array<int, list<FeedbackItem>> $feedbackByEntity */
        $feedbackByEntity = [];

        foreach ($versions as $version) {
            /** @var EloquentCollection<int, VersionComment> $comments */
            $comments = $version->getRelation('comments');

            if ($comments->isEmpty()) {
                continue;
            }

            $mapped = $this->mapComments($comments);
            $entityId = $version->versionable_id;

            $feedbackByEntity[$entityId] = [
                ...($feedbackByEntity[$entityId] ?? []),
                ...$mapped,
            ];
        }

        return $feedbackByEntity;
    }

    /**
     * @param  EloquentCollection<int, VersionComment>  $comments
     * @return list<FeedbackItem>
     */
    private function mapComments(EloquentCollection $comments): array
    {
        $items = [];

        foreach ($comments as $comment) {
            $author = $comment->relationLoaded('author') ? $comment->author : null;

            $items[] = [
                'id' => $comment->id,
                'comment_type' => $comment->comment_type->wireValue(),
                'body' => $comment->body,
                'author_name' => $author instanceof User ? $author->name : null,
                'created_at' => $comment->created_at?->toIso8601ZuluString(),
            ];
        }

        return $items;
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
