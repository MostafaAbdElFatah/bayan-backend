<?php

declare(strict_types=1);

namespace App\Features\Categories\Services;

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Models\RelatedQuestion;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Eloquent\Collection;

final class TaxonomyGovernanceOverviewService
{
    /**
     * Determine which taxonomy sections the actor is authorized to manage.
     *
     * @return array{
     *     canManageLanguages: bool,
     *     canManageCategories: bool,
     *     canManageTags: bool,
     *     canManageRelatedQuestions: bool,
     * }
     */
    public function resolveCapabilities(User $actor): array
    {
        $isSuperAdmin = $actor->isActive() && $actor->hasRole(RoleName::SuperAdmin->value);

        return [
            'canManageLanguages' => $isSuperAdmin || $actor->checkPermissionTo(PermissionName::LanguagesManage->value, 'web'),
            'canManageCategories' => $isSuperAdmin || $actor->checkPermissionTo(PermissionName::CategoriesManage->value, 'web'),
            'canManageTags' => $isSuperAdmin || $actor->checkPermissionTo(PermissionName::TagsManage->value, 'web'),
            'canManageRelatedQuestions' => $isSuperAdmin || $actor->checkPermissionTo(PermissionName::RelatedQuestionsManage->value, 'web'),
        ];
    }

    /**
     * List all platform languages ordered with the default language first.
     *
     * @return list<array{id: int, code: string, name: string, direction: string, is_active: bool, is_default: bool}>
     */
    public function listAllLanguages(): array
    {
        $languages = Language::query()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        $items = [];

        foreach ($languages as $language) {
            $items[] = [
                'id' => $language->id,
                'code' => $language->code,
                'name' => $language->name,
                'direction' => $language->direction->wireValue(),
                'is_active' => $language->is_active,
                'is_default' => $language->is_default,
            ];
        }

        return $items;
    }

    /**
     * List flat categories with parent reference and all localized translations for management UIs.
     *
     * @return list<array{
     *     id: int,
     *     parent_id: int|null,
     *     type: int,
     *     slug: string,
     *     name: string|null,
     *     description: string|null,
     *     translations: list<array{id: int, language_id: int, name: string, description: string|null, status: string}>,
     * }>
     */
    public function listCategories(?int $activeLanguageId): array
    {
        $categories = Category::query()
            ->with('translations')
            ->orderBy('type')
            ->orderBy('parent_id')
            ->orderBy('slug')
            ->get();

        $items = [];

        foreach ($categories as $category) {
            /** @var Collection<int, CategoryTranslation> $translations */
            $translations = $category->getRelation('translations');
            $matched = $this->resolvePreferredCategoryTranslation($translations, $activeLanguageId);

            $serializedTranslations = [];
            foreach ($translations as $translation) {
                $serializedTranslations[] = [
                    'id' => $translation->id,
                    'language_id' => $translation->language_id,
                    'name' => $translation->name,
                    'description' => $translation->description,
                    'status' => $translation->status->wireValue(),
                ];
            }

            $items[] = [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'type' => $category->type->value,
                'slug' => $category->slug,
                'name' => $matched?->name,
                'description' => $matched?->description,
                'translations' => $serializedTranslations,
            ];
        }

        return $items;
    }

    /**
     * List tags with all localized translations for management UIs.
     *
     * @return list<array{
     *     id: int,
     *     slug: string,
     *     name: string|null,
     *     translations: list<array{id: int, language_id: int, name: string, status: string}>,
     * }>
     */
    public function listTags(?int $activeLanguageId): array
    {
        $tags = Tag::query()
            ->with('translations')
            ->orderBy('slug')
            ->get();

        $items = [];

        foreach ($tags as $tag) {
            /** @var Collection<int, TagTranslation> $translations */
            $translations = $tag->getRelation('translations');
            $matched = $this->resolvePreferredTagTranslation($translations, $activeLanguageId);

            $serializedTranslations = [];
            foreach ($translations as $translation) {
                $serializedTranslations[] = [
                    'id' => $translation->id,
                    'language_id' => $translation->language_id,
                    'name' => $translation->name,
                    'status' => $translation->status->wireValue(),
                ];
            }

            $items[] = [
                'id' => $tag->id,
                'slug' => $tag->slug,
                'name' => $matched?->name,
                'translations' => $serializedTranslations,
            ];
        }

        return $items;
    }

