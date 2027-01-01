<?php

declare(strict_types=1);

namespace App\Features\Versioning\Services;

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Answers\Services\EnsureAnswerPublishableService;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Exceptions\TargetDeletedConflictException;
use App\Shared\Enums\ContentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Atomically locks and promotes a normalized `VersionSnapshotSchema` onto its live domain model
 * while enforcing soft-delete guards (`409 TARGET_DELETED`) and Q5 answer completeness (`422`).
 */
final class PromoteVersionSnapshotService
{
    public function __construct(
        private readonly EnsureAnswerPublishableService $ensureAnswerPublishable = new EnsureAnswerPublishableService,
    ) {}

    /**
     * Lock the target entity row and assert neither it nor any owning ancestor has been soft-deleted.
     *
     * @throws TargetDeletedConflictException
     */
    public function lockLiveTarget(int $versionId, string $versionableType, int $versionableId): Model
    {
        $modelClass = VersionSnapshotSchema::modelClassFor($versionableType);
        $targetQuery = $modelClass::query();

        if ($modelClass::isSoftDeletable()) {
            $targetQuery->withoutGlobalScope(SoftDeletingScope::class);
        }

        $lockedTarget = $targetQuery
            ->whereKey($versionableId)
            ->lockForUpdate()
            ->first();

        if (! $lockedTarget instanceof Model || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($lockedTarget)) {
            throw new TargetDeletedConflictException(
                versionId: $versionId,
                versionableType: $versionableType,
                versionableId: $versionableId,
            );
        }

        return $lockedTarget;
    }

    /**
     * Apply a normalized snapshot onto an already-locked live model and enforce Q5 when answer-scoped.
     *
     * @throws UnpublishableAnswerException
     */
    public function promote(
        Model $lockedTarget,
        VersionSnapshotSchema $schema,
        User $reviewer,
        CarbonInterface $reviewedAt,
    ): void {
        $snapshot = $schema->toArray();

        if ($lockedTarget instanceof Question) {
            /** @var list<int> $categoryIds */
            $categoryIds = $snapshot['category_ids'];
            /** @var list<int> $tagIds */
            $tagIds = $snapshot['tag_ids'];

            $lockedTarget->categories()->sync($categoryIds);
            $lockedTarget->tags()->sync($tagIds);
            $lockedTarget->update([
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return;
        }

        if ($lockedTarget instanceof QuestionTranslation) {
            $lockedTarget->update([
                'title' => (string) $snapshot['title'],
                'body' => (string) $snapshot['body'],
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return;
        }

        if ($lockedTarget instanceof Answer) {
            $lockedTarget->load(['translations', 'methodologySteps.translations']);
            $this->ensureAnswerPublishable->ensurePublishable($lockedTarget);

            /** @var list<int> $categoryIds */
            $categoryIds = $snapshot['category_ids'];
            $lockedTarget->categories()->sync($categoryIds);
            $lockedTarget->update([
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return;
        }

        if ($lockedTarget instanceof AnswerTranslation) {
            $lockedTarget->update([
                'short_answer' => (string) $snapshot['short_answer'],
                'detailed_answer' => (string) $snapshot['detailed_answer'],
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            $parentAnswer = Answer::query()
                ->with(['translations', 'methodologySteps.translations'])
                ->lockForUpdate()
                ->findOrFail($lockedTarget->answer_id);

            $this->ensureAnswerPublishable->ensurePublishable($parentAnswer, $lockedTarget->language_id);

            return;
        }

        if ($lockedTarget instanceof ResponseMethodologyStep) {
            $stepOrder = (int) $snapshot['step_order'];

            $duplicateOrderExists = ResponseMethodologyStep::query()
                ->where('answer_id', $lockedTarget->answer_id)
                ->whereKeyNot($lockedTarget->id)
                ->where('step_order', $stepOrder)
                ->lockForUpdate()
                ->exists();

            if ($duplicateOrderExists) {
                throw new UnpublishableAnswerException(
                    missingRequirements: [EnsureAnswerPublishableService::REQUIREMENT_METHODOLOGY_STEPS],
                    answerId: $lockedTarget->answer_id,
                );
            }

            $lockedTarget->update([
                'methodology_type' => (int) $snapshot['methodology_type'],
                'step_order' => $stepOrder,
            ]);

            $parentAnswer = Answer::query()
                ->with(['translations', 'methodologySteps.translations'])
                ->lockForUpdate()
                ->findOrFail($lockedTarget->answer_id);

            if ($parentAnswer->status === ContentStatus::Approved) {
                $this->ensureAnswerPublishable->ensurePublishable($parentAnswer);
            }

            return;
        }

        if ($lockedTarget instanceof ResponseMethodologyStepTranslation) {
            $lockedTarget->update([
                'name' => (string) $snapshot['name'],
                'description' => (string) $snapshot['description'],
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            $step = ResponseMethodologyStep::query()->findOrFail($lockedTarget->step_id);
            $parentAnswer = Answer::query()
                ->with(['translations', 'methodologySteps.translations'])
                ->lockForUpdate()
                ->findOrFail($step->answer_id);

            /** @var EloquentCollection<int, AnswerTranslation> $answerTranslations */
            $answerTranslations = $parentAnswer->getRelation('translations');
            $hasApprovedAnswerInLanguage = $answerTranslations->contains(
                static fn (AnswerTranslation $item): bool => $item->language_id === $lockedTarget->language_id
                    && $item->status === ContentStatus::Approved,
            );

            if ($hasApprovedAnswerInLanguage) {
                $this->ensureAnswerPublishable->ensurePublishable($parentAnswer, $lockedTarget->language_id);
            } elseif ($parentAnswer->status === ContentStatus::Approved) {
                $this->ensureAnswerPublishable->ensurePublishable($parentAnswer);
            }

            return;
        }

        if ($lockedTarget instanceof Comment) {
            $lockedTarget->update([
                'body' => (string) $snapshot['body'],
            ]);

            return;
        }

        if ($lockedTarget instanceof CategoryTranslation) {
            $description = $snapshot['description'] ?? null;

            $lockedTarget->update([
                'name' => (string) $snapshot['name'],
                'description' => is_string($description) ? $description : null,
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);

            return;
        }

        if ($lockedTarget instanceof TagTranslation) {
            $lockedTarget->update([
                'name' => (string) $snapshot['name'],
                'status' => ContentStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);
        }
    }
}
