<?php

declare(strict_types=1);

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Actions\CreateCustomRole;
use App\Features\Auth\Actions\DeleteCustomRole;
use App\Features\Auth\Actions\UpdateRolePermissions;
use App\Features\Auth\Requests\StoreCustomRoleRequest;
use App\Features\Auth\Requests\UpdateCustomRoleRequest;
use App\Features\Auth\Resources\RoleResource;
use App\Features\Auth\Services\RoleGovernanceQueryService;
use App\Features\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class AdminRoleController
{
    /**
     * List all Spatie roles with assigned permissions and user counts (`GET /api/v1/admin/roles`).
     */
    public function index(
        Request $request,
        RoleGovernanceQueryService $queryService,
    ): AnonymousResourceCollection {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Role::class);

        return RoleResource::collection(
            $queryService->listRolesWithPermissionsAndUserCounts(),
        );
    }

    /**
     * Create a custom Spatie role (`POST /api/v1/admin/roles`).
     */
    public function store(
        StoreCustomRoleRequest $request,
        CreateCustomRole $createCustomRole,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name: string, permissions: array<int, string>} $validated */
        $validated = $request->validated();

        $role = $createCustomRole->handle(
            actor: $actor,
            name: $validated['name'],
            permissionNames: array_values($validated['permissions']),
        );

        return (new RoleResource($role))
            ->response($request)
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Update a custom Spatie role's name and/or permissions (`PATCH /api/v1/admin/roles/{role}`).
     */
    public function update(
        UpdateCustomRoleRequest $request,
        Role $role,
        UpdateRolePermissions $updateRolePermissions,
    ): RoleResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{name?: string, permissions?: array<int, string>} $validated */
        $validated = $request->validated();

        $updated = $updateRolePermissions->handle(
            actor: $actor,
            role: $role,
            permissionNames: array_key_exists('permissions', $validated)
                ? array_values($validated['permissions'])
                : null,
            newName: $validated['name'] ?? null,
        );

        return new RoleResource($updated);
    }

    /**
     * Delete a custom Spatie role (`DELETE /api/v1/admin/roles/{role}`).
     */
    public function destroy(
        Request $request,
        Role $role,
        DeleteCustomRole $deleteCustomRole,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $deleteCustomRole->handle($actor, $role);

        return response()->noContent();
    }
}
