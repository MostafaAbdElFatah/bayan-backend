<?php

declare(strict_types=1);

namespace App\Features\Answers\Actions;

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Answers\Services\EnsureAnswerPublishableService;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ApproveAnswer
{
    public function __construct(
        private readonly EnsureAnswerPublishableService $ensureAnswerPublishable = new EnsureAnswerPublishableService,
    ) {}

    /**
     * Approve a pending answer submission after verifying the Clarification Q5 completeness gate.
     *
     * @throws AuthorizationException
     * @throws HttpException
     * @throws ModelNotFoundException<Answer>
     * @throws UnpublishableAnswerException
     */
    public function handle(User $actor, Answer $answer): Answer
    {
        $ensureAnswerPublishable = $this->ensureAnswerPublishable;

        return DB::transaction(static function () use ($actor, $answer, $ensureAnswerPublishable): Answer {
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
                throw new HttpException(HttpResponse::HTTP_CONFLICT, 'Only pending answers can be approved.');
            }

            $lockedAnswer->load(['translations', 'methodologySteps.translations', 'author']);

            $ensureAnswerPublishable->ensurePublishable($lockedAnswer);

            $now = now();

            $lockedAnswer->update([
                'status' => ContentStatus::Approved,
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
                        'status' => ContentStatus::Approved->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            if ($stepTranslationIds !== []) {
                ResponseMethodologyStepTranslation::query()
                    ->whereIn('id', $stepTranslationIds)
                    ->where('status', ContentStatus::Pending->value)
                    ->update([
                        'status' => ContentStatus::Approved->value,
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
                    'status' => VersionStatus::Approved,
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
                        'status' => VersionStatus::Approved->value,
                        'reviewed_by' => $actor->id,
                        'reviewed_at' => $now,
                    ]);
            }

            $author = $lockedAnswer->author;

            if ($author instanceof User && $author->isActive()) {
                $author->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedAnswer->getMorphClass(),
                    versionableId: $lockedAnswer->id,
                    versionNumber: $answerVersion !== null ? $answerVersion->version_number : 1,
                    decision: VersionStatus::Approved,
                    reviewerName: $actor->name,
                    versionId: $answerVersion?->id,
                ));
            }

            $answer->setRawAttributes($lockedAnswer->getAttributes(), true);

            return $lockedAnswer->load(['author', 'translations', 'methodologySteps.translations']);
        });
    }
}
