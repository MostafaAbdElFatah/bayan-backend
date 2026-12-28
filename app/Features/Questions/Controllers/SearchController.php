<?php

declare(strict_types=1);

namespace App\Features\Questions\Controllers;

use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Resources\QuestionSummaryResource;
use App\Features\Questions\Services\SearchKnowledgeBaseService;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SearchController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly SearchKnowledgeBaseService $searchKnowledgeBaseService,
    ) {}

    /**
     * Execute a 4-vector search across approved content strictly in the active language.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);
        $activeLanguageId = $activeLanguage['id'] ?? null;
        $filters = SearchFilterData::fromRequest(
            $request,
            $activeLanguageId ?? 0,
            $this->paginationResolver,
        );

        $results = $this->searchKnowledgeBaseService->search($filters);

        return QuestionSummaryResource::collectionForLanguage($results, $activeLanguageId)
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
}
