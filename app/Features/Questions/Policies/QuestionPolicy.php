<?php

declare(strict_types=1);

namespace App\Features\Questions\Policies;

use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use Illuminate\Auth\Access\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class QuestionPolicy
{
    /**
     * Determine whether any visitor (including Guests) can browse public questions.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the visitor can view a specific question.
     */
    public function view(?User $user, Question $question): bool
    {
        if ($question->trashed()) {
            return false;
        }

        if ($question->status === ContentStatus::Approved) {
            return true;
        }

        if ($user === null || ! $user->isActive()) {
            return false;
        }

        return $question->user_id === $user->id
            || $this->hasPermission($user, PermissionName::QuestionsModerate);
    }

    /**
     * Determine whether the user can submit or publish a new question.
     */
    public function create(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::QuestionsSubmit)
            || $this->hasPermission($user, PermissionName::QuestionsPublish);
    }

    /**
     * Determine whether the user can directly publish an approved question without moderation queueing.
     */
    public function publish(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::QuestionsPublish);
    }

    /**
     * Determine whether the user can moderate (approve or reject) question submissions.
     */
    public function moderate(User $user, ?Question $question = null): bool
    {
        if ($question !== null && $question->trashed()) {
            return false;
        }

        return $this->hasPermission($user, PermissionName::QuestionsModerate);
    }

    /**
     * Determine whether the user can update or propose an edit to the question.
     */
    public function update(User $user, Question $question): bool
    {
        if ($question->trashed() || ! $user->isActive()) {
            return false;
        }

        if ($this->hasPermission($user, PermissionName::QuestionsModerate)) {
            return true;
        }

        return $question->user_id === $user->id
            && (
                $this->hasPermission($user, PermissionName::QuestionsSubmit)
                || $this->hasPermission($user, PermissionName::VersionsPropose)
            );
    }

    /**
     * Determine whether the user can soft-delete the question.
     *
     * Moderators (questions.moderate) can soft-delete any non-trashed question; contributors
     * can soft-delete only their own unanswered questions, surfacing a 409 QUESTION_HAS_ANSWERS
     * conflict when any answer (including pending, rejected, or soft-deleted) exists.
     */
    public function delete(User $user, Question $question): Response
    {
        if ($question->trashed() || ! $user->isActive()) {
            return Response::deny();
        }

        if ($this->hasPermission($user, PermissionName::QuestionsModerate)) {
            return Response::allow();
        }

        if ($question->user_id !== $user->id || ! $this->hasPermission($user, PermissionName::QuestionsSubmit)) {
            return Response::deny();
        }

        if ($question->answers()->withTrashed()->exists()) {
            return $this->answeredQuestionDeletionConflictResponse($question);
        }

        return Response::allow();
    }

    /**
     * Check whether an active user holds a specific Spatie web-guard permission without throwing when unseeded.
     */
    private function hasPermission(User $user, PermissionName $permission): bool
    {
        return $user->isActive() && $user->checkPermissionTo($permission, 'web');
    }

    /**
     * Build a 409 Conflict denial response whose authorize() hook surfaces QuestionHasAnswersDeletionException.
     */
    private function answeredQuestionDeletionConflictResponse(Question $question): Response
    {
        $exception = new QuestionHasAnswersDeletionException($question->id);

        return (new class($question->id, $exception->getMessage(), QuestionHasAnswersDeletionException::ERROR_CODE) extends Response
        {
            public function __construct(
                private readonly ?int $questionId,
                string $message,
                string $code,
            ) {
                parent::__construct(false, $message, $code);
            }

            public function authorize(): Response
            {
                throw new QuestionHasAnswersDeletionException($this->questionId);
            }
        })->withStatus(HttpResponse::HTTP_CONFLICT);
    }
}
