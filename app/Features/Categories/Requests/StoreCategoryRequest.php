<?php

declare(strict_types=1);

namespace App\Features\Categories\Requests;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Rules\NoCategoryParentCycle;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StoreCategoryRequest extends FormRequest
{
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('create', Category::class);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('slug'))) {
            $merged['slug'] = strtolower(trim($this->input('slug')));
        }

        if ($this->has('type')) {
            $resolvedType = CategoryType::tryFromMixed($this->input('type'));

            if ($resolvedType !== null) {
                $merged['type'] = $resolvedType->value;
            }
        }

        if (! $this->has('translations') && ($this->has('language_id') || $this->has('name'))) {
            $merged['translations'] = [[
                'language_id' => $this->input('language_id'),
                'name' => $this->input('name'),
                'description' => $this->input('description'),
            ]];
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $expectedType = CategoryType::tryFromMixed($this->input('type'));

        return [
            'slug' => [
                'required',
                'string',
                'max:160',
                'alpha_dash:ascii',
                Rule::unique('categories', 'slug'),
            ],
            'type' => ['required', Rule::enum(CategoryType::class)],
            'parent_id' => [
                'nullable',
                'integer',
                new NoCategoryParentCycle($expectedType),
            ],
            'translations' => ['required', 'array', 'min:1'],
            'translations.*.language_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('languages', 'id')->where(
                    static fn (Builder $query): Builder => $query->where('is_active', true),
                ),
            ],
            'translations.*.name' => ['required', 'string', 'max:160'],
            'translations.*.description' => ['nullable', 'string'],
        ];
    }
}
