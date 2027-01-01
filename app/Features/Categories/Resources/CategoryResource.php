<?php

declare(strict_types=1);

namespace App\Features\Categories\Resources;

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Http\Request;

/**
 * @mixin Category
 */
class CategoryResource extends LocalizedJsonResource
{
    /**
     * Transform the category (and eager-loaded children) into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguageId($request);
        $translation = $this->resolveApprovedTranslation(
            $effectiveLanguageId,
            fallbackToDefaultLanguage: $this->fallbackToDefaultLanguage,
        );
        $categoryTranslation = $translation instanceof CategoryTranslation ? $translation : null;

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'type' => $this->type->value,
            'slug' => $this->slug,
            'name' => $categoryTranslation?->name,
            'description' => $categoryTranslation?->description,
            'children' => $this->whenLoaded(
                'children',
                fn () => self::collectionForLanguage(
                    $this->resource->getRelation('children'),
                    $effectiveLanguageId,
                    $this->fallbackToDefaultLanguage,
                ),
            ),
        ];
    }
}
