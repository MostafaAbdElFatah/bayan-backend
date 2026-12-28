<?php

declare(strict_types=1);

use App\Shared\Services\PaginationResolver;

it('returns the default per-page value for missing, null, non-numeric, zero, or negative inputs', function (mixed $input): void {
    $resolver = new PaginationResolver;

    expect($resolver->resolvePerPage($input))->toBe(PaginationResolver::DEFAULT_PER_PAGE);
})->with([
    'null value' => [null],
    'empty string' => [''],
    'non-numeric string' => ['abc'],
    'array input' => [['15']],
    'zero int' => [0],
    'zero string' => ['0'],
    'negative int' => [-10],
    'negative string' => ['-5'],
    'positive decimal below one' => [0.5],
]);

it('returns valid integer, numeric string, and truncated decimal values within bounds', function (mixed $input, int $expected): void {
    $resolver = new PaginationResolver;

    expect($resolver->resolvePerPage($input))->toBe($expected);
})->with([
    'valid integer' => [20, 20],
    'numeric string' => ['25', 25],
    'decimal float' => [12.9, 12],
    'decimal string' => ['18.7', 18],
    'exact maximum' => [PaginationResolver::MAX_PER_PAGE, PaginationResolver::MAX_PER_PAGE],
]);

it('clamps values exceeding the maximum configured per-page limit', function (mixed $input): void {
    $resolver = new PaginationResolver;

    expect($resolver->resolvePerPage($input))->toBe(PaginationResolver::MAX_PER_PAGE);
})->with([
    'integer over max' => [200],
    'string over max' => ['999'],
    'decimal over max' => [75.4],
]);

it('exposes default and custom configured bounds', function (): void {
    $defaultResolver = new PaginationResolver;
    $customResolver = new PaginationResolver(defaultPerPage: 10, maxPerPage: 30);

    expect($defaultResolver->defaultPerPage())->toBe(15)
        ->and($defaultResolver->maxPerPage())->toBe(50)
        ->and($customResolver->defaultPerPage())->toBe(10)
        ->and($customResolver->maxPerPage())->toBe(30)
        ->and($customResolver->resolvePerPage(null))->toBe(10)
        ->and($customResolver->resolvePerPage(100))->toBe(30);
});
