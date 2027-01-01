<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Questions\Actions\SyncRelatedQuestions;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Requests\LinkRelatedQuestionRequest;
use App\Features\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminRelatedQuestionController
{
    /**
     * Link two questions as a canonical bidirectional pair (`POST /api/v1/admin/questions/{question}/related/{relatedQuestion?}`).
     */
    public function store(
        LinkRelatedQuestionRequest $request,
        Question $question,
        SyncRelatedQuestions $syncRelatedQuestions,
        ?Question $relatedQuestion = null,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $targetRelated = $relatedQuestion instanceof Question
            ? $relatedQuestion
            : Question::query()->findOrFail((int) $request->validated('related_question_id'));

        $pair = $syncRelatedQuestions->link($actor, $question, $targetRelated);

        return response()->json([
            'data' => [
                'question_id' => $pair->question_id,
                'related_question_id' => $pair->related_question_id,
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Unlink a canonical bidirectional related-question pair (`DELETE /api/v1/admin/questions/{question}/related/{relatedQuestion}`).
     */
    public function destroy(
        Request $request,
        Question $question,
        Question $relatedQuestion,
        SyncRelatedQuestions $syncRelatedQuestions,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $syncRelatedQuestions->unlink($actor, $question, $relatedQuestion);

        return response()->noContent();
    }
}
