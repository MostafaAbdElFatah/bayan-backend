<?php

declare(strict_types=1);

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Resources\PermissionResource;
use App\Features\Auth\Resources\RoleResource;
use App\Features\Auth\Services\RoleGovernanceQueryService;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class RoleManagementController
{
    /**
     * Render the `super-admin` Roles & 19-Permission Matrix governance page (`GET /admin/roles`).
     */
    public function index(
        Request $request,
        RoleGovernanceQueryService $queryService,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Role::class);

        $roles = $queryService->listRolesWithPermissionsAndUserCounts();

        return Inertia::render('admin/roles/index', [
            'roles' => RoleResource::collection($roles)->resolve($request),
            'permissions' => PermissionResource::collection(PermissionName::cases())->resolve($request),
        ]);
    }
}
