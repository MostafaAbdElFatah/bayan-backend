<?php

declare(strict_types=1);

namespace App\Features\Categories\Resources;

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * Transform the category (and eager-loaded children) into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $translation = $this->resolveApprovedTranslation($request);

        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'type' => $this->type->value,
            'slug' => $this->slug,
            'name' => $translation?->name,
            'description' => $translation?->description,
            'children' => self::collection($this->whenLoaded('children')),
        ];
    }

    /**
     * Resolve the approved translation for the active request language without triggering extra queries.
     */
    private function resolveApprovedTranslation(Request $request): ?CategoryTranslation
    {
        if (! $this->resource->relationLoaded('translations')) {
            return null;
        }

        /** @var Collection<int, CategoryTranslation> $translations */
        $translations = $this->resource->getRelation('translations');
        $activeLanguageId = $this->resolveActiveLanguageId($request);

        foreach ($translations as $translation) {
            if ($translation->status !== ContentStatus::Approved) {
                continue;
            }

            if ($activeLanguageId === null || $translation->language_id === $activeLanguageId) {
                return $translation;
            }
        }

        return null;
    }

    private function resolveActiveLanguageId(Request $request): ?int
    {
        $active = $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);

        if (is_array($active) && isset($active['id']) && is_int($active['id']) && $active['id'] > 0) {
            return $active['id'];
        }

        return null;
    }
}
