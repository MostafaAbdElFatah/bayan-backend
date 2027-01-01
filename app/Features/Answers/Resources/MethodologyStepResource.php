<?php

declare(strict_types=1);

namespace App\Features\Answers\Resources;

use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Http\Request;

/**
 * @mixin ResponseMethodologyStep
 */
class MethodologyStepResource extends LocalizedJsonResource
{
    /**
     * Transform the methodology step into an array.
     *
     * @return array{
     *     id: int,
     *     step_order: int,
     *     methodology_type: array{value: int, key: string},
     *     name: string|null,
     *     description: string|null,
     * }
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguageId($request);
        $translation = $this->resolveApprovedTranslation(
            $effectiveLanguageId,
            fallbackToDefaultLanguage: $this->fallbackToDefaultLanguage,
        );
        $stepTranslation = $translation instanceof ResponseMethodologyStepTranslation ? $translation : null;

        return [
            'id' => $this->id,
            'step_order' => $this->step_order,
            'methodology_type' => [
                'value' => $this->methodology_type->value,
                'key' => $this->methodology_type->name,
            ],
            'name' => $stepTranslation?->name,
            'description' => $stepTranslation?->description,
        ];
    }
}
