<?php

declare(strict_types=1);

namespace App\Features\Answers\Resources;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * @mixin Answer
 */
class AnswerResource extends LocalizedJsonResource
{
    /**
     * Transform the dual-tier answer and ordered methodology steps into an array.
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
        $answerTranslation = $translation instanceof AnswerTranslation ? $translation : null;
        $stepLanguageId = $answerTranslation !== null ? $answerTranslation->language_id : $effectiveLanguageId;

        return [
            'id' => $this->id,
            'status' => $this->status->wireValue(),
            'author' => $this->whenLoaded('author', fn (): ?array => $this->author !== null ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'translation' => $answerTranslation !== null ? [
                'id' => $answerTranslation->id,
                'language' => $answerTranslation->relationLoaded('language') ? [
                    'code' => $answerTranslation->language->code,
                    'direction' => $answerTranslation->language->direction->wireValue(),
                ] : null,
                'short_answer' => $answerTranslation->short_answer,
                'detailed_answer' => $answerTranslation->detailed_answer,
                'citation_anchors' => $this->extractCitationAnchors($answerTranslation->detailed_answer),
                'reviewed_at' => $answerTranslation->reviewed_at?->toIso8601ZuluString(),
            ] : null,
            'methodology_steps' => $this->whenLoaded('methodologySteps', function () use ($stepLanguageId, $request): array {
                /** @var Collection<int, ResponseMethodologyStep> $steps */
                $steps = $this->resource->getRelation('methodologySteps');

                /** @var list<array<string, mixed>> $resolved */
                $resolved = MethodologyStepResource::collectionForLanguage(
                    $steps->sortBy('step_order')->values(),
                    $stepLanguageId,
                    $this->fallbackToDefaultLanguage,
                )->resolve($request);

                return $resolved;
            }),
        ];
    }

    /**
     * Extract inline citation anchor references (e.g. [Ref: ...]) from detailed answers (FR-019).
     *
     * @return list<string>
     */
    private function extractCitationAnchors(string $detailedAnswer): array
    {
        if (preg_match_all('/\[Ref:\s*([^\]]+)\]/u', $detailedAnswer, $matches) < 1) {
            return [];
        }

        return array_map(trim(...), $matches[1]);
    }
}
