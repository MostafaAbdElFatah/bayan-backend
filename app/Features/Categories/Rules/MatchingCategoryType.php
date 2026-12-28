<?php

declare(strict_types=1);

namespace App\Features\Categories\Rules;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Arr;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Validator;

final class MatchingCategoryType implements ValidationRule, ValidatorAwareRule
{
    private ?Validator $validator = null;

    /**
     * Cached category types keyed by category ID for the active validator instance.
     *
     * @var array<int, CategoryType|null>
     */
    private array $resolvedTypes = [];

    public function __construct(
        private readonly CategoryType $expectedType,
    ) {}

    /**
     * Set the current validator.
     */
    public function setValidator(Validator $validator): static
    {
        if ($this->validator !== $validator) {
            $this->validator = $validator;
            $this->resolvedTypes = [];
        }

        return $this;
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $categoryId = $this->normalizePositiveId($value);

        if ($categoryId === null) {
            $this->failValidation($fail);

            return;
        }

        $actualType = $this->resolveCategoryType($attribute, $categoryId);

        if ($actualType !== $this->expectedType) {
            $this->failValidation($fail);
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

    /**
     * Resolve the persisted CategoryType for a category ID, batching sibling wildcard items per validator run.
     */
    private function resolveCategoryType(string $attribute, int $categoryId): ?CategoryType
    {
        if ($this->validator === null) {
            return Category::query()->whereKey($categoryId)->first(['type'])?->type;
        }

        if (! array_key_exists($categoryId, $this->resolvedTypes)) {
            $idsToQuery = $this->collectUnresolvedCandidateIds($attribute, $categoryId);

            foreach ($idsToQuery as $id) {
                $this->resolvedTypes[$id] = null;
            }

            foreach (Category::query()->whereIn('id', $idsToQuery)->get(['id', 'type']) as $category) {
                $this->resolvedTypes[$category->id] = $category->type;
            }
        }

        return $this->resolvedTypes[$categoryId];
    }

    /**
     * Gather unresolved positive integer IDs from the target attribute and any sibling wildcard array items.
     *
     * @return list<int>
     */
    private function collectUnresolvedCandidateIds(string $attribute, int $categoryId): array
    {
        $candidateIds = [$categoryId];

        if ($this->validator !== null && str_contains($attribute, '.')) {
            $parentPath = substr($attribute, 0, (int) strrpos($attribute, '.'));
            $siblings = Arr::get($this->validator->getData(), $parentPath);

            if (is_array($siblings)) {
                foreach ($siblings as $siblingValue) {
                    $siblingId = $this->normalizePositiveId($siblingValue);

                    if ($siblingId !== null && ! array_key_exists($siblingId, $this->resolvedTypes)) {
                        $candidateIds[] = $siblingId;
                    }
                }
            }
        }

        return array_values(array_unique($candidateIds));
    }

    /**
     * Emit the localized validation failure message corresponding to the expected category type.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function failValidation(Closure $fail): void
    {
        $translationKey = match ($this->expectedType) {
            CategoryType::Question => 'validation.matching_question_category',
            CategoryType::Answer => 'validation.matching_answer_category',
        };

        $fail($translationKey)->translate();
    }
}
