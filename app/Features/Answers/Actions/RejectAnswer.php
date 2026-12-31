<?php

declare(strict_types=1);

namespace App\Features\Answers\Actions;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RejectAnswer
{
    /**
     * Reject a pending answer submission with mandatory reviewer feedback and notify its author.
     *
     * @throws AuthorizationException
     * @throws HttpException
     * @throws ModelNotFoundException<Answer>
     * @throws ValidationException
     */
    public function handle(
        User $actor,
        Answer $answer,
        VersionCommentType $commentType,
        string $body,
    ): Answer {
        $trimmedBody = trim($body);

        if (! in_array($commentType, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
            throw ValidationException::withMessages([
                'comment_type' => [__('validation.in', ['attribute' => __('validation.attributes.comment_type')])],
            ]);
        }

        if ($trimmedBody === '' || mb_strlen($trimmedBody) < 10) {
            throw ValidationException::withMessages([
                'body' => [__('validation.min.string', ['attribute' => __('validation.attributes.body'), 'min' => 10])],
            ]);
        }

        return DB::transaction(static function () use ($actor, $answer, $commentType, $trimmedBody): Answer {
            $lockedAnswer = Answer::query()
                ->withTrashed()
                ->whereKey($answer->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedAnswer instanceof Answer || $lockedAnswer->trashed()) {
                throw (new ModelNotFoundException)->setModel(Answer::class, [$answer->id]);
            }

            Gate::forUser($actor)->authorize('moderate', $lockedAnswer);

            if ($lockedAnswer->status !== ContentStatus::Pending) {
                throw new HttpException(HttpResponse::HTTP_CONFLICT, 'Only pending answers can be rejected.');
            }

            $lockedAnswer->load(['translations', 'methodologySteps.translations', 'categories', 'author']);

            $now = now();

            $lockedAnswer->update([
                'status' => ContentStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            /** @var EloquentCollection<int, AnswerTranslation> $translations */
            $translations = $lockedAnswer->getRelation('translations');
            $translationIds = $translations->pluck('id')->all();

            /** @var EloquentCollection<int, ResponseMethodologyStep> $steps */
            $steps = $lockedAnswer->getRelation('methodologySteps');
            $stepIds = $steps->pluck('id')->all();

            $stepTranslationIds = [];

            foreach ($steps as $step) {
                /** @var EloquentCollection<int, ResponseMethodologyStepTranslation> $stepTranslations */
                $stepTranslations = $step->getRelation('translations');

                foreach ($stepTranslations as $stepTranslation) {
                    $stepTranslationIds[] = $stepTranslation->id;
                }
            }

            if ($translationIds !== []) {
                AnswerTranslation::query()
                    ->whereIn('id', $translationIds)
                    ->where('status', ContentStatus::Pending->value)
                    ->update([
                        'status' => ContentStatus::Rejected->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            if ($stepTranslationIds !== []) {
                ResponseMethodologyStepTranslation::query()
                    ->whereIn('id', $stepTranslationIds)
                    ->where('status', ContentStatus::Pending->value)
                    ->update([
                        'status' => ContentStatus::Rejected->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            $answerVersion = Version::query()
                ->where('versionable_type', $lockedAnswer->getMorphClass())
                ->where('versionable_id', $lockedAnswer->id)
                ->where('status', VersionStatus::Pending->value)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->first();

            if ($answerVersion instanceof Version) {
                $answerVersion->update([
                    'status' => VersionStatus::Rejected,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);
            } else {
                $highestVersionNumber = (int) Version::query()
                    ->where('versionable_type', $lockedAnswer->getMorphClass())
                    ->where('versionable_id', $lockedAnswer->id)
                    ->max('version_number');

                /** @var list<int> $categoryIds */
                $categoryIds = $lockedAnswer->categories
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $answerVersion = Version::query()->create([
                    'versionable_type' => $lockedAnswer->getMorphClass(),
                    'versionable_id' => $lockedAnswer->id,
                    'version_number' => $highestVersionNumber + 1,
                    'base_version_id' => null,
                    'snapshot' => [
                        'category_ids' => $categoryIds,
                    ],
                    'status' => VersionStatus::Rejected,
                    'submitted_by' => $lockedAnswer->user_id,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);
            }

            $versionTargets = [
                'answer_translation' => $translationIds,
                'methodology_step' => $stepIds,
                'methodology_step_translation' => $stepTranslationIds,
            ];

            foreach ($versionTargets as $morphType => $ids) {
                if ($ids === []) {
                    continue;
                }

                Version::query()
                    ->where('versionable_type', $morphType)
                    ->whereIn('versionable_id', $ids)
                    ->where('status', VersionStatus::Pending->value)
                    ->update([
                        'status' => VersionStatus::Rejected->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            VersionComment::query()->create([
                'version_id' => $answerVersion->id,
                'user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => $trimmedBody,
            ]);

            $author = $lockedAnswer->author;

            if ($author instanceof User && $author->isActive()) {
                $author->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedAnswer->getMorphClass(),
                    versionableId: $lockedAnswer->id,
                    versionNumber: $answerVersion->version_number,
                    decision: VersionStatus::Rejected,
                    reviewerName: $actor->name,
                    versionId: $answerVersion->id,
                    commentType: $commentType,
                    commentBody: $trimmedBody,
                ));
            }

            $answer->setRawAttributes($lockedAnswer->getAttributes(), true);

            return $lockedAnswer;
        });
    }
}
