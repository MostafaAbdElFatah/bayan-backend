<?php

declare(strict_types=1);

namespace App\Features\Categories\Resources;

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    /**
     * Transform the category (and eager-loaded children) into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $translation = $this->resolveApprovedTranslation($request);
        $categoryTranslation = $translation instanceof CategoryTranslation ? $translation : null;

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'type' => $this->type->value,
            'slug' => $this->slug,
            'name' => $categoryTranslation?->name,
            'description' => $categoryTranslation?->description,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }
}
