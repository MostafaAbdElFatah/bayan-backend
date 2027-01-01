<?php

declare(strict_types=1);

namespace App\Features\Categories\Controllers;

use App\Features\Categories\Services\TaxonomyGovernanceOverviewService;
use App\Features\Users\Models\User;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaxonomyManagementController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly TaxonomyGovernanceOverviewService $overviewService,
    ) {}

    /**
     * Render the Inertia Languages, Categories, Tags & Related Questions governance page (`GET /admin/taxonomy`).
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $capabilities = $this->overviewService->resolveCapabilities($actor);

        abort_unless(
            $capabilities['canManageLanguages']
            || $capabilities['canManageCategories']
            || $capabilities['canManageTags']
            || $capabilities['canManageRelatedQuestions'],
            403,
        );

        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        return Inertia::render('admin/taxonomy/index', [
            'languages' => $this->overviewService->listAllLanguages(),
            'categories' => $capabilities['canManageCategories']
                ? $this->overviewService->listCategories($activeLanguageId)
                : [],
            'tags' => $capabilities['canManageTags']
                ? $this->overviewService->listTags($activeLanguageId)
                : [],
            'relatedQuestions' => $capabilities['canManageRelatedQuestions']
                ? $this->overviewService->listRelatedQuestionPairs($activeLanguageId)
                : [],
            'questionOptions' => $capabilities['canManageRelatedQuestions']
                ? $this->overviewService->listQuestionOptions($activeLanguageId)
                : [],
            'capabilities' => $capabilities,
        ]);
    }
}
