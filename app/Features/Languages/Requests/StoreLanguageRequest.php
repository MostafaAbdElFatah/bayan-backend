<?php

declare(strict_types=1);

namespace App\Features\Languages\Requests;

use App\Features\Languages\Models\Language;
use App\Shared\Enums\TextDirection;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreLanguageRequest extends FormRequest
{
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('create', Language::class);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('code'))) {
            $merged['code'] = strtolower(trim($this->input('code')));
        }

        if ($this->has('direction')) {
            $resolvedDirection = TextDirection::tryFromMixed($this->input('direction'));

            if ($resolvedDirection !== null) {
                $merged['direction'] = $resolvedDirection->value;
            }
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
        return [
            'code' => [
                'required',
                'string',
                'max:10',
                'regex:/^[a-z]{2,3}(?:-[a-z0-9]{2,6})?$/',
                Rule::unique('languages', 'code'),
            ],
            'name' => ['required', 'string', 'max:100'],
            'direction' => ['required', Rule::enum(TextDirection::class)],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->boolean('is_default') && $this->has('is_active') && ! $this->boolean('is_active')) {
                $validator->errors()->add(
                    'is_default',
                    (string) __('validation.default_language_must_be_active'),
                );
            }
        });
    }
}
