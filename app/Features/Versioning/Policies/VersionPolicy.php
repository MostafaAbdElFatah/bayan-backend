<?php

declare(strict_types=1);

namespace App\Features\Versioning\Policies;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Shared\Authorization\Concerns\ChecksResourceAvailability;
use App\Shared\Authorization\Concerns\ChecksResourceOwnership;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Authorization\Contracts\OwnedResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Model;

final class VersionPolicy
{
    use ChecksResourceAvailability;
    use ChecksResourceOwnership;
    use ChecksUserPermissions;

    /**
     * Determine whether the visitor can inspect the revision history endpoint of a versionable target.
     *
     * Authorized moderators in scope may inspect history even when a target is unapproved or soft-deleted
     * (`FR-020`). Guests and standard users may inspect history of published (`approved`) non-deleted
     * targets (`FR-015`), while unapproved non-deleted targets remain accessible to their owner/submitter.
     */
    public function viewHistory(?User $user, Model $target): bool
    {
        if ($target instanceof Version) {
            $resolvedTarget = $this->resolveVersionableModel($target);

            if (! $resolvedTarget instanceof Model) {
                return false;
            }

            $target = $resolvedTarget;
        }

        $versionableType = $target->getMorphClass();

        if (! VersionSnapshotSchema::isSupportedType($versionableType)) {
            return false;
        }

        if ($user !== null && $this->review($user, $versionableType)) {
            return true;
        }

        if (VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($target)) {
            return false;
        }

        if ($this->isPubliclyApprovedTarget($target)) {
            return true;
        }

        if (! $this->isActiveUser($user)) {
            return false;
        }

        return $this->isTargetOwnerOrSubmitter($target, $user);
    }

    /**
     * Determine whether the visitor can inspect a specific `Version` snapshot and its review comments (`FR-015`).
     *
     * Approved snapshots are visible to readers (unless an already-loaded target is soft-deleted for a
     * non-moderator), while `pending` and `rejected` snapshots and private review comments are restricted
     * strictly to their submitter and authorized moderators in scope.
     */
    public function viewSnapshot(?User $user, Version $version): bool
    {
        if (! VersionSnapshotSchema::isSupportedType($version->versionable_type)) {
            return false;
        }

        if ($user !== null && $this->review($user, $version)) {
            return true;
        }

        if ($version->relationLoaded('versionable')) {
            $loadedTarget = $version->getRelation('versionable');

            if ($loadedTarget instanceof Model && VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($loadedTarget)) {
                return false;
            }
        }

        if ($version->status === VersionStatus::Approved) {
            return true;
        }

        if (! $this->isActiveUser($user)) {
            return false;
        }

        return $version->submitted_by === $user->id;
    }

    /**
     * Determine whether the user can propose a non-destructive edit or new-language translation.
     *
     * Core non-translation entities require `versions.propose`. Translation edits allow either
     * `versions.propose` or `translations.submit`, while brand-new language translation proposals
     * (`$isNewTranslation = true`) require `translations.submit`.
     */
    public function propose(User $user, Model|string|null $target = null, bool $isNewTranslation = false): bool
    {
        if (! $this->isActiveUser($user)) {
            return false;
        }

        if ($target === null) {
            return $isNewTranslation
                ? $this->hasPermission($user, PermissionName::TranslationsSubmit)
                : $this->hasAnyPermission($user, [
                    PermissionName::VersionsPropose,
                    PermissionName::TranslationsSubmit,
                ]);
        }

        if ($target instanceof Model) {
            if ($target instanceof Version || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($target)) {
                return false;
            }

            $versionableType = $target->getMorphClass();
        } else {
            $versionableType = $target;
        }

        if (! VersionSnapshotSchema::isSupportedType($versionableType)) {
            return false;
        }

        if (! VersionSnapshotSchema::isTranslationType($versionableType)) {
            if ($isNewTranslation) {
                return false;
            }

            return $this->hasPermission($user, PermissionName::VersionsPropose);
        }

        if ($isNewTranslation) {
            return $this->hasPermission($user, PermissionName::TranslationsSubmit);
        }

        return $this->hasAnyPermission($user, [
            PermissionName::VersionsPropose,
            PermissionName::TranslationsSubmit,
        ]);
    }

