<?php

declare(strict_types=1);

namespace App\Features\Answers\Resources;

use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ResponseMethodologyStep
 */
class MethodologyStepResource extends JsonResource
{
    use ResolvesApprovedTranslations;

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
        $translation = $this->resolveApprovedTranslation($request);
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
