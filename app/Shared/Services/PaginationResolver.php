<?php

declare(strict_types=1);

namespace App\Shared\Services;

/**
 * Centralized pagination limit configuration and per-page query parameter normalization.
 */
final class PaginationResolver
{
    public const int DEFAULT_PER_PAGE = 15;

    public const int MAX_PER_PAGE = 50;

    public function __construct(
        private readonly int $defaultPerPage = self::DEFAULT_PER_PAGE,
        private readonly int $maxPerPage = self::MAX_PER_PAGE,
    ) {}

    /**
     * Get the configured default items-per-page value.
     */
    public function defaultPerPage(): int
    {
        return $this->defaultPerPage;
    }

    /**
     * Get the configured maximum allowed items-per-page value.
     */
    public function maxPerPage(): int
    {
        return $this->maxPerPage;
    }

    /**
     * Normalize and clamp an incoming per-page value against configured bounds.
     */
    public function resolvePerPage(mixed $value): int
    {
        if (! is_numeric($value)) {
            return $this->defaultPerPage;
        }

        $parsed = (int) $value;

        return $parsed < 1
            ? $this->defaultPerPage
            : min($parsed, $this->maxPerPage);
    }
}