    /**
     * Determine whether the user can review/moderate versions for the given target scope.
     *
     * Distinguishes `versions.review.translations` (`translator` on `*_translation` targets only)
     * from `versions.review.content` (`reviewer`/`admin`/`super-admin` across all nine targets).
     */
    public function review(User $user, Version|Model|string|null $target = null): bool
    {
        if (! $this->isActiveUser($user)) {
            return false;
        }

        if ($target === null) {
            return $this->hasAnyPermission($user, [
                PermissionName::VersionsReviewContent,
                PermissionName::VersionsReviewTranslations,
            ]);
        }

        $versionableType = match (true) {
            $target instanceof Version => $target->versionable_type,
            $target instanceof Model => $target->getMorphClass(),
            default => $target,
        };

        if (! VersionSnapshotSchema::isSupportedType($versionableType)) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::VersionsReviewContent)) {
            return true;
        }

        if (VersionSnapshotSchema::isTranslationType($versionableType)) {
            return $this->hasPermission($user, PermissionName::VersionsReviewTranslations);
        }

        return false;
    }

    private function resolveVersionableModel(Version $version): ?Model
    {
        if (! VersionSnapshotSchema::isSupportedType($version->versionable_type)) {
            return null;
        }

        if ($version->relationLoaded('versionable')) {
            $loadedTarget = $version->getRelation('versionable');

            return $loadedTarget instanceof Model ? $loadedTarget : null;
        }

        $modelClass = VersionSnapshotSchema::modelClassFor($version->versionable_type);

        if ($modelClass::isSoftDeletable() && method_exists($modelClass, 'withTrashed')) {
            /** @var Model|null $resolvedTarget */
            $resolvedTarget = $modelClass::withTrashed()->find($version->versionable_id);

            return $resolvedTarget;
        }

        return $modelClass::query()->find($version->versionable_id);
    }

    private function isPubliclyApprovedTarget(Model $target): bool
    {
        if ($target instanceof Question) {
            return $target->status === ContentStatus::Approved;
        }

        if ($target instanceof QuestionTranslation) {
            return $target->status === ContentStatus::Approved
                && $this->isParentQuestionApproved($target);
        }

        if ($target instanceof Answer) {
            return $target->status === ContentStatus::Approved
                && $this->isParentQuestionApproved($target);
        }

        if ($target instanceof AnswerTranslation) {
            return $target->status === ContentStatus::Approved
                && $this->isParentAnswerApproved($target);
        }

        if ($target instanceof ResponseMethodologyStep) {
            return $this->isParentAnswerApproved($target);
        }

        if ($target instanceof ResponseMethodologyStepTranslation) {
            if ($target->status !== ContentStatus::Approved) {
                return false;
            }

            $methodologyStep = $this->resolveParentMethodologyStep($target);

            return $methodologyStep instanceof ResponseMethodologyStep
                && $this->isParentAnswerApproved($methodologyStep);
        }

        if ($target instanceof Comment) {
            return $this->isParentQuestionApproved($target);
        }

        if ($target instanceof CategoryTranslation || $target instanceof TagTranslation) {
            return $target->status === ContentStatus::Approved;
        }

        return false;
    }

    private function isTargetOwnerOrSubmitter(Model $target, User $user): bool
    {
        if ($target instanceof OwnedResource && $this->isOwnedBy($target, $user)) {
            return true;
        }

        if (
            $target instanceof QuestionTranslation
            || $target instanceof AnswerTranslation
            || $target instanceof ResponseMethodologyStepTranslation
            || $target instanceof CategoryTranslation
            || $target instanceof TagTranslation
        ) {
            if ($target->translated_by === $user->id) {
                return true;
            }

            if ($target instanceof QuestionTranslation) {
                $question = $this->resolveParentQuestion($target);

                if ($question instanceof Question && $this->isOwnedBy($question, $user)) {
                    return true;
                }
            }

            if ($target instanceof AnswerTranslation) {
                $answer = $this->resolveParentAnswer($target);

                if ($answer instanceof Answer && $this->isOwnedBy($answer, $user)) {
                    return true;
                }
            }

            if ($target instanceof ResponseMethodologyStepTranslation) {
                $methodologyStep = $this->resolveParentMethodologyStep($target);
                $answer = $methodologyStep instanceof ResponseMethodologyStep
                    ? $this->resolveParentAnswer($methodologyStep)
                    : null;

                if ($answer instanceof Answer && $this->isOwnedBy($answer, $user)) {
                    return true;
                }
            }
        }

        if ($target instanceof ResponseMethodologyStep) {
            $answer = $this->resolveParentAnswer($target);

            if ($answer instanceof Answer && $this->isOwnedBy($answer, $user)) {
                return true;
            }
        }

        return Version::query()
            ->where('versionable_type', $target->getMorphClass())
            ->where('versionable_id', $target->getKey())
            ->where('submitted_by', $user->id)
            ->exists();
    }

    private function isParentQuestionApproved(QuestionTranslation|Answer|Comment $target): bool
    {
        $question = $this->resolveParentQuestion($target);

        return $question instanceof Question
            && ! $question->trashed()
            && $question->status === ContentStatus::Approved;
    }

    private function isParentAnswerApproved(AnswerTranslation|ResponseMethodologyStep $target): bool
    {
        $answer = $this->resolveParentAnswer($target);

        return $answer instanceof Answer
            && ! $answer->trashed()
            && $answer->status === ContentStatus::Approved
            && $this->isParentQuestionApproved($answer);
    }

    private function resolveParentQuestion(QuestionTranslation|Answer|Comment $target): ?Question
    {
        if ($target->relationLoaded('question')) {
            $question = $target->getRelation('question');

            return $question instanceof Question ? $question : null;
        }

        return Question::query()->find($target->question_id);
    }

    private function resolveParentAnswer(AnswerTranslation|ResponseMethodologyStep $target): ?Answer
    {
        if ($target->relationLoaded('answer')) {
            $answer = $target->getRelation('answer');

            return $answer instanceof Answer ? $answer : null;
        }

        return Answer::query()->find($target->answer_id);
    }

    private function resolveParentMethodologyStep(ResponseMethodologyStepTranslation $target): ?ResponseMethodologyStep
    {
        if ($target->relationLoaded('step')) {
            $methodologyStep = $target->getRelation('step');

            return $methodologyStep instanceof ResponseMethodologyStep ? $methodologyStep : null;
        }

        return ResponseMethodologyStep::query()->find($target->step_id);
    }
}
