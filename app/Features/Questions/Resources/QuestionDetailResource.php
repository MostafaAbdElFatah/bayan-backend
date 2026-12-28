<?php

declare(strict_types=1);

namespace App\Features\Questions\Resources;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use App\Shared\Resources\Concerns\ResolvesApprovedTranslations;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Question
 */
class QuestionDetailResource extends JsonResource
{
    use ResolvesApprovedTranslations;

    /**
     * Transform the full question detail, answers, steps, taxonomy, related links, and comments.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $displayedTranslation = $this->resolveDisplayedQuestionTranslation($request);
        $displayedLanguageId = $displayedTranslation?->language_id;

        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'author' => $this->whenLoaded('author', fn (): array => [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ]),
            'translation' => $displayedTranslation !== null ? [
                'id' => $displayedTranslation->id,
                'language' => $displayedTranslation->relationLoaded('language') ? [
                    'code' => $displayedTranslation->language->code,
                    'direction' => $displayedTranslation->language->direction->value,
                ] : null,
                'title' => $displayedTranslation->title,
                'body' => $displayedTranslation->body,
                'reviewed_at' => $displayedTranslation->reviewed_at?->toIso8601ZuluString(),
            ] : null,
            'available_languages' => $this->resolveAvailableLanguages(),
            'categories' => $this->resolveCategories($displayedLanguageId),
            'tags' => $this->resolveTags($displayedLanguageId),
            'related_questions' => $this->resolveRelatedQuestions($displayedLanguageId),
            'answers' => $this->resolveAnswers($displayedLanguageId),
            'comments' => $this->resolveComments(),
        ];
    }

    /**
     * Append Q3 active-language and fallback metadata to the JSON response envelope.
     *
     * @return array{meta: array{active_language: array{code: string, direction: string, is_default: bool}|null, fallback_applied: bool, requested_language_code: string|null, displayed_language_code: string|null}}
     */
    public function with(Request $request): array
    {
        $activeLanguage = $this->resolveActiveLanguage($request);
        $displayedTranslation = $this->resolveDisplayedQuestionTranslation($request);
        $requestedCode = $activeLanguage['code'] ?? null;
        $displayedCode = $displayedTranslation !== null && $displayedTranslation->relationLoaded('language')
            ? $displayedTranslation->language->code
            : $requestedCode;
        $fallbackApplied = $activeLanguage !== null
            && $displayedTranslation !== null
            && $displayedTranslation->language_id !== $activeLanguage['id'];

        return [
            'meta' => [
                'active_language' => $activeLanguage !== null ? [
                    'code' => $activeLanguage['code'],
                    'direction' => $activeLanguage['direction'],
                    'is_default' => $activeLanguage['is_default'],
                ] : null,
                'fallback_applied' => $fallbackApplied,
                'requested_language_code' => $requestedCode,
                'displayed_language_code' => $displayedCode,
            ],
        ];
    }

