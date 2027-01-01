<?php

declare(strict_types=1);

namespace App\Features\Tags\Requests;

use App\Features\Tags\Models\Tag;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StoreTagRequest extends FormRequest
{
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('create', Tag::class);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('slug'))) {
            $merged['slug'] = strtolower(trim($this->input('slug')));
        }

        if (! $this->has('translations') && ($this->has('language_id') || $this->has('name'))) {
            $merged['translations'] = [[
                'language_id' => $this->input('language_id'),
                'name' => $this->input('name'),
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
        return [
            'slug' => [
                'required',
                'string',
                'max:160',
                'alpha_dash:ascii',
                Rule::unique('tags', 'slug'),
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
            'translations.*.name' => ['required', 'string', 'max:120'],
        ];
    }
}
