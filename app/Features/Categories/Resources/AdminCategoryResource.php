<?php

declare(strict_types=1);

namespace App\Features\Categories\Resources;

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * @mixin Category
 */
final class AdminCategoryResource extends LocalizedJsonResource
{
    /**
     * Transform the category with all localized translations for administrative management.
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
        $activeTranslation = $resolved instanceof CategoryTranslation ? $resolved : null;

        /** @var list<array{id: int, language_id: int, name: string, description: string|null, status: string}> $translations */
        $translations = [];

        if ($this->resource->relationLoaded('translations')) {
            /** @var Collection<int, CategoryTranslation> $loadedTranslations */
            $loadedTranslations = $this->resource->getRelation('translations');

            foreach ($loadedTranslations as $item) {
                $translations[] = [
                    'id' => $item->id,
                    'language_id' => $item->language_id,
                    'name' => $item->name,
                    'description' => $item->description,
                    'status' => $item->status->wireValue(),
                ];
            }
        }

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'type' => $this->type->value,
            'slug' => $this->slug,
            'name' => $activeTranslation !== null
                ? $activeTranslation->name
                : ($translations[0]['name'] ?? null),
            'description' => $activeTranslation !== null
                ? $activeTranslation->description
                : ($translations[0]['description'] ?? null),
            'translations' => $translations,
            'children' => $this->whenLoaded(
                'children',
                fn () => self::collectionForLanguage(
                    $this->resource->getRelation('children'),
                    $effectiveLanguageId,
                    true,
                ),
            ),
        ];
    }
}
