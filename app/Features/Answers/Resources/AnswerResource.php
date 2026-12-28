<?php

declare(strict_types=1);

namespace App\Features\Answers\Resources;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Answer
 */
class AnswerResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    /**
     * Transform the dual-tier answer and ordered methodology steps into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $translation = $this->resolveApprovedTranslation($request);
        $answerTranslation = $translation instanceof AnswerTranslation ? $translation : null;

        return [
            'id' => $this->id,
            'author' => $this->whenLoaded('author', fn (): array => [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ]),
            'translation' => $answerTranslation !== null ? [
                'id' => $answerTranslation->id,
                'language' => $answerTranslation->relationLoaded('language') ? [
                    'code' => $answerTranslation->language->code,
                    'direction' => $answerTranslation->language->direction->value,
                ] : null,
                'short_answer' => $answerTranslation->short_answer,
                'detailed_answer' => $answerTranslation->detailed_answer,
                'citation_anchors' => $this->extractCitationAnchors($answerTranslation->detailed_answer),
                'reviewed_at' => $answerTranslation->reviewed_at?->toIso8601ZuluString(),
            ] : null,
            'methodology_steps' => MethodologyStepResource::collection(
                $this->whenLoaded('methodologySteps', function (): Collection {
                    /** @var Collection<int, ResponseMethodologyStep> $steps */
                    $steps = $this->resource->getRelation('methodologySteps');

                    return $steps->sortBy('step_order')->values();
                }),
            ),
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
