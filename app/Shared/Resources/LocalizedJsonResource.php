<?php

declare(strict_types=1);

namespace App\Shared\Resources;

use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base JSON resource accepting an explicit active language ID without Container or Request coupling.
 */
abstract class LocalizedJsonResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    public function __construct(
        mixed $resource,
        protected ?int $activeLanguageId = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * Assign the active language ID explicitly on this resource instance.
     */
    public function withActiveLanguage(?int $activeLanguageId): static
    {
        $this->activeLanguageId = $activeLanguageId;

        return $this;
    }

    /**
     * Create a resource collection while propagating an explicitly resolved active language ID.
     */
    public static function collectionForLanguage(
        mixed $resource,
        ?int $activeLanguageId,
    ): AnonymousResourceCollection {
        $collection = static::collection($resource);

        $collection->collection->each(static function (mixed $item) use ($activeLanguageId): void {
            if ($item instanceof self) {
                $item->withActiveLanguage($activeLanguageId);
            }
        });

        return $collection;
    }
}
