<?php

declare(strict_types=1);

namespace App\Features\Comments\Policies;

use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use Illuminate\Auth\Access\Response;

final class CommentPolicy
{
    /**
     * Determine whether any visitor (including Guests) can list comments on published questions.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the visitor can view a specific comment.
     */
    public function view(?User $user, Comment $comment): bool
    {
        if ($comment->trashed()) {
            return false;
        }

        $question = $comment->question;

        if ($question === null || $question->trashed()) {
            return false;
        }

        if ($question->status === ContentStatus::Approved) {
            return true;
        }

        if ($user === null || ! $user->isActive()) {
            return false;
        }

        return $comment->user_id === $user->id
            || $question->user_id === $user->id
            || $this->hasPermission($user, PermissionName::CommentsModerate)
            || $this->hasPermission($user, PermissionName::QuestionsModerate);
    }

    /**
     * Determine whether the user can create a comment, optionally scoped to a target question.
     *
     * Soft-deleted or unapproved third-party questions deny as 404 Not Found to prevent leaking draft existence.
     */
    public function create(User $user, ?Question $question = null): Response
    {
        if (! $this->hasPermission($user, PermissionName::CommentsCreate)) {
            return Response::deny();
        }

        if ($question === null) {
            return Response::allow();
        }

        if ($question->trashed()) {
            return Response::denyAsNotFound();
        }

        if ($question->status !== ContentStatus::Approved) {
            $canInspectUnapprovedQuestion = $question->user_id === $user->id
                || $this->hasPermission($user, PermissionName::QuestionsModerate);

            return $canInspectUnapprovedQuestion
                ? Response::deny()
                : Response::denyAsNotFound();
        }

        return Response::allow();
    }

    /**
     * Determine whether the user can update a comment (comment author with comments.create, or comments.moderate).
     */
    public function update(User $user, Comment $comment): bool
    {
        if ($comment->trashed() || ! $user->isActive()) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::CommentsModerate)) {
            return true;
        }

        return $comment->user_id === $user->id
            && $this->hasPermission($user, PermissionName::CommentsCreate);
    }

    /**
     * Determine whether the user can soft-delete a comment (comment author with comments.create, or comments.moderate).
     */
    public function delete(User $user, Comment $comment): bool
    {
        if ($comment->trashed() || ! $user->isActive()) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::CommentsModerate)) {
            return true;
        }

        return $comment->user_id === $user->id
            && $this->hasPermission($user, PermissionName::CommentsCreate);
    }

    /**
     * Determine whether the user holds administrative comment moderation capability.
     */
    public function moderate(User $user, ?Comment $comment = null): bool
    {
        if ($comment !== null && $comment->trashed()) {
            return false;
        }

        return $this->hasPermission($user, PermissionName::CommentsModerate);
    }

    /**
     * Check whether an active user holds a specific Spatie web-guard permission without throwing when unseeded.
     */
    private function hasPermission(User $user, PermissionName $permission): bool
    {
        return $user->isActive() && $user->checkPermissionTo($permission, 'web');
    }
}
