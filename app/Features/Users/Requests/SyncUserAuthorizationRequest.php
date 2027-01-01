<?php

declare(strict_types=1);

namespace App\Features\Users\Requests;

use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

final class SyncUserAuthorizationRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var User|null $actor */
        $actor = $this->user();
        $target = $this->route('user');

        if (! $actor instanceof User || ! $target instanceof User) {
            return Response::deny();
        }

        $rawRoles = $this->input('roles');
        /** @var list<string>|null $requestedRoles */
        $requestedRoles = is_array($rawRoles)
            ? array_values(array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $rawRoles))
            : null;

        $rawPermissions = $this->input('permissions');
        /** @var list<string>|null $requestedPermissions */
        $requestedPermissions = is_array($rawPermissions)
            ? array_values(array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $rawPermissions))
            : null;

        $policyDecision = Gate::forUser($actor)->inspect(
            'syncAuthorization',
            [$target, $requestedRoles, $requestedPermissions],
        );

        if ($policyDecision->denied()) {
            return $policyDecision;
        }

        // Prevent indirect privilege escalation via assigning a custom role containing `roles.manage` without holding `roles.manage`.
        if (
            $requestedRoles !== null
            && $requestedRoles !== []
            && ! $actor->hasRole(RoleName::SuperAdmin->value)
            && ! $actor->checkPermissionTo(PermissionName::RolesManage->value, 'web')
        ) {
            $grantsRolesManage = Role::query()
                ->where('guard_name', 'web')
                ->whereIn('name', $requestedRoles)
                ->whereHas(
                    'permissions',
                    static fn ($query) => $query->where('name', PermissionName::RolesManage->value),
                )
                ->exists();

            if ($grantsRolesManage) {
                return Response::deny();
            }
        }

        return Response::allow();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array'],
            'roles.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => [
                'required',
                'string',
                'distinct',
                Rule::enum(PermissionName::class),
            ],
        ];
    }
}
