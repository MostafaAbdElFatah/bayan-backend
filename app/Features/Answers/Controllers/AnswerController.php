<?php

declare(strict_types=1);

namespace App\Features\Answers\Controllers;

use App\Features\Answers\Actions\PublishOfficialAnswer;
use App\Features\Answers\Actions\SoftDeleteAnswer;
use App\Features\Answers\Actions\SubmitAnswer;
use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Requests\StoreAnswerRequest;
use App\Features\Answers\Resources\AnswerResource;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

class AnswerController
{
    /**
     * Submit a pending community answer or directly publish an official answer when authorized.
     */
    public function store(
        StoreAnswerRequest $request,
        Question $question,
        SubmitAnswer $submitAnswer,
        PublishOfficialAnswer $publishOfficialAnswer,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /**
         * @var array{
         *     language_id: int|string,
         *     short_answer: string,
         *     detailed_answer: string,
         *     category_ids?: array<int, int|string>,
         *     steps?: array<int, array{
         *         step_order: int|string,
         *         methodology_type: MethodologyType|int|string,
         *         name: string,
         *         description: string,
         *     }>|null,
         *     publish_immediately?: bool,
         * } $validated
         */
        $validated = $request->validated();

        $answer = $request->shouldPublishImmediately()
            ? $publishOfficialAnswer->handle($actor, $question, $validated)
            : $submitAnswer->handle($actor, $question, $validated);

        $answer->loadMissing(['author:id,name', 'translations.language', 'methodologySteps.translations']);

        return (new AnswerResource($answer))
            ->withActiveLanguage((int) $validated['language_id'])
            ->response($request)
            ->setStatusCode(HttpResponse::HTTP_CREATED);
    }

    /**
     * Soft-delete an unapproved own answer or any answer when the actor holds answers.moderate.
     */
    public function destroy(
        Request $request,
        Answer $answer,
        SoftDeleteAnswer $softDeleteAnswer,
    ): HttpResponse {
        /** @var User $actor */
        $actor = $request->user();

        $softDeleteAnswer->handle($actor, $answer);

        return response()->noContent();
    }
}
