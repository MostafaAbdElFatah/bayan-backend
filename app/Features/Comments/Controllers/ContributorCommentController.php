<?php

declare(strict_types=1);

namespace App\Features\Comments\Controllers;

use App\Features\Comments\Actions\CreateComment;
use App\Features\Comments\Actions\SoftDeleteComment;
use App\Features\Comments\Actions\UpdateComment;
use App\Features\Comments\Models\Comment;
use App\Features\Comments\Requests\StoreCommentRequest;
use App\Features\Comments\Requests\UpdateCommentRequest;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Localization\TranslationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ContributorCommentController
{
    public function __construct(
        private readonly TranslationService $translator,
    ) {}

    /**
     * Store a newly created comment on a published question over web/Inertia.
     */
    public function store(
        StoreCommentRequest $request,
        Question $question,
        CreateComment $createComment,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{language_code: string, body: string} $validated */
        $validated = $request->validated();

        $createComment->handle($actor, $question, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('comments.created'),
        ]);

        return to_route('questions.show', ['question' => $question->id]);
    }

    /**
     * Update an existing comment over web/Inertia.
     */
    public function update(
        UpdateCommentRequest $request,
        Comment $comment,
        UpdateComment $updateComment,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{language_code?: string, body: string} $validated */
        $validated = $request->validated();

        $updatedComment = $updateComment->handle($actor, $comment, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('comments.updated'),
        ]);

        return to_route('questions.show', ['question' => $updatedComment->question_id]);
    }

    /**
     * Soft-delete a comment over web/Inertia.
     */
    public function destroy(
        Request $request,
        Comment $comment,
        SoftDeleteComment $softDeleteComment,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $questionId = $comment->question_id;

        $softDeleteComment->handle($actor, $comment);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('comments.deleted'),
        ]);

        return to_route('questions.show', ['question' => $questionId]);
    }
}
