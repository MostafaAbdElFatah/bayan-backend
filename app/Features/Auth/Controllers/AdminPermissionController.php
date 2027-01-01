<?php

declare(strict_types=1);

namespace App\Features\Auth\Controllers;

use App\Features\Auth\Resources\PermissionResource;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class AdminPermissionController
{
    /**
     * List the read-only catalog of 19 code-defined `PermissionName` capabilities (`GET /api/v1/admin/permissions`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Role::class);

        return PermissionResource::collection(PermissionName::cases());
    }
}
