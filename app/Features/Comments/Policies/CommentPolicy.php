<?php

declare(strict_types=1);

namespace App\Features\Comments\Policies;

use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksResourceAvailability;
use App\Shared\Authorization\Concerns\ChecksResourceOwnership;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use Illuminate\Auth\Access\Response;

final class CommentPolicy
{
    use ChecksResourceAvailability;
    use ChecksResourceOwnership;
    use ChecksUserPermissions;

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
        if ($this->isSoftDeleted($comment)) {
            return false;
        }

        $question = $comment->question;

        if (! $this->isResourceAvailable($question)) {
            return false;
        }

        if ($question->status === ContentStatus::Approved) {
            return true;
        }

        if (! $this->isActiveUser($user)) {
            return false;
        }

        return $this->isOwnedBy($comment, $user)
            || $this->isOwnedBy($question, $user)
            || $this->hasAnyPermission($user, [
                PermissionName::CommentsModerate,
                PermissionName::QuestionsModerate,
            ]);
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

        if ($this->isSoftDeleted($question)) {
            return Response::denyAsNotFound();
        }

        if ($question->status !== ContentStatus::Approved) {
            $canInspectUnapprovedQuestion = $this->isOwnedBy($question, $user)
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
        if ($this->isSoftDeleted($comment) || ! $this->isActiveUser($user)) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::CommentsModerate)) {
            return true;
        }

        return $this->isOwnedBy($comment, $user)
            && $this->hasPermission($user, PermissionName::CommentsCreate);
    }

    /**
     * Determine whether the user can soft-delete a comment (comment author with comments.create, or comments.moderate).
     */
    public function delete(User $user, Comment $comment): bool
    {
        if ($this->isSoftDeleted($comment) || ! $this->isActiveUser($user)) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::CommentsModerate)) {
            return true;
        }

        return $this->isOwnedBy($comment, $user)
            && $this->hasPermission($user, PermissionName::CommentsCreate);
    }

    /**
     * Determine whether the user holds administrative comment moderation capability.
     */
    public function moderate(User $user, ?Comment $comment = null): bool
    {
        if ($comment !== null && $this->isSoftDeleted($comment)) {
            return false;
        }

        return $this->hasPermission($user, PermissionName::CommentsModerate);
    }
}
