<?php

declare(strict_types=1);

namespace App\Features\Auth\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

final class RoleGovernanceQueryService
{
    /**
     * List all `web`-guard Spatie roles with eager-loaded permissions and assigned user counts,
     * independent of the active request auth guard (`web` or `sanctum`).
     *
     * @return Collection<int, Role>
     */
    public function listRolesWithPermissionsAndUserCounts(): Collection
    {
        $userCountSubquery = DB::table('model_has_roles')
            ->selectRaw('COUNT(*)')
            ->whereColumn('model_has_roles.role_id', 'roles.id')
            ->where('model_has_roles.model_type', 'user');

        return Role::query()
            ->select('roles.*')
            ->selectSub($userCountSubquery, 'users_count')
            ->where('guard_name', 'web')
            ->with('permissions')
            ->orderBy('id')
            ->get();
    }
}
