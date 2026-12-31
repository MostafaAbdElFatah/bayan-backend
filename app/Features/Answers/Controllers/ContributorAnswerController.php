<?php

declare(strict_types=1);

namespace App\Features\Answers\Controllers;

use App\Features\Answers\Actions\PublishOfficialAnswer;
use App\Features\Answers\Actions\SoftDeleteAnswer;
use App\Features\Answers\Actions\SubmitAnswer;
use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Requests\StoreAnswerRequest;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Localization\TranslationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ContributorAnswerController
{
    public function __construct(
        private readonly TranslationService $translator,
    ) {}

    /**
     * Store a pending community answer or directly publish an official answer over web/Inertia.
     */
    public function store(
        StoreAnswerRequest $request,
        Question $question,
        SubmitAnswer $submitAnswer,
        PublishOfficialAnswer $publishOfficialAnswer,
    ): RedirectResponse {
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

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate(
                $answer->status === ContentStatus::Approved ? 'answers.approved' : 'answers.created',
            ),
        ]);

        return to_route('questions.show', ['question' => $question->id]);
    }

    /**
     * Soft-delete an unapproved own answer or moderated answer over web/Inertia.
     */
    public function destroy(
        Request $request,
        Answer $answer,
        SoftDeleteAnswer $softDeleteAnswer,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $questionId = $answer->question_id;

        $softDeleteAnswer->handle($actor, $answer);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('answers.deleted'),
        ]);

        return back(fallback: route('questions.show', ['question' => $questionId]));
    }
}
