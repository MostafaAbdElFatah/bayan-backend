<?php

declare(strict_types=1);

namespace App\Features\Languages\Observers;

use App\Features\Languages\Models\Language;
use App\Shared\Localization\AvailableLanguageProvider;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Invalidate the active languages cache whenever language records change after transaction commit.
 */
final readonly class LanguageObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(
        private AvailableLanguageProvider $availableLanguageProvider,
    ) {}

    /**
     * Handle the Language "saved" event (covers create, update, activation, deactivation, and default changes).
     */
    public function saved(Language $language): void
    {
        $this->availableLanguageProvider->clearCache();
    }

    /**
     * Handle the Language "deleted" event.
     */
    public function deleted(Language $language): void
    {
        $this->availableLanguageProvider->clearCache();
    }
}
