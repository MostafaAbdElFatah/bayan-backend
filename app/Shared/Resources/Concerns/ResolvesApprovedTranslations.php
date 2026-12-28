<?php

declare(strict_types=1);

namespace App\Shared\Resources\Concerns;

use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Reusable approved-translation selection using an explicitly supplied active language ID.
 *
 * Never accesses the HTTP Request, Service Container, or database directly.
 */
trait ResolvesApprovedTranslations
{
    /**
     * Resolve the approved translation for the target language from an already-loaded relationship.
     */
    protected function resolveApprovedTranslation(
        ?int $activeLanguageId = null,
        string $relation = 'translations',
    ): ?Model {
        if (
            ! $this->resource instanceof Model ||
            ! $this->resource->relationLoaded($relation)
        ) {
            return null;
        }

        $translations = $this->resource->getRelation($relation);

        if (! is_iterable($translations)) {
            return null;
        }

        foreach ($translations as $translation) {
            if (
                ! $translation instanceof Model ||
                $translation->getAttribute('status') !== ContentStatus::Approved ||
                (
                    $activeLanguageId !== null &&
                    (int) $translation->getAttribute('language_id') !== $activeLanguageId
                )
            ) {
                continue;
            }

            return $translation;
        }

        return null;
    }
}
