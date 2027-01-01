<?php

declare(strict_types=1);

namespace App\Features\Auth\Requests;

use App\Shared\Enums\PermissionName;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class StoreCustomRoleRequest extends FormRequest
{
    public function authorize(): Response
    {
        $actor = $this->user();

        if ($actor === null) {
            return Response::deny();
        }

        return Gate::forUser($actor)->inspect('create', Role::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge([
                'name' => strtolower(trim($this->input('name'))),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('roles', 'name')->where('guard_name', 'web'),
            ],
            'permissions' => ['present', 'array'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::enum(PermissionName::class),
            ],
        ];
    }
}