    /**
     * Resolve the approved question translation for the active language, falling back to the default language (Q3).
     */
    private function resolveDisplayedQuestionTranslation(Request $request): ?QuestionTranslation
    {
        $activeTranslation = $this->resolveApprovedTranslation($request);

        if ($activeTranslation instanceof QuestionTranslation) {
            return $activeTranslation;
        }

        if (! $this->resource->relationLoaded('translations')) {
            return null;
        }

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $this->resource->getRelation('translations');

        foreach ($translations as $translation) {
            if (
                $translation->status === ContentStatus::Approved
                && $translation->relationLoaded('language')
                && $translation->language->is_default
            ) {
                return $translation;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function resolveAvailableLanguages(): array
    {
        if (! $this->resource->relationLoaded('translations')) {
            return [];
        }

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $this->resource->getRelation('translations');
        /** @var list<string> $codes */
        $codes = [];

        foreach ($translations as $translation) {
            if ($translation->status !== ContentStatus::Approved || ! $translation->relationLoaded('language')) {
                continue;
            }

            $codes[] = $translation->language->code;
        }

        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    /**
     * @return list<array{id: int, slug: string, name: string|null}>
     */
    private function resolveCategories(?int $languageId): array
    {
        if (! $this->resource->relationLoaded('categories')) {
            return [];
        }

        /** @var Collection<int, Category> $categories */
        $categories = $this->resource->getRelation('categories');
        $items = [];

        foreach ($categories as $category) {
            $translation = $this->pickApprovedTranslation($category, $languageId);
            $categoryTranslation = $translation instanceof CategoryTranslation ? $translation : null;

            $items[] = [
                'id' => $category->id,
                'slug' => $category->slug,
                'name' => $categoryTranslation?->name,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{id: int, slug: string, name: string|null}>
     */
    private function resolveTags(?int $languageId): array
    {
        if (! $this->resource->relationLoaded('tags')) {
            return [];
        }

        /** @var Collection<int, Tag> $tags */
        $tags = $this->resource->getRelation('tags');
        $items = [];

        foreach ($tags as $tag) {
            $translation = $this->pickApprovedTranslation($tag, $languageId);
            $tagTranslation = $translation instanceof TagTranslation ? $translation : null;

            $items[] = [
                'id' => $tag->id,
                'slug' => $tag->slug,
                'name' => $tagTranslation?->name,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{id: int, title: string|null}>
     */
    private function resolveRelatedQuestions(?int $languageId): array
    {
        $merged = [];

        foreach (['relatedQuestions', 'inverseRelatedQuestions'] as $relation) {
            if (! $this->resource->relationLoaded($relation)) {
                continue;
            }

            /** @var Collection<int, Question> $questions */
            $questions = $this->resource->getRelation($relation);

            foreach ($questions as $related) {
                if ($related->status !== ContentStatus::Approved || $related->deleted_at !== null) {
                    continue;
                }

                if (isset($merged[$related->id])) {
                    continue;
                }

                $translation = $this->pickApprovedTranslation($related, $languageId);
                $questionTranslation = $translation instanceof QuestionTranslation ? $translation : null;

                $merged[$related->id] = [
                    'id' => $related->id,
                    'title' => $questionTranslation?->title,
                ];
            }
        }

        return array_values($merged);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveAnswers(?int $languageId): array
    {
        if (! $this->resource->relationLoaded('answers')) {
            return [];
        }

        /** @var Collection<int, Answer> $answers */
        $answers = $this->resource->getRelation('answers');
        $items = [];

        foreach ($answers as $answer) {
            if ($answer->status !== ContentStatus::Approved || $answer->deleted_at !== null) {
                continue;
            }

            $translation = $this->pickApprovedTranslation($answer, $languageId);
            $answerTranslation = $translation instanceof AnswerTranslation ? $translation : null;
            $effectiveLanguageId = $answerTranslation !== null ? $answerTranslation->language_id : $languageId;

            $items[] = [
                'id' => $answer->id,
                'author' => $answer->relationLoaded('author') ? [
                    'id' => $answer->author->id,
                    'name' => $answer->author->name,
                ] : null,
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
                'methodology_steps' => $this->resolveMethodologySteps($answer, $effectiveLanguageId),
            ];
        }

        return $items;
    }

    /**
     * @return list<array{id: int, step_order: int, methodology_type: array{value: int, key: string}, name: string|null, description: string|null}>
     */
    private function resolveMethodologySteps(Answer $answer, ?int $languageId): array
    {
        if (! $answer->relationLoaded('methodologySteps')) {
            return [];
        }

        /** @var Collection<int, ResponseMethodologyStep> $steps */
        $steps = $answer->getRelation('methodologySteps');
        $items = [];

        foreach ($steps->sortBy('step_order')->values() as $step) {
            $translation = $this->pickApprovedTranslation($step, $languageId);
            $stepTranslation = $translation instanceof ResponseMethodologyStepTranslation ? $translation : null;

            $items[] = [
                'id' => $step->id,
                'step_order' => $step->step_order,
                'methodology_type' => [
                    'value' => $step->methodology_type->value,
                    'key' => $step->methodology_type->name,
                ],
                'name' => $stepTranslation?->name,
                'description' => $stepTranslation?->description,
            ];
        }

        return $items;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolveComments(): array
    {
        if (! $this->resource->relationLoaded('comments')) {
            return [];
        }

        /** @var Collection<int, Comment> $comments */
        $comments = $this->resource->getRelation('comments');
        $items = [];

        foreach ($comments as $comment) {
            if ($comment->deleted_at !== null) {
                continue;
            }

            $items[] = [
                'id' => $comment->id,
                'language_code' => $comment->language_code,
                'body' => $comment->body,
                'author' => $comment->relationLoaded('author') ? [
                    'id' => $comment->author->id,
                    'name' => $comment->author->name,
                ] : null,
                'created_at' => $comment->created_at?->toIso8601ZuluString(),
            ];
        }

        return $items;
    }

    private function pickApprovedTranslation(Model $model, ?int $languageId): ?Model
    {
        if (! $model->relationLoaded('translations')) {
            return null;
        }

        $translations = $model->getRelation('translations');

        if (! is_iterable($translations)) {
            return null;
        }

        $fallback = null;

        foreach ($translations as $translation) {
            if (! $translation instanceof Model || $translation->getAttribute('status') !== ContentStatus::Approved) {
                continue;
            }

            if ($languageId === null || $translation->getAttribute('language_id') === $languageId) {
                return $translation;
            }

            if (
                $fallback === null
                && $translation->relationLoaded('language')
                && $translation->getRelation('language') instanceof Model
                && $translation->getRelation('language')->getAttribute('is_default') === true
            ) {
                $fallback = $translation;
            }
        }

        return $fallback;
    }

    /**
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}|null
     */
    private function resolveActiveLanguage(Request $request): ?array
    {
        $active = $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);

        if (
            ! is_array($active)
            || ! isset($active['id'], $active['code'], $active['name'], $active['direction'], $active['is_default'])
            || ! is_int($active['id'])
            || ! is_string($active['code'])
            || ! is_string($active['name'])
            || ! is_string($active['direction'])
            || ! is_bool($active['is_default'])
        ) {
            return null;
        }

        return [
            'id' => $active['id'],
            'code' => $active['code'],
            'name' => $active['name'],
            'direction' => $active['direction'],
            'is_default' => $active['is_default'],
        ];
    }

    /**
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
