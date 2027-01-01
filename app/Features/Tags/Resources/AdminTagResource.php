<?php

declare(strict_types=1);

namespace App\Features\Tags\Resources;

use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * @mixin Tag
 */
final class AdminTagResource extends LocalizedJsonResource
{
    /**
     * Transform the tag with all localized translations for administrative management.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguageId($request);
        $resolved = $this->resolveApprovedTranslation(
            $effectiveLanguageId,
            fallbackToDefaultLanguage: true,
        );
        $activeTranslation = $resolved instanceof TagTranslation ? $resolved : null;

        /** @var list<array{id: int, language_id: int, name: string, status: string}> $translations */
        $translations = [];

        if ($this->resource->relationLoaded('translations')) {
            /** @var Collection<int, TagTranslation> $loadedTranslations */
            $loadedTranslations = $this->resource->getRelation('translations');

            foreach ($loadedTranslations as $item) {
                $translations[] = [
                    'id' => $item->id,
                    'language_id' => $item->language_id,
                    'name' => $item->name,
                    'status' => $item->status->wireValue(),
                ];
            }
        }

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $activeTranslation !== null
                ? $activeTranslation->name
                : ($translations[0]['name'] ?? null),
            'translations' => $translations,
        ];
    }
}
