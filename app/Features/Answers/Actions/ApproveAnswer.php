<?php

declare(strict_types=1);

namespace App\Features\Answers\Actions;

use App\Features\Answers\Enums\MethodologyType;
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
use Carbon\CarbonInterface;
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
     * Approve a pending answer submission after optionally attaching reviewer-supplied methodology steps
     * and verifying the Clarification Q5 completeness gate.
     *
     * @param  array{
     *     language_id?: int|string|null,
     *     steps?: array<int, array{
     *         step_order: int|string,
     *         methodology_type: MethodologyType|int|string,
     *         name: string,
     *         description: string,
     *     }>|null,
     * }  $attributes
     *
     * @throws AuthorizationException
     * @throws HttpException
     * @throws ModelNotFoundException<Answer>
     * @throws UnpublishableAnswerException
     */
    public function handle(User $actor, Answer $answer, array $attributes = []): Answer
    {
        $ensureAnswerPublishable = $this->ensureAnswerPublishable;
        $normalizedSteps = $this->normalizeSteps($attributes['steps'] ?? null);
        $explicitLanguageId = isset($attributes['language_id']) && (int) $attributes['language_id'] > 0
            ? (int) $attributes['language_id']
            : null;

        return DB::transaction(function () use (
            $actor,
            $answer,
            $ensureAnswerPublishable,
            $normalizedSteps,
            $explicitLanguageId,
        ): Answer {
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

            $now = now();

            if ($normalizedSteps !== []) {
                $this->attachReviewerSteps(
                    actor: $actor,
                    lockedAnswer: $lockedAnswer,
                    steps: $normalizedSteps,
                    explicitLanguageId: $explicitLanguageId,
                    reviewedAt: $now,
                );

                $lockedAnswer->load(['translations', 'methodologySteps.translations']);
            }

            $ensureAnswerPublishable->ensurePublishable($lockedAnswer);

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

    /**
     * Persist reviewer-supplied methodology steps, localized translations, and approved Version #1 snapshots.
     *
     * @param  list<array{
     *     step_order: int,
     *     methodology_type: MethodologyType,
     *     name: string,
     *     description: string,
     * }>  $steps
     *
     * @throws UnpublishableAnswerException
     */
    private function attachReviewerSteps(
        User $actor,
        Answer $lockedAnswer,
        array $steps,
        ?int $explicitLanguageId,
        CarbonInterface $reviewedAt,
    ): void {
        /** @var EloquentCollection<int, AnswerTranslation> $translations */
        $translations = $lockedAnswer->getRelation('translations');
        $targetLanguageId = $explicitLanguageId;

        if ($targetLanguageId === null) {
            $primaryTranslation = $translations->first();
            $targetLanguageId = $primaryTranslation instanceof AnswerTranslation
                ? (int) $primaryTranslation->language_id
                : null;
        }

        if ($targetLanguageId === null || $targetLanguageId < 1) {
            throw new UnpublishableAnswerException(
                missingRequirements: [
                    EnsureAnswerPublishableService::REQUIREMENT_SHORT_ANSWER,
                    EnsureAnswerPublishableService::REQUIREMENT_DETAILED_ANSWER,
                    EnsureAnswerPublishableService::REQUIREMENT_METHODOLOGY_STEPS,
                ],
                answerId: $lockedAnswer->id,
            );
        }

        /** @var EloquentCollection<int, ResponseMethodologyStep> $existingSteps */
        $existingSteps = $lockedAnswer->getRelation('methodologySteps');
        $existingOrders = [];

        foreach ($existingSteps as $existingStep) {
            $existingOrders[(int) $existingStep->step_order] = true;
        }

        foreach ($steps as $stepData) {
            if (isset($existingOrders[$stepData['step_order']])) {
                throw new UnpublishableAnswerException(
                    missingRequirements: [EnsureAnswerPublishableService::REQUIREMENT_METHODOLOGY_STEPS],
                    answerId: $lockedAnswer->id,
                );
            }
        }

        foreach ($steps as $stepData) {
            $step = ResponseMethodologyStep::query()->create([
                'answer_id' => $lockedAnswer->id,
                'methodology_type' => $stepData['methodology_type'],
                'step_order' => $stepData['step_order'],
            ]);

            $stepTranslation = ResponseMethodologyStepTranslation::query()->create([
                'step_id' => $step->id,
                'language_id' => $targetLanguageId,
                'name' => $stepData['name'],
                'description' => $stepData['description'],
                'status' => ContentStatus::Approved,
                'translated_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $reviewedAt,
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
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $reviewedAt,
            ]);

            Version::query()->create([
                'versionable_type' => $stepTranslation->getMorphClass(),
                'versionable_id' => $stepTranslation->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'language_id' => $targetLanguageId,
                    'name' => $stepData['name'],
                    'description' => $stepData['description'],
                ],
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $reviewedAt,
            ]);
        }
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
                'name' => trim($step['name']),
                'description' => trim($step['description']),
            ];
        }

        usort(
            $normalized,
            static fn (array $left, array $right): int => $left['step_order'] <=> $right['step_order'],
        );

        return $normalized;
    }
}
