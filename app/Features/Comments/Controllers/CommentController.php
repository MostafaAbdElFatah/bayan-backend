<?php

declare(strict_types=1);

namespace App\Features\Comments\Controllers;

use App\Features\Comments\Actions\CreateComment;
use App\Features\Comments\Actions\SoftDeleteComment;
use App\Features\Comments\Actions\UpdateComment;
use App\Features\Comments\Models\Comment;
use App\Features\Comments\Requests\StoreCommentRequest;
use App\Features\Comments\Requests\UpdateCommentRequest;
use App\Features\Comments\Resources\CommentResource;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

class CommentController
{
    /**
     * Store a newly created comment on a published question.
     */
    public function store(
        StoreCommentRequest $request,
        Question $question,
        CreateComment $createComment,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{language_code: string, body: string} $validated */
        $validated = $request->validated();

        $comment = $createComment->handle($actor, $question, $validated);

        return (new CommentResource($comment))
            ->response($request)
            ->setStatusCode(HttpResponse::HTTP_CREATED);
    }

    /**
     * Update an existing comment and record a sequential revision snapshot.
     */
    public function update(
        UpdateCommentRequest $request,
        Comment $comment,
        UpdateComment $updateComment,
    ): CommentResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{language_code?: string, body: string} $validated */
        $validated = $request->validated();

        $updatedComment = $updateComment->handle($actor, $comment, $validated);

        return new CommentResource($updatedComment);
    }

    /**
     * Soft-delete a comment owned by the actor or moderated by comments.moderate.
     */
    public function destroy(
        Request $request,
        Comment $comment,
        SoftDeleteComment $softDeleteComment,
    ): HttpResponse {
        /** @var User $actor */
        $actor = $request->user();

        $softDeleteComment->handle($actor, $comment);

        return response()->noContent();
    }
}
