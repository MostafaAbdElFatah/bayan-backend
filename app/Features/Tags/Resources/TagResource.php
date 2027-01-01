<?php

declare(strict_types=1);

namespace App\Features\Tags\Resources;

use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Http\Request;

/**
 * @mixin Tag
 */
class TagResource extends LocalizedJsonResource
{
    /**
     * Transform the tag into an array.
     *
     * @return array{id: int, slug: string, name: string|null}
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguageId($request);
        $translation = $this->resolveApprovedTranslation(
            $effectiveLanguageId,
            fallbackToDefaultLanguage: $this->fallbackToDefaultLanguage,
        );

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $translation instanceof TagTranslation ? $translation->name : null,
        ];
    }
}
