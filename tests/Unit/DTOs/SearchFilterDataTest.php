<?php

declare(strict_types=1);

use App\Features\Questions\DTOs\SearchFilterData;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\Request;

describe('SearchFilterData', function (): void {
    it('normalizes query parameters and clamps per_page to the maximum bound', function (): void {
        $request = Request::create('/api/v1/search', 'GET', [
            'q' => '  ontological  ',
            'category_slug' => '  aqeedah  ',
            'tag_slug' => '  causality ',
            'sort' => 'OLDEST',
            'per_page' => '200',
        ]);

        $paginationResolver = new PaginationResolver;
        $dto = SearchFilterData::fromRequest($request, languageId: 2, paginationResolver: $paginationResolver);

        expect($dto->q)->toBe('ontological')
            ->and($dto->languageId)->toBe(2)
            ->and($dto->categorySlug)->toBe('aqeedah')
            ->and($dto->tagSlug)->toBe('causality')
            ->and($dto->sort)->toBe(SearchFilterData::SORT_OLDEST)
            ->and($dto->perPage)->toBe(PaginationResolver::MAX_PER_PAGE)
            ->and($dto->hasQuery())->toBeTrue();
    });

    it('falls back to safe defaults for blank, invalid, or missing values', function (): void {
        $request = Request::create('/api/v1/search', 'GET', [
            'q' => '   ',
            'category_slug' => '',
            'tag_slug' => ['invalid'],
            'sort' => 'random',
            'per_page' => '-5',
        ]);

        $paginationResolver = new PaginationResolver;
        $dto = SearchFilterData::fromRequest($request, languageId: 1, paginationResolver: $paginationResolver);

        expect($dto->q)->toBeNull()
            ->and($dto->languageId)->toBe(1)
            ->and($dto->categorySlug)->toBeNull()
            ->and($dto->tagSlug)->toBeNull()
            ->and($dto->sort)->toBe(SearchFilterData::SORT_LATEST)
            ->and($dto->perPage)->toBe(PaginationResolver::DEFAULT_PER_PAGE)
            ->and($dto->hasQuery())->toBeFalse();
    });
});