    /**
     * List canonical related-question pairs with localized titles.
     *
     * @return list<array{
     *     question_id: int,
     *     question_title: string|null,
     *     related_question_id: int,
     *     related_question_title: string|null,
     * }>
     */
    public function listRelatedQuestionPairs(?int $activeLanguageId): array
    {
        $pairs = RelatedQuestion::query()
            ->with(['question.translations', 'relatedQuestion.translations'])
            ->orderByDesc('created_at')
            ->orderBy('question_id')
            ->limit(100)
            ->get();

        $items = [];

        foreach ($pairs as $pair) {
            $source = $pair->question;
            $related = $pair->relatedQuestion;

            if (! $source instanceof Question || ! $related instanceof Question) {
                continue;
            }

            $items[] = [
                'question_id' => $pair->question_id,
                'question_title' => $this->resolveQuestionTitle($source, $activeLanguageId),
                'related_question_id' => $pair->related_question_id,
                'related_question_title' => $this->resolveQuestionTitle($related, $activeLanguageId),
            ];
        }

        return $items;
    }

    /**
     * List non-deleted questions as concise options for linking related questions.
     *
     * @return list<array{id: int, title: string, status: string}>
     */
    public function listQuestionOptions(?int $activeLanguageId): array
    {
        $questions = Question::query()
            ->with('translations')
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'status']);

        $options = [];

        foreach ($questions as $question) {
            $options[] = [
                'id' => $question->id,
                'title' => $this->resolveQuestionTitle($question, $activeLanguageId) ?? "#{$question->id}",
                'status' => $question->status->wireValue(),
            ];
        }

        return $options;
    }

    /**
     * @param  Collection<int, CategoryTranslation>  $translations
     */
    private function resolvePreferredCategoryTranslation(
        Collection $translations,
        ?int $activeLanguageId,
    ): ?CategoryTranslation {
        if ($activeLanguageId !== null) {
            $active = $translations->firstWhere('language_id', $activeLanguageId);

            if ($active instanceof CategoryTranslation) {
                return $active;
            }
        }

        $first = $translations->first();

        return $first instanceof CategoryTranslation ? $first : null;
    }

    /**
     * @param  Collection<int, TagTranslation>  $translations
     */
    private function resolvePreferredTagTranslation(
        Collection $translations,
        ?int $activeLanguageId,
    ): ?TagTranslation {
        if ($activeLanguageId !== null) {
            $active = $translations->firstWhere('language_id', $activeLanguageId);

            if ($active instanceof TagTranslation) {
                return $active;
            }
        }

        $first = $translations->first();

        return $first instanceof TagTranslation ? $first : null;
    }

    private function resolveQuestionTitle(Question $question, ?int $activeLanguageId): ?string
    {
        if (! $question->relationLoaded('translations')) {
            return null;
        }

        /** @var Collection<int, QuestionTranslation> $translations */
        $translations = $question->getRelation('translations');

        if ($activeLanguageId !== null) {
            $matched = $translations->first(
                static fn (QuestionTranslation $item): bool => $item->language_id === $activeLanguageId
                    && $item->status === ContentStatus::Approved,
            ) ?? $translations->firstWhere('language_id', $activeLanguageId);

            if ($matched instanceof QuestionTranslation) {
                return $matched->title;
            }
        }

        $fallback = $translations->first(
            static fn (QuestionTranslation $item): bool => $item->status === ContentStatus::Approved,
        ) ?? $translations->first();

        return $fallback instanceof QuestionTranslation ? $fallback->title : null;
    }
}
