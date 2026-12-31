<?php

declare(strict_types=1);

namespace App\Features\Dbml\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GenerateDbmlRequest extends FormRequest
{
    public function authorize(): Response
    {
        if (! app()->isLocal()) {
            return Response::denyAsNotFound();
        }

        return $this->user() !== null
            ? Response::allow()
            : Response::deny();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', 'string', Rule::in(['default', 'custom'])],
            'connection_url' => [
                'nullable',
                'string',
                'max:1024',
                Rule::requiredIf(fn (): bool => $this->input('mode') === 'custom'),
            ],
            'driver' => ['nullable', 'string', Rule::in(['pgsql', 'mysql', 'mariadb', 'sqlite'])],
            'schema' => ['nullable', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_]+$/'],
            'include_system_tables' => ['sometimes', 'boolean'],
            'include_indexes' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'connection_url.required' => 'Enter a read-only database connection URL or SQLite file path.',
            'schema.regex' => 'Schema name may only contain letters, numbers, and underscores.',
        ];
    }
}
