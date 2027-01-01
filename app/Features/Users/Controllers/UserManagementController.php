<?php

declare(strict_types=1);

namespace App\Features\Users\Controllers;

use App\Features\Users\Models\User;
use App\Features\Users\Resources\AdminUserResource;
use App\Features\Users\Services\UserGovernanceQueryService;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserManagementController
{
    public function __construct(
        private readonly PaginationResolver $paginationResolver,
        private readonly UserGovernanceQueryService $queryService,
    ) {}

    /**
     * Render the Inertia Users & Multi-Role/Direct-Permission governance page (`GET /admin/users`).
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', User::class);

        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));
        $search = is_string($request->query('q')) ? $request->query('q') : null;
        $role = is_string($request->query('role')) ? $request->query('role') : null;
        $isActive = $request->has('is_active')
            ? filter_var($request->query('is_active'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE)
            : null;

        $isSuperAdmin = $actor->isActive() && $actor->hasRole(RoleName::SuperAdmin->value);
        $canManageDirectPermissions = $isSuperAdmin
            || $actor->checkPermissionTo(PermissionName::RolesManage->value, 'web');

        return Inertia::render('admin/users/index', [
            'users' => AdminUserResource::collection(
                $this->queryService->paginateUsers($perPage, $search, $role, $isActive),
            ),
            'availableRoles' => $this->queryService->listAssignableRoles(),
            'availablePermissions' => $this->queryService->listPermissionCatalog(),
            'filters' => [
                'q' => $search,
                'role' => $role,
                'is_active' => $isActive,
            ],
            'capabilities' => [
                'isSuperAdmin' => $isSuperAdmin,
                'canManageDirectPermissions' => $canManageDirectPermissions,
            ],
        ]);
    }
}
