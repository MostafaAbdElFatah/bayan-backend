<?php

declare(strict_types=1);

namespace App\Features\Answers\Policies;

use App\Features\Answers\Models\Answer;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;

final class AnswerPolicy
{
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
        if ($answer->trashed()) {
            return false;
        }

        if ($answer->status === ContentStatus::Approved) {
            return true;
        }

        if ($user === null || ! $user->isActive()) {
            return false;
        }

        return $answer->user_id === $user->id
            || $this->hasPermission($user, PermissionName::AnswersModerate);
    }

    /**
     * Determine whether the user can submit or directly publish a new answer.
     */
    public function create(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::AnswersSubmit)
            || $this->hasPermission($user, PermissionName::AnswersPublish);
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
        if ($answer !== null && $answer->trashed()) {
            return false;
        }

        return $this->hasPermission($user, PermissionName::AnswersModerate);
    }

    /**
     * Determine whether the user can update or propose an edit to the answer.
     */
    public function update(User $user, Answer $answer): bool
    {
        if ($answer->trashed() || ! $user->isActive()) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::AnswersModerate)) {
            return true;
        }

        return $answer->user_id === $user->id
            && (
                $this->hasPermission($user, PermissionName::AnswersSubmit)
                || $this->hasPermission($user, PermissionName::VersionsPropose)
            );
    }

    /**
     * Determine whether the user can soft-delete the answer.
     *
     * Moderators (answers.moderate) can soft-delete any non-trashed answer; contributors
     * can soft-delete only their own unapproved answers.
     */
    public function delete(User $user, Answer $answer): bool
    {
        if ($answer->trashed() || ! $user->isActive()) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::AnswersModerate)) {
            return true;
        }

        return $answer->user_id === $user->id
            && $answer->status !== ContentStatus::Approved
            && $this->hasPermission($user, PermissionName::AnswersSubmit);
    }

    /**
     * Check whether an active user holds a specific Spatie web-guard permission without throwing when unseeded.
     */
    private function hasPermission(User $user, PermissionName $permission): bool
    {
        return $user->isActive() && $user->checkPermissionTo($permission, 'web');
    }
}
