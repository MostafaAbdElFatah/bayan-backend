<?php

declare(strict_types=1);

namespace App\Features\Tags\Policies;

use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\PermissionName;

final class TagPolicy
{
    use ChecksUserPermissions;

    /**
     * Determine whether any visitor can browse public tags.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can manage tags (`tags.manage`).
     */
    public function manage(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::TagsManage);
    }

    /**
     * Determine whether the user can create a tag.
     */
    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can update a tag.
     */
    public function update(User $user, Tag $tag): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can delete a tag.
     */
    public function delete(User $user, Tag $tag): bool
    {
        return $this->manage($user);
    }
}
