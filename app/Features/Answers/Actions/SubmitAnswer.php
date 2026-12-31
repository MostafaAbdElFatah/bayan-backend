<?php

declare(strict_types=1);

namespace App\Features\Answers\Actions;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

final class SubmitAnswer
{
    /**
     * Persist a pending community answer, its initial translation, category links, optional ordered
     * methodology steps (with translations), and Version #1 audit snapshots, then notify reviewers.
     *
     * Direct official publication is intentionally handled by PublishOfficialAnswer; any
     * `publish_immediately` flag supplied here is ignored.
     *
     * @param  array{
     *     language_id: int|string,
     *     short_answer: string,
     *     detailed_answer: string,
     *     category_ids?: array<int, int|string>,
     *     steps?: array<int, array{
     *         step_order: int|string,
     *         methodology_type: MethodologyType|int|string,
     *         name: string,
     *         description: string,
     *     }>|null,
     *     publish_immediately?: bool,
     * }  $attributes
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, Question $question, array $attributes): Answer
    {
        Gate::forUser($actor)->authorize('create', Answer::class);

        $languageId = (int) $attributes['language_id'];
        $shortAnswer = $attributes['short_answer'];
        $detailedAnswer = $attributes['detailed_answer'];
        $categoryIds = $this->normalizeIds($attributes['category_ids'] ?? []);
        $steps = $this->normalizeSteps($attributes['steps'] ?? []);

        return DB::transaction(static function () use (
            $actor,
            $question,
            $languageId,
            $shortAnswer,
            $detailedAnswer,
            $categoryIds,
            $steps,
        ): Answer {
            $lockedQuestion = Question::query()
                ->withTrashed()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedQuestion instanceof Question || $lockedQuestion->trashed()) {
                Response::denyAsNotFound()->authorize();
            }

            if ($lockedQuestion->status !== ContentStatus::Approved) {
                (Gate::forUser($actor)->allows('view', $lockedQuestion)
                    ? Response::deny()
                    : Response::denyAsNotFound())->authorize();
            }

            $answer = Answer::query()->create([
                'question_id' => $lockedQuestion->id,
                'user_id' => $actor->id,
                'status' => ContentStatus::Pending,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $translation = AnswerTranslation::query()->create([
                'answer_id' => $answer->id,
                'language_id' => $languageId,
                'short_answer' => $shortAnswer,
                'detailed_answer' => $detailedAnswer,
                'status' => ContentStatus::Pending,
                'translated_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            if ($categoryIds !== []) {
                $answer->categories()->sync($categoryIds);
            }

            $answerVersion = Version::query()->create([
                'versionable_type' => $answer->getMorphClass(),
                'versionable_id' => $answer->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'category_ids' => $categoryIds,
                ],
                'status' => VersionStatus::Pending,
                'submitted_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            Version::query()->create([
                'versionable_type' => $translation->getMorphClass(),
                'versionable_id' => $translation->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'language_id' => $languageId,
                    'short_answer' => $shortAnswer,
                    'detailed_answer' => $detailedAnswer,
                ],
                'status' => VersionStatus::Pending,
                'submitted_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $createdSteps = [];

            foreach ($steps as $stepData) {
                $step = ResponseMethodologyStep::query()->create([
                    'answer_id' => $answer->id,
                    'methodology_type' => $stepData['methodology_type'],
                    'step_order' => $stepData['step_order'],
                ]);

                $stepTranslation = ResponseMethodologyStepTranslation::query()->create([
                    'step_id' => $step->id,
                    'language_id' => $languageId,
                    'name' => $stepData['name'],
                    'description' => $stepData['description'],
                    'status' => ContentStatus::Pending,
                    'translated_by' => $actor->id,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);

                Version::query()->create([
                    'versionable_type' => $step->getMorphClass(),
                    'versionable_id' => $step->id,
                    'version_number' => 1,
                    'base_version_id' => null,
                    'snapshot' => [
                        'methodology_type' => $stepData['methodology_type']->value,
                        'step_order' => $stepData['step_order'],
                    ],
                    'status' => VersionStatus::Pending,
                    'submitted_by' => $actor->id,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);

                Version::query()->create([
                    'versionable_type' => $stepTranslation->getMorphClass(),
                    'versionable_id' => $stepTranslation->id,
                    'version_number' => 1,
                    'base_version_id' => null,
                    'snapshot' => [
                        'language_id' => $languageId,
                        'name' => $stepData['name'],
                        'description' => $stepData['description'],
                    ],
                    'status' => VersionStatus::Pending,
                    'submitted_by' => $actor->id,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);

                $step->setRelation('translations', new EloquentCollection([$stepTranslation]));
                $createdSteps[] = $step;
            }

            $recipients = SubmissionQueuedForReviewNotification::resolveRecipients(
                $answer->getMorphClass(),
                $actor->id,
            );

            if ($recipients->isNotEmpty()) {
                Notification::send(
                    $recipients,
                    new SubmissionQueuedForReviewNotification(
                        versionableType: $answer->getMorphClass(),
                        versionableId: $answer->id,
                        versionNumber: 1,
                        submittedByName: $actor->name,
                        versionId: $answerVersion->id,
                        summary: $shortAnswer,
                    ),
                );
            }

            $answer->setRelation('author', $actor);
            $answer->setRelation('translations', new EloquentCollection([$translation]));
            $answer->setRelation('methodologySteps', new EloquentCollection($createdSteps));

            return $answer;
        });
    }

    /**
     * Normalize a list of numeric identifiers into sorted unique positive integers.
     *
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            $parsed = (int) $id;

            if ($parsed > 0) {
                $normalized[$parsed] = $parsed;
            }
        }

        $values = array_values($normalized);
        sort($values);

        return $values;
    }

    /**
     * Normalize methodology step payloads and sort ascending by `step_order`.
     *
     * @param  array<int, array{
     *     step_order: int|string,
     *     methodology_type: MethodologyType|int|string,
     *     name: string,
     *     description: string,
     * }>|null  $steps
     * @return list<array{
     *     step_order: int,
     *     methodology_type: MethodologyType,
     *     name: string,
     *     description: string,
     * }>
     */
    private function normalizeSteps(?array $steps): array
    {
        if ($steps === null || $steps === []) {
            return [];
        }

        $normalized = [];

        foreach ($steps as $step) {
            $methodologyType = $step['methodology_type'] instanceof MethodologyType
                ? $step['methodology_type']
                : MethodologyType::from((int) $step['methodology_type']);

            $normalized[] = [
                'step_order' => (int) $step['step_order'],
                'methodology_type' => $methodologyType,
                'name' => $step['name'],
                'description' => $step['description'],
            ];
        }

        usort(
            $normalized,
            static fn (array $left, array $right): int => $left['step_order'] <=> $right['step_order'],
        );

        return $normalized;
    }
}
