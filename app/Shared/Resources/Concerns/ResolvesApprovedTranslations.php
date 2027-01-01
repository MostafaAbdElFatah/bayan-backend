<?php

declare(strict_types=1);

namespace App\Shared\Resources\Concerns;

use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Reusable approved-translation selection using an explicit active language ID or request attribute context.
 *
 * Never accesses the Service Container or database directly.
 */
trait ResolvesApprovedTranslations
{
    /**
     * Resolve the approved translation for the target language from an already-loaded relationship.
     */
    protected function resolveApprovedTranslation(
        Request|int|null $activeLanguage = null,
        string $relation = 'translations',
        bool $fallbackToDefaultLanguage = false,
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

        $activeLanguageId = $this->normalizeActiveLanguageId($activeLanguage);
        $defaultFallback = null;

        foreach ($translations as $translation) {
            if (
                ! $translation instanceof Model ||
                $translation->getAttribute('status') !== ContentStatus::Approved
            ) {
                continue;
            }

            if (
                $activeLanguageId === null ||
                (int) $translation->getAttribute('language_id') === $activeLanguageId
            ) {
                return $translation;
            }

            if (
                $fallbackToDefaultLanguage &&
                $defaultFallback === null &&
                $translation->relationLoaded('language')
            ) {
                $language = $translation->getRelation('language');

                if ($language instanceof Model && $language->getAttribute('is_default') === true) {
                    $defaultFallback = $translation;
                }
            }
        }

        return $defaultFallback;
    }

    /**
     * Normalize an explicit language ID or incoming HTTP Request into a positive language ID or null.
     */
    protected function normalizeActiveLanguageId(Request|int|null $activeLanguage): ?int
    {
        if (is_int($activeLanguage)) {
            return $activeLanguage > 0 ? $activeLanguage : null;
        }

        if ($activeLanguage instanceof Request) {
            $payload = $activeLanguage->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);
            $id = is_array($payload) ? ($payload['id'] ?? null) : null;

            return is_int($id) && $id > 0 ? $id : null;
        }

        return null;
    }
}
