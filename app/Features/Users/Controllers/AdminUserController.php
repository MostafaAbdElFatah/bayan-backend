<?php

declare(strict_types=1);

namespace App\Features\Users\Controllers;

use App\Features\Users\Actions\DeactivateOrAnonymizeUser;
use App\Features\Users\Actions\SyncUserAuthorization;
use App\Features\Users\Actions\UpdateUserStatus;
use App\Features\Users\Models\User;
use App\Features\Users\Requests\SyncUserAuthorizationRequest;
use App\Features\Users\Requests\UpdateUserStatusRequest;
use App\Features\Users\Resources\AdminUserResource;
use App\Features\Users\Services\UserGovernanceQueryService;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class AdminUserController
{
    public function __construct(
        private readonly PaginationResolver $paginationResolver,
        private readonly UserGovernanceQueryService $queryService,
    ) {}

    /**
     * List paginated users with roles and permissions (`GET /api/v1/admin/users`).
     */
    public function index(Request $request): AnonymousResourceCollection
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

        return AdminUserResource::collection(
            $this->queryService->paginateUsers($perPage, $search, $role, $isActive),
        );
    }

    /**
     * Update a user's `is_active` state or trigger PII anonymization (`PATCH /api/v1/admin/users/{user}`).
     */
    public function update(
        UpdateUserStatusRequest $request,
        User $user,
        UpdateUserStatus $updateUserStatus,
        DeactivateOrAnonymizeUser $anonymizeUser,
    ): AdminUserResource|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        if ($request->boolean('anonymize')) {
            $retainedAnonymizedRow = $anonymizeUser->handle($user);

            if (! $retainedAnonymizedRow) {
                return response()->json([
                    'data' => [
                        'id' => $user->id,
                        'is_active' => false,
                        'is_anonymized' => true,
                        'deleted' => true,
                    ],
                ]);
            }

            $reloaded = User::withTrashed()
                ->with(['roles.permissions', 'permissions'])
                ->findOrFail($user->id);

            return new AdminUserResource($reloaded);
        }

        $updated = $updateUserStatus->handle(
            actor: $actor,
            targetUser: $user,
            isActive: $request->boolean('is_active'),
        );

        return new AdminUserResource($updated);
    }

    /**
     * Synchronize Spatie roles and optional direct permissions (`PUT /api/v1/admin/users/{user}/authorization`).
     */
    public function syncAuthorization(
        SyncUserAuthorizationRequest $request,
        User $user,
        SyncUserAuthorization $syncUserAuthorization,
    ): AdminUserResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{roles: array<int, string>, permissions?: array<int, string>} $validated */
        $validated = $request->validated();

        $updated = $syncUserAuthorization->handle(
            actor: $actor,
            targetUser: $user,
            roleNames: array_values($validated['roles']),
            directPermissionNames: array_key_exists('permissions', $validated)
                ? array_values($validated['permissions'])
                : null,
        );

        return new AdminUserResource($updated);
    }
}
