<?php

declare(strict_types=1);

namespace App\Features\Comments\Actions;

use App\Features\Comments\Models\Comment;
use App\Features\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SoftDeleteComment
{
    /**
     * Soft-delete a comment while preserving its immutable version history.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException<Comment>
     */
    public function handle(User $actor, Comment $comment): void
    {
        DB::transaction(static function () use ($actor, $comment): void {
            $lockedComment = Comment::query()
                ->withTrashed()
                ->whereKey($comment->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedComment instanceof Comment || $lockedComment->trashed()) {
                throw (new ModelNotFoundException)->setModel(Comment::class, [$comment->id]);
            }

            Gate::forUser($actor)->authorize('delete', $lockedComment);

            $lockedComment->delete();
            $comment->setRawAttributes($lockedComment->getAttributes(), true);
        });
    }
}
