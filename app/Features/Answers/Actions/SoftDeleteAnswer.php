<?php

declare(strict_types=1);

namespace App\Features\Answers\Actions;

use App\Features\Answers\Models\Answer;
use App\Features\Users\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SoftDeleteAnswer
{
    /**
     * Soft-delete an answer while preserving immutable translation, methodology step, and version history.
     *
     * Authorized for unapproved answer owners holding `answers.submit` or moderators holding `answers.moderate`.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException<Answer>
     */
    public function handle(User $actor, Answer $answer): void
    {
        DB::transaction(static function () use ($actor, $answer): void {
            $lockedAnswer = Answer::query()
                ->withTrashed()
                ->whereKey($answer->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedAnswer instanceof Answer || $lockedAnswer->trashed()) {
                throw (new ModelNotFoundException)->setModel(Answer::class, [$answer->id]);
            }

            Gate::forUser($actor)->authorize('delete', $lockedAnswer);

            $lockedAnswer->delete();
            $answer->setRawAttributes($lockedAnswer->getAttributes(), true);
        });
    }
}
