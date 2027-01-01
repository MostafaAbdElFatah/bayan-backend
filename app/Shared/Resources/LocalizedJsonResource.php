<?php

declare(strict_types=1);

namespace App\Shared\Resources;

use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base JSON resource supporting explicit active language propagation with transparent Request-attribute fallback.
 */
abstract class LocalizedJsonResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    protected bool $fallbackToDefaultLanguage = false;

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
     * Enable or disable falling back to the default active language when the target language translation is absent.
     */
    public function withDefaultLanguageFallback(bool $fallbackToDefaultLanguage = true): static
    {
        $this->fallbackToDefaultLanguage = $fallbackToDefaultLanguage;

        return $this;
    }

    /**
     * Resolve the effective active language ID, preferring explicit assignment over the incoming Request attribute.
     */
    protected function effectiveActiveLanguageId(?Request $request = null): ?int
    {
        if ($this->activeLanguageId !== null && $this->activeLanguageId > 0) {
            return $this->activeLanguageId;
        }

        return $this->normalizeActiveLanguageId($request);
    }

    /**
     * Create a resource collection while propagating an explicitly resolved active language ID.
     */
    public static function collectionForLanguage(
        mixed $resource,
        ?int $activeLanguageId,
        bool $fallbackToDefaultLanguage = false,
    ): AnonymousResourceCollection {
        $collection = static::collection($resource);

        $collection->collection->each(static function (mixed $item) use ($activeLanguageId, $fallbackToDefaultLanguage): void {
            if ($item instanceof self) {
                $item->withActiveLanguage($activeLanguageId)
                    ->withDefaultLanguageFallback($fallbackToDefaultLanguage);
            }
        });

        return $collection;
    }
}
