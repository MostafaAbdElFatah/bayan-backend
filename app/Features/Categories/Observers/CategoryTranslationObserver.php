<?php

declare(strict_types=1);

namespace App\Features\Categories\Observers;

use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Invalidate cached question category trees whenever category translations change after commit.
 */
final readonly class CategoryTranslationObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Handle the CategoryTranslation "saved" event.
     */
    public function saved(CategoryTranslation $translation): void
    {
        if ($translation->wasChanged('language_id')) {
            $this->publishedQuestionDetailService->clearQuestionCategoryCache();

            return;
        }

        $this->publishedQuestionDetailService->clearQuestionCategoryCache($translation->language_id);
    }

    /**
     * Handle the CategoryTranslation "deleted" event.
     */
    public function deleted(CategoryTranslation $translation): void
    {
        $this->publishedQuestionDetailService->clearQuestionCategoryCache($translation->language_id);
    }
}
