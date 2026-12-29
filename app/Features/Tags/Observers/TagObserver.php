<?php

declare(strict_types=1);

namespace App\Features\Tags\Observers;

use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Tags\Models\Tag;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Invalidate cached tag filter options whenever tag records change after commit.
 */
final readonly class TagObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Handle the Tag "saved" event.
     */
    public function saved(Tag $tag): void
    {
        $this->publishedQuestionDetailService->clearTagFilterCache();
    }

    /**
     * Handle the Tag "deleted" event.
     */
    public function deleted(Tag $tag): void
    {
        $this->publishedQuestionDetailService->clearTagFilterCache();
    }
}
