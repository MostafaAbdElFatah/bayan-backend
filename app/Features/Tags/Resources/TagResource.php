<?php

declare(strict_types=1);

namespace App\Features\Tags\Resources;

use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tag
 */
class TagResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    /**
     * Transform the tag into an array.
     *
     * @return array{id: int, slug: string, name: string|null}
     */
    public function toArray(Request $request): array
    {
        $translation = $this->resolveApprovedTranslation($request);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $translation instanceof TagTranslation ? $translation->name : null,
        ];
    }
}
