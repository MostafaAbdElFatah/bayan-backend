<?php

declare(strict_types=1);

namespace App\Features\Questions\Resources;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Question
 */
class QuestionSummaryResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    /**
     * Transform the question summary into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $translation = $this->resolveApprovedTranslation($request);
        $questionTranslation = $translation instanceof QuestionTranslation ? $translation : null;
        $matchedVectors = $this->resource->getAttribute('matched_vectors');

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'author' => $this->whenLoaded('author', fn (): array => [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ]),
            'translation' => $questionTranslation !== null ? [
                'id' => $questionTranslation->id,
                'language' => $questionTranslation->relationLoaded('language') ? [
                    'code' => $questionTranslation->language->code,
                    'direction' => $questionTranslation->language->direction->value,
                ] : null,
                'title' => $questionTranslation->title,
                'body' => $questionTranslation->body,
                'reviewed_at' => $questionTranslation->reviewed_at?->toIso8601ZuluString(),
            ] : null,
            'matched_vectors' => $this->when(
                is_array($matchedVectors),
                static fn (): array => array_values($matchedVectors),
            ),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
