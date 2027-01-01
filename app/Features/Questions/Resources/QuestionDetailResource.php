<?php

declare(strict_types=1);

namespace App\Features\Questions\Resources;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Resources\AnswerResource;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Comments\Resources\CommentResource;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Resources\TagResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use App\Shared\Resources\LocalizedJsonResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @mixin Question
 */
class QuestionDetailResource extends LocalizedJsonResource
{
    /**
     * @var array{id: int, code: string, name: string, direction: string, is_default: bool}|null
     */
    private ?array $activeLanguage = null;

    /**
     * Supply the active language payload explicitly without reading Request attributes.
     *
     * @param  array{id: int, code: string, name: string, direction: string, is_default: bool}|null  $activeLanguage
     */
    public function withActiveLanguagePayload(?array $activeLanguage): static
    {
        $this->activeLanguage = $activeLanguage;
        $this->activeLanguageId = $activeLanguage['id'] ?? null;

        return $this;
    }

    /**
     * Transform the full question detail, answers, steps, taxonomy, related links, and comments.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $effectiveLanguageId = $this->effectiveActiveLanguagePayload($request)['id']
            ?? $this->effectiveActiveLanguageId($request);
        $displayedTranslation = $this->resolveDisplayedQuestionTranslation($effectiveLanguageId);
        $displayedLanguageId = $displayedTranslation?->language_id;

        return [
            'id' => $this->id,
            'status' => $this->status->wireValue(),
            'author' => $this->whenLoaded('author', fn (): ?array => $this->author !== null ? [
                'id' => $this->author->id,
                'name' => $this->author->name,
            ] : null),
            'translation' => $displayedTranslation !== null ? [
                'id' => $displayedTranslation->id,
                'language' => $displayedTranslation->relationLoaded('language') ? [
                    'code' => $displayedTranslation->language->code,
                    'direction' => $displayedTranslation->language->direction->wireValue(),
                ] : null,
                'title' => $displayedTranslation->title,
                'body' => $displayedTranslation->body,
                'reviewed_at' => $displayedTranslation->reviewed_at?->toIso8601ZuluString(),
            ] : null,
            'available_languages' => $this->resolveAvailableLanguages(),
            'categories' => $this->resolveCategories($displayedLanguageId),
            'tags' => $this->resolveTags($displayedLanguageId, $request),
            'related_questions' => $this->resolveRelatedQuestions($displayedLanguageId),
            'answers' => $this->resolveAnswers($displayedLanguageId, $request),
            'comments' => $this->resolveComments($request),
        ];
    }

    /**
     * Append Q3 active-language and fallback metadata to the JSON response envelope.
     *
     * @return array{meta: array{active_language: array{code: string, direction: string, is_default: bool}|null, fallback_applied: bool, requested_language_code: string|null, displayed_language_code: string|null}}
     */
    public function with(Request $request): array
    {
        $activeLanguage = $this->effectiveActiveLanguagePayload($request);
        $effectiveLanguageId = $activeLanguage['id'] ?? $this->effectiveActiveLanguageId($request);
        $displayedTranslation = $this->resolveDisplayedQuestionTranslation($effectiveLanguageId);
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
     * Resolve the active language payload, preferring explicit assignment over the Request attribute.
     *
     * @return array{id: int, code: string, name: string, direction: string, is_default: bool}|null
     */
    private function effectiveActiveLanguagePayload(Request $request): ?array
    {
        if ($this->activeLanguage !== null) {
            return $this->activeLanguage;
        }

        $active = $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);

        if (
            ! is_array($active)
            || ! isset($active['id'], $active['code'], $active['name'], $active['direction'], $active['is_default'])
            || ! is_int($active['id'])
            || $active['id'] < 1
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
     * Resolve the approved question translation for the active language, falling back to the default language (Q3).
     */
    private function resolveDisplayedQuestionTranslation(?int $activeLanguageId): ?QuestionTranslation
    {
        $translation = $this->resolveApprovedTranslation(
            $activeLanguageId,
            fallbackToDefaultLanguage: true,
        );

        return $translation instanceof QuestionTranslation ? $translation : null;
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
     * Compose TagResource with Q3 default-language fallback enabled.
     *
     * @return list<array{id: int, slug: string, name: string|null}>
     */
    private function resolveTags(?int $languageId, Request $request): array
    {
        if (! $this->resource->relationLoaded('tags')) {
            return [];
        }

        /** @var Collection<int, Tag> $tags */
        $tags = $this->resource->getRelation('tags');

        /** @var list<array{id: int, slug: string, name: string|null}> $resolved */
        $resolved = TagResource::collectionForLanguage($tags, $languageId, true)->resolve($request);

        return $resolved;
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
     * Compose AnswerResource (and nested MethodologyStepResource) with Q3 default-language fallback enabled.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveAnswers(?int $languageId, Request $request): array
    {
        if (! $this->resource->relationLoaded('answers')) {
            return [];
        }

        /** @var Collection<int, Answer> $answers */
        $answers = $this->resource->getRelation('answers');
        $approvedAnswers = $answers
            ->filter(static fn (Answer $answer): bool => $answer->status === ContentStatus::Approved && $answer->deleted_at === null)
            ->values();

        /** @var list<array<string, mixed>> $resolved */
        $resolved = AnswerResource::collectionForLanguage($approvedAnswers, $languageId, true)->resolve($request);

        return $resolved;
    }

    /**
     * Compose CommentResource for active non-deleted discussion comments.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveComments(Request $request): array
    {
        if (! $this->resource->relationLoaded('comments')) {
            return [];
        }

        /** @var Collection<int, Comment> $comments */
        $comments = $this->resource->getRelation('comments');
        $activeComments = $comments
            ->filter(static fn (Comment $comment): bool => $comment->deleted_at === null)
            ->values();

        /** @var list<array<string, mixed>> $resolved */
        $resolved = CommentResource::collection($activeComments)->resolve($request);

        return $resolved;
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

            if ($languageId === null || (int) $translation->getAttribute('language_id') === $languageId) {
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
}
