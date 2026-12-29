<?php

declare(strict_types=1);

namespace App\Features\Tags\Observers;

use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Tags\Models\TagTranslation;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Invalidate cached tag filter options whenever tag translations change after commit.
 */
final readonly class TagTranslationObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private PublishedQuestionDetailService $publishedQuestionDetailService,
    ) {}

    /**
     * Handle the TagTranslation "saved" event.
     */
    public function saved(TagTranslation $translation): void
    {
        if ($translation->wasChanged('language_id')) {
            $this->publishedQuestionDetailService->clearTagFilterCache();

            return;
        }

        $this->publishedQuestionDetailService->clearTagFilterCache($translation->language_id);
    }

    /**
     * Handle the TagTranslation "deleted" event.
     */
    public function deleted(TagTranslation $translation): void
    {
        $this->publishedQuestionDetailService->clearTagFilterCache($translation->language_id);
    }
}
