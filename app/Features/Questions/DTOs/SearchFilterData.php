<?php

declare(strict_types=1);

namespace App\Features\Questions\DTOs;

use Illuminate\Http\Request;

final readonly class SearchFilterData
{
    public const string SORT_LATEST = 'latest';

    public const string SORT_OLDEST = 'oldest';

    public const int DEFAULT_PER_PAGE = 15;

    public const int MAX_PER_PAGE = 50;

    public function __construct(
        public ?string $q,
        public int $languageId,
        public ?string $categorySlug = null,
        public ?string $tagSlug = null,
        public string $sort = self::SORT_LATEST,
        public int $perPage = self::DEFAULT_PER_PAGE,
    ) {}

    /**
     * Build a normalized SearchFilterData DTO from an incoming HTTP request.
     */
    public static function fromRequest(Request $request, int $languageId): self
    {
        return new self(
            q: self::normalizeNullableString($request->query('q')),
            languageId: $languageId,
            categorySlug: self::normalizeNullableString($request->query('category_slug')),
            tagSlug: self::normalizeNullableString($request->query('tag_slug')),
            sort: self::normalizeSort($request->query('sort')),
            perPage: self::normalizePerPage($request->query('per_page')),
        );
    }

    /**
     * Determine whether a non-empty search query term is present.
     */
    public function hasQuery(): bool
    {
        return $this->q !== null;
    }

    private static function normalizeNullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function normalizeSort(mixed $value): string
    {
        $normalized = is_string($value) ? strtolower(trim($value)) : '';

        return $normalized === self::SORT_OLDEST ? self::SORT_OLDEST : self::SORT_LATEST;
    }

    private static function normalizePerPage(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::DEFAULT_PER_PAGE;
        }

        $parsed = (int) $value;

        if ($parsed < 1) {
            return self::DEFAULT_PER_PAGE;
        }

        return min($parsed, self::MAX_PER_PAGE);
    }
}
