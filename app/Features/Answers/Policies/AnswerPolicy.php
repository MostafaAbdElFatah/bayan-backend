<?php

declare(strict_types=1);

namespace App\Features\Answers\Policies;

use App\Features\Answers\Models\Answer;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksResourceAvailability;
use App\Shared\Authorization\Concerns\ChecksResourceOwnership;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;

final class AnswerPolicy
{
    use ChecksResourceAvailability;
    use ChecksResourceOwnership;
    use ChecksUserPermissions;

    /**
     * Determine whether any visitor (including Guests) can browse public approved answers.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the visitor can view a specific answer.
     */
    public function view(?User $user, Answer $answer): bool
    {
        if ($this->isSoftDeleted($answer)) {
            return false;
        }

        if ($answer->status === ContentStatus::Approved) {
            return true;
        }

        if (! $this->isActiveUser($user)) {
            return false;
        }

        return $this->isOwnedBy($answer, $user)
            || $this->hasPermission($user, PermissionName::AnswersModerate);
    }

    /**
     * Determine whether the user can submit or directly publish a new answer.
     */
    public function create(User $user): bool
    {
        return $this->hasAnyPermission($user, [
            PermissionName::AnswersSubmit,
            PermissionName::AnswersPublish,
        ]);
    }

    /**
     * Determine whether the user can directly publish an official approved answer without moderation queueing.
     */
    public function publish(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::AnswersPublish);
    }

    /**
     * Determine whether the user can moderate (approve or reject) answer submissions.
     */
    public function moderate(User $user, ?Answer $answer = null): bool
    {
        if ($answer !== null && $this->isSoftDeleted($answer)) {
            return false;
        }

        return $this->hasPermission($user, PermissionName::AnswersModerate);
    }

    /**
     * Determine whether the user can update or propose an edit to the answer.
     */
    public function update(User $user, Answer $answer): bool
    {
        if ($this->isSoftDeleted($answer) || ! $this->isActiveUser($user)) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::AnswersModerate)) {
            return true;
        }

        return $this->isOwnedBy($answer, $user)
            && $this->hasAnyPermission($user, [
                PermissionName::AnswersSubmit,
                PermissionName::VersionsPropose,
            ]);
    }

    /**
     * Determine whether the owner can directly edit or complete an unapproved answer before admin approval.
     */
    public function updateOwnUnapproved(User $user, Answer $answer): bool
    {
        if (
            $this->isSoftDeleted($answer)
            || ! $this->isActiveUser($user)
            || $answer->status === ContentStatus::Approved
        ) {
            return false;
        }

        return $this->isOwnedBy($answer, $user)
            && $this->hasAnyPermission($user, [
                PermissionName::AnswersSubmit,
                PermissionName::AnswersPublish,
            ]);
    }

    /**
     * Determine whether the owner can submit an unapproved answer to the moderation review queue.
     */
    public function submitForReview(User $user, Answer $answer): bool
    {
        return $this->updateOwnUnapproved($user, $answer);
    }

    /**
     * Determine whether the user can soft-delete the answer.
     *
     * Moderators (answers.moderate) can soft-delete any non-trashed answer; contributors
     * can soft-delete only their own unapproved answers.
     */
    public function delete(User $user, Answer $answer): bool
    {
        if ($this->isSoftDeleted($answer) || ! $this->isActiveUser($user)) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::AnswersModerate)) {
            return true;
        }

        return $this->isOwnedBy($answer, $user)
            && $answer->status !== ContentStatus::Approved
            && $this->hasPermission($user, PermissionName::AnswersSubmit);
    }
}
