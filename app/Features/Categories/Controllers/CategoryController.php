<?php

declare(strict_types=1);

namespace App\Features\Categories\Controllers;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Resources\CategoryResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Middleware\ResolveActiveLanguage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController
{
    /**
     * Return a hierarchical tree of categories with approved translations in the active language.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $languageId = $this->resolveActiveLanguageId($request);
        $rawType = $request->query('type');
        $categoryType = is_numeric($rawType) ? CategoryType::tryFrom((int) $rawType) : null;

        $query = Category::query()
            ->whereNull('parent_id')
            ->whereHas(
                'translations',
                static fn (Builder $translationQuery): Builder => $translationQuery
                    ->where('language_id', $languageId)
                    ->where('status', ContentStatus::Approved->value),
            )
            ->with([
                'translations' => static function (HasMany $translationQuery) use ($languageId): void {
                    $translationQuery
                        ->where('language_id', $languageId)
                        ->where('status', ContentStatus::Approved->value);
                },
                'children' => static function (HasMany $childrenQuery) use ($languageId, $categoryType): void {
                    if ($categoryType !== null) {
                        $childrenQuery->where('type', $categoryType->value);
                    }

                    $childrenQuery
                        ->whereHas(
                            'translations',
                            static fn (Builder $translationQuery): Builder => $translationQuery
                                ->where('language_id', $languageId)
                                ->where('status', ContentStatus::Approved->value),
                        )
                        ->with([
                            'translations' => static function (HasMany $translationQuery) use ($languageId): void {
                                $translationQuery
                                    ->where('language_id', $languageId)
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

        return CategoryResource::collection($query->get());
    }

    private function resolveActiveLanguageId(Request $request): int
    {
        $active = $request->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);
        $id = is_array($active) ? ($active['id'] ?? null) : null;

        return is_int($id) && $id > 0 ? $id : 0;
    }
}
