<?php

declare(strict_types=1);

namespace App\Features\Categories\Controllers;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Resources\CategoryResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
    ) {}

    /**
     * Return a hierarchical tree of categories with approved translations in the active language.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);
        $languageFilterId = $activeLanguageId ?? 0;
        $rawType = $request->query('type');
        $categoryType = is_numeric($rawType) ? CategoryType::tryFrom((int) $rawType) : null;

        $query = Category::query()
            ->whereNull('parent_id')
            ->whereHas(
                'translations',
                static fn (Builder $translationQuery): Builder => $translationQuery
                    ->where('language_id', $languageFilterId)
                    ->where('status', ContentStatus::Approved->value),
            )
            ->with([
                'translations' => static function (HasMany $translationQuery) use ($languageFilterId): void {
                    $translationQuery
                        ->where('language_id', $languageFilterId)
                        ->where('status', ContentStatus::Approved->value);
                },
                'children' => static function (HasMany $childrenQuery) use ($languageFilterId, $categoryType): void {
                    if ($categoryType !== null) {
                        $childrenQuery->where('type', $categoryType->value);
                    }

                    $childrenQuery
                        ->whereHas(
                            'translations',
                            static fn (Builder $translationQuery): Builder => $translationQuery
                                ->where('language_id', $languageFilterId)
                                ->where('status', ContentStatus::Approved->value),
                        )
                        ->with([
                            'translations' => static function (HasMany $translationQuery) use ($languageFilterId): void {
                                $translationQuery
                                    ->where('language_id', $languageFilterId)
                                    ->where('status', ContentStatus::Approved->value);
                            },
                        ])
                        ->orderBy('slug');
                },
            ])
            ->orderBy('slug');

        if ($categoryType !== null) {
            $query->where('type', $categoryType->value);
        }

        return CategoryResource::collectionForLanguage($query->get(), $activeLanguageId);
    }
}
