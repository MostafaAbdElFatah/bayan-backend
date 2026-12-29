<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Questions\Actions\SoftDeleteQuestion;
use App\Features\Questions\Actions\SubmitQuestion;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Requests\StoreQuestionRequest;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Localization\TranslationService;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ContributorQuestionController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PublishedQuestionDetailService $publishedQuestionDetailService,
        private readonly TranslationService $translator,
    ) {}

    /**
     * Render the Inertia contributor question submission page.
     */
    public function create(Request $request): Response
    {
        Gate::authorize('create', Question::class);

        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        return Inertia::render('questions/create', [
            'languages' => $this->publishedQuestionDetailService->getActiveLanguageOptions(),
            'questionCategories' => $this->publishedQuestionDetailService->getQuestionCategoryTree($activeLanguageId),
            'tags' => $this->publishedQuestionDetailService->getTagFilterOptions($activeLanguageId),
        ]);
    }

    /**
     * Store a newly submitted contributor question over web/Inertia.
     */
    public function store(
        StoreQuestionRequest $request,
        SubmitQuestion $submitQuestion,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{language_id: int, title: string, body: string, category_ids?: array<int, int|string>, tag_ids?: array<int, int|string>, publish_immediately?: bool} $validated */
        $validated = $request->validated();

        $question = $submitQuestion->handle($actor, $validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('questions.created'),
        ]);

        if ($question->status === ContentStatus::Approved) {
            return to_route('questions.show', ['question' => $question->id]);
        }

        return to_route('questions.index');
    }

    /**
     * Soft-delete an unanswered own question or moderated question over web/Inertia.
     */
    public function destroy(
        Request $request,
        Question $question,
        SoftDeleteQuestion $softDeleteQuestion,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $softDeleteQuestion->handle($actor, $question);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('questions.deleted'),
        ]);

        return to_route('questions.index');
    }
}
