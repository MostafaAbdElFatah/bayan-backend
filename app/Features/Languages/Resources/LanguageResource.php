<?php

declare(strict_types=1);

namespace App\Features\Languages\Resources;

use App\Features\Languages\Models\Language;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Language
 */
class LanguageResource extends JsonResource
{
    /**
     * Transform the language into an array.
     *
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'direction' => $this->direction->wireValue(),
            'is_default' => $this->is_default,
        ];
    }
}
