<?php

declare(strict_types=1);

namespace App\Features\Tags\Controllers;

use App\Features\Tags\Models\Tag;
use App\Features\Tags\Resources\TagResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TagController
{
    private const int DEFAULT_PER_PAGE = 15;

    private const int MAX_PER_PAGE = 50;

    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
    ) {}

    /**
     * List paginated tags with approved translations in the active language and optional name filtering.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);
        $languageFilterId = $activeLanguageId ?? 0;
        $rawQuery = $request->query('q');
        $searchTerm = is_string($rawQuery) ? trim($rawQuery) : '';
        $perPage = $this->resolvePerPage($request->query('per_page'));

        $likePattern = $searchTerm !== ''
            ? '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($searchTerm)).'%'
            : null;

        $tags = Tag::query()
            ->whereHas(
                'translations',
                static function (Builder $translationQuery) use ($languageFilterId, $likePattern): void {
                    $translationQuery
                        ->where('language_id', $languageFilterId)
                        ->where('status', ContentStatus::Approved->value);

                    if ($likePattern !== null) {
                        $translationQuery->whereRaw("LOWER(tag_translations.name) LIKE ? ESCAPE '\\'", [$likePattern]);
                    }
                },
            )
            ->with([
                'translations' => static function (HasMany $translationQuery) use ($languageFilterId): void {
                    $translationQuery
                        ->where('language_id', $languageFilterId)
                        ->where('status', ContentStatus::Approved->value);
                },
            ])
            ->orderBy('slug')
            ->paginate($perPage);

        return TagResource::collectionForLanguage($tags, $activeLanguageId);
    }

    private function resolvePerPage(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::DEFAULT_PER_PAGE;
        }

        $parsed = (int) $value;

        return $parsed < 1 ? self::DEFAULT_PER_PAGE : min($parsed, self::MAX_PER_PAGE);
    }
}
