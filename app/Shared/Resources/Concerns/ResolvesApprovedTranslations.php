<?php

declare(strict_types=1);

namespace App\Shared\Resources\Concerns;

use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait ResolvesApprovedTranslations
{
    /**
     * Resolve the approved translation for the active request language
     * using an already-loaded relationship.
     */
    protected function resolveApprovedTranslation(
        Request $request,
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

        $activeLanguageId = $this->resolveActiveLanguageId($request);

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

    /**
     * Resolve the active language ID from request attributes.
     */
    private function resolveActiveLanguageId(Request $request): ?int
    {
        $active = $request->attributes->get(
            ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE
        );

        $id = is_array($active) ? ($active['id'] ?? null) : null;

        return is_int($id) && $id > 0 ? $id : null;
    }
}
