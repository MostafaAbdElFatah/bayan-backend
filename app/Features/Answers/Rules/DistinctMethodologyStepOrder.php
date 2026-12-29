<?php

declare(strict_types=1);

namespace App\Features\Answers\Rules;

use App\Features\Answers\Enums\MethodologyType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final class DistinctMethodologyStepOrder implements ValidationRule
{
    /**
     * Run the validation rule against an ordered methodology steps collection.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            $fail('validation.array')->translate();

            return;
        }

        /** @var array<int, true> $seenOrders */
        $seenOrders = [];

        foreach ($value as $index => $step) {
            if (! is_array($step)) {
                $fail("{$attribute}.{$index}", 'validation.array')->translate();

                continue;
            }

            $this->validateStepOrder($attribute, $index, $step['step_order'] ?? null, $seenOrders, $fail);
            $this->validateMethodologyType($attribute, $index, $step['methodology_type'] ?? null, $fail);
        }
    }

    /**
     * Ensure step_order is a positive integer (>= 1) that has not appeared earlier in the payload.
     *
     * @param  array<int, true>  $seenOrders
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function validateStepOrder(
        string $attribute,
        int|string $index,
        mixed $rawStepOrder,
        array &$seenOrders,
        Closure $fail,
    ): void {
        $stepOrder = $this->normalizePositiveInt($rawStepOrder);

        if ($stepOrder === null) {
            $fail("{$attribute}.{$index}.step_order", 'validation.invalid_methodology_step_order')->translate();

            return;
        }

        if (isset($seenOrders[$stepOrder])) {
            $fail("{$attribute}.{$index}.step_order", 'validation.distinct_methodology_step_order')->translate();

            return;
        }

        $seenOrders[$stepOrder] = true;
    }

    /**
     * Ensure methodology_type resolves to one of the 7 canonical MethodologyType cases (1..7).
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function validateMethodologyType(
        string $attribute,
        int|string $index,
        mixed $rawMethodologyType,
        Closure $fail,
    ): void {
        if ($this->resolveMethodologyType($rawMethodologyType) === null) {
            $fail("{$attribute}.{$index}.methodology_type", 'validation.invalid_methodology_type')->translate();
        }
    }

    /**
     * Resolve a valid MethodologyType case from an enum instance, int (1..7), or canonical numeric string ('1'..'7').
     */
    private function resolveMethodologyType(mixed $value): ?MethodologyType
    {
        if ($value instanceof MethodologyType) {
            return $value;
        }

        $parsed = $this->normalizePositiveInt($value);

        return $parsed !== null ? MethodologyType::tryFrom($parsed) : null;
    }

    /**
     * Normalize an input value into a positive integer (>= 1), or null when malformed.
     */
    private function normalizePositiveInt(mixed $value): ?int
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
