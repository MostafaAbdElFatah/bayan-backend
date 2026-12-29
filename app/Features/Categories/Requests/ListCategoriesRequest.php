<?php

declare(strict_types=1);

namespace App\Features\Categories\Requests;

use App\Features\Categories\Enums\CategoryType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListCategoriesRequest extends FormRequest
{
    /**
     * Allow public read access to the category tree endpoint.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize legacy string category type query values ('question' / 'answer') at the HTTP boundary.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('type')) {
            return;
        }

        $rawType = $this->input('type');

        if (is_string($rawType)) {
            $resolved = CategoryType::tryFromLegacyString($rawType);

            if ($resolved !== null) {
                $this->merge(['type' => $resolved->value]);
            }
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::enum(CategoryType::class)],
        ];
    }

    /**
     * Resolve the validated CategoryType filter when supplied.
     */
    public function categoryType(): ?CategoryType
    {
        return CategoryType::tryFromMixed($this->validated('type'));
    }
}
