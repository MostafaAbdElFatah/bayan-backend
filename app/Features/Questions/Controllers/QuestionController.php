<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Resources\QuestionDetailResource;
use App\Features\Questions\Resources\QuestionSummaryResource;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Questions\Services\SearchKnowledgeBaseService;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestionController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly SearchKnowledgeBaseService $searchKnowledgeBaseService,
        private readonly PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Browse paginated published questions strictly having an approved translation in the active language.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;
        $requestFilters = SearchFilterData::fromRequest(
            $request,
            $activeLanguageId ?? 0,
            $this->paginationResolver,
        );

        $browseFilters = new SearchFilterData(
            q: null,
            languageId: $requestFilters->languageId,
            categorySlug: $requestFilters->categorySlug,
            tagSlug: $requestFilters->tagSlug,
            sort: $requestFilters->sort,
            perPage: $requestFilters->perPage,
        );

        $questions = $this->searchKnowledgeBaseService->search($browseFilters);

        return QuestionSummaryResource::collectionForLanguage($questions, $activeLanguageId)
            ->additional([
                'meta' => [
                    'active_language' => $activeLanguage !== null ? [
                        'code' => $activeLanguage['code'],
                        'direction' => $activeLanguage['direction'],
                        'is_default' => $activeLanguage['is_default'],
                    ] : null,
                ],
            ]);
    }

    /**
     * Display a published question with approved answers, ordered steps, related questions, comments, and Q3 fallback.
     */
    public function show(Request $request, Question $question): QuestionDetailResource
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;

        $displayedTranslation = $this->publishedQuestionDetailService->resolveDisplayableTranslation(
            $question,
            $activeLanguageId,
        );
        abort_if($displayedTranslation === null, 404);

        $this->publishedQuestionDetailService->loadCoreDetailRelations($question, $displayedTranslation);
        $this->publishedQuestionDetailService->loadRelatedQuestions($question, $displayedTranslation);
        $this->publishedQuestionDetailService->loadComments($question);

        return (new QuestionDetailResource($question))
            ->withActiveLanguagePayload($activeLanguage);
    }
}
