


<?php

declare(strict_types=1);

namespace App\Features\Questions\Actions;

use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class SoftDeleteQuestion
{
    /**
     * Soft-delete a question while preserving immutable translation, answer, comment, and version history.
     *
     * Locks the question row inside a transaction to prevent concurrent answer-creation races, throwing
     * QuestionHasAnswersDeletionException (HTTP 409) when any answer exists unless the actor holds
     * `questions.moderate` authority.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException<Question>
     * @throws QuestionHasAnswersDeletionException
     */
    public function handle(User $actor, Question $question): void
    {
        DB::transaction(static function () use ($actor, $question): void {
            $lockedQuestion = Question::query()
                ->withTrashed()
                ->whereKey($question->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedQuestion instanceof Question || $lockedQuestion->trashed()) {
                throw (new ModelNotFoundException)->setModel(Question::class, [$question->id]);
            }

            if (! Gate::forUser($actor)->allows('moderate', $lockedQuestion)) {
                if (
                    ! $actor->isActive()
                    || $lockedQuestion->user_id !== $actor->id
                    || ! $actor->checkPermissionTo(PermissionName::QuestionsSubmit, 'web')
                ) {
                    throw new AuthorizationException;
                }

                if ($lockedQuestion->answers()->withTrashed()->exists()) {
                    throw new QuestionHasAnswersDeletionException($lockedQuestion->id);
                }
            }

            $lockedQuestion->delete();
            $question->setRawAttributes($lockedQuestion->getAttributes(), true);
        });
    }
}
