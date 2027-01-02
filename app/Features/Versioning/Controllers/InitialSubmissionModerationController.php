<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Answers\Actions\ApproveAnswer;
use App\Features\Answers\Actions\RejectAnswer;
use App\Features\Answers\Models\Answer;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Rules\MatchingCategoryType;
use App\Features\Questions\Actions\ApproveQuestion;
use App\Features\Questions\Actions\RejectQuestion;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Requests\ApproveInitialAnswerRequest;
use App\Features\Versioning\Requests\RejectSubmissionRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InitialSubmissionModerationController
{
    /**
     * Approve a pending initial question submission with optional taxonomy and language overrides.
     */
    public function approveQuestion(
        Request $request,
        Question $question,
        ApproveQuestion $approveQuestion,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        /**
         * @var array{
         *     category_ids?: array<int, int|string>,
         *     tag_ids?: array<int, int|string>,
         *     language_id?: int|string|null,
         * } $validated
         */
        $validated = $request->validate([
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer',
                'distinct',
                new MatchingCategoryType(CategoryType::Question),
            ],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('tags', 'id'),
            ],
            'language_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('languages', 'id')->where(
                    static fn (Builder $query): Builder => $query->where('is_active', true),
                ),
            ],
        ]);

        $approved = $approveQuestion->handle($actor, $question, $validated);

        return response()->json([
            'data' => [
                'id' => $approved->id,
                'status' => $approved->status->wireValue(),
                'reviewed_by' => $approved->reviewed_by,
                'reviewed_at' => $approved->reviewed_at?->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * Reject a pending initial question submission with mandatory reviewer feedback.
     */
    public function rejectQuestion(
        RejectSubmissionRequest $request,
        Question $question,
        RejectQuestion $rejectQuestion,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $rejected = $rejectQuestion->handle(
            $actor,
            $question,
            $request->commentType(),
            (string) $request->validated('body'),
        );

        return response()->json([
            'data' => [
                'id' => $rejected->id,
                'status' => $rejected->status->wireValue(),
                'reviewed_by' => $rejected->reviewed_by,
                'reviewed_at' => $rejected->reviewed_at?->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * Approve a pending initial answer submission after optionally attaching methodology steps and enforcing Q5.
     */
    public function approveAnswer(
        ApproveInitialAnswerRequest $request,
        Answer $answer,
        ApproveAnswer $approveAnswer,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /**
         * @var array{
         *     language_id?: int|string|null,
         *     steps?: array<int, array{
         *         step_order: int|string,
         *         methodology_type: int|string,
         *         name: string,
         *         description: string,
         *     }>|null,
         * } $validated
         */
        $validated = $request->validated();
        $approved = $approveAnswer->handle($actor, $answer, $validated);

        return response()->json([
            'data' => [
                'id' => $approved->id,
                'question_id' => $approved->question_id,
                'status' => $approved->status->wireValue(),
                'reviewed_by' => $approved->reviewed_by,
                'reviewed_at' => $approved->reviewed_at?->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * Reject a pending initial answer submission with mandatory reviewer feedback.
     */
    public function rejectAnswer(
        RejectSubmissionRequest $request,
        Answer $answer,
        RejectAnswer $rejectAnswer,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $rejected = $rejectAnswer->handle(
            $actor,
            $answer,
            $request->commentType(),
            (string) $request->validated('body'),
        );

        return response()->json([
            'data' => [
                'id' => $rejected->id,
                'question_id' => $rejected->question_id,
                'status' => $rejected->status->wireValue(),
                'reviewed_by' => $rejected->reviewed_by,
                'reviewed_at' => $rejected->reviewed_at?->toIso8601ZuluString(),
            ],
        ]);
    }
}
