<?php

declare(strict_types=1);

namespace App\Features\Categories\Observers;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Invalidate cached question category trees whenever question category hierarchy records change after commit.
 */
final readonly class CategoryObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Handle the Category "saved" event.
     */
    public function saved(Category $category): void
    {
        if ($category->type === CategoryType::Question || $category->wasChanged('type')) {
            $this->publishedQuestionDetailService->clearQuestionCategoryCache();
        }
    }

    /**
     * Handle the Category "deleted" event.
     */
    public function deleted(Category $category): void
    {
        if ($category->type === CategoryType::Question) {
            $this->publishedQuestionDetailService->clearQuestionCategoryCache();
        }
    }
}
