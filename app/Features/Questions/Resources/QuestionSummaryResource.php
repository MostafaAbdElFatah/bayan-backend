<?php

declare(strict_types=1);

namespace App\Features\Questions\Resources;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Http\Request;

/**
 * @mixin Question
 */
class QuestionSummaryResource extends LocalizedJsonResource
{
    /**
     * Transform the question summary into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguageId($request);
        $translation = $this->resolveApprovedTranslation(
            $effectiveLanguageId,
            fallbackToDefaultLanguage: $this->fallbackToDefaultLanguage,
        );
        $questionTranslation = $translation instanceof QuestionTranslation ? $translation : null;
        $matchedVectors = $this->resource->getAttribute('matched_vectors');

        return [
            'id' => $this->id,
            'status' => $this->status->wireValue(),
            'author' => $this->whenLoaded('author', fn (): ?array => $this->author !== null ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'translation' => $questionTranslation !== null ? [
                'id' => $questionTranslation->id,
                'language' => $questionTranslation->relationLoaded('language') ? [
                    'code' => $questionTranslation->language->code,
                    'direction' => $questionTranslation->language->direction->wireValue(),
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
