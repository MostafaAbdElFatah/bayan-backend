<?php

declare(strict_types=1);

namespace App\Features\Categories\Rules;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class NoCategoryParentCycle implements ValidationRule
{
    public function __construct(
        private ?CategoryType $expectedType = null,
        private ?int $currentCategoryId = null,
    ) {}

    /**
     * Validate that the selected parent category exists, matches the expected CategoryType,
     * and does not introduce a self-reference or ancestor cycle (`FR-005`).
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $parentId = $this->normalizePositiveId($value);

        if ($parentId === null) {
            $fail('validation.exists')->translate();

            return;
        }

        if ($this->currentCategoryId !== null && $parentId === $this->currentCategoryId) {
            $fail('validation.category_parent_cycle')->translate();

            return;
        }

        /** @var Category|null $parent */
        $parent = Category::query()->whereKey($parentId)->first(['id', 'parent_id', 'type']);

        if (! $parent instanceof Category) {
            $fail('validation.exists')->translate();

            return;
        }

        if ($this->expectedType !== null && $parent->type !== $this->expectedType) {
            $fail('validation.category_parent_type_mismatch')->translate();

            return;
        }

        if ($this->currentCategoryId === null) {
            return;
        }

        /** @var array<int, true> $visited */
        $visited = [
            $this->currentCategoryId => true,
            $parent->id => true,
        ];

        $cursorParentId = $parent->parent_id;

        while ($cursorParentId !== null) {
            if (isset($visited[$cursorParentId])) {
                $fail('validation.category_parent_cycle')->translate();

                return;
            }

            $visited[$cursorParentId] = true;
            $ancestorParentId = Category::query()
                ->whereKey($cursorParentId)
                ->value('parent_id');

            $cursorParentId = is_int($ancestorParentId)
                ? $ancestorParentId
                : (is_numeric($ancestorParentId) ? (int) $ancestorParentId : null);
        }
    }

    /**
     * Normalize an input value into a positive integer primary key, or null when malformed.
     */
    private function normalizePositiveId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^[1-9]\d*$/', $value) === 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);

            return is_int($parsed) && $parsed > 0 ? $parsed : null;
        }

        return null;
    }
}
