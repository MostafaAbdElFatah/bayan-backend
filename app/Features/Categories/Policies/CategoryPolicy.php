<?php

declare(strict_types=1);

namespace App\Features\Categories\Policies;

use App\Features\Categories\Models\Category;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\PermissionName;

final class CategoryPolicy
{
    use ChecksUserPermissions;

    /**
     * Determine whether any visitor can browse public category trees.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can manage category taxonomy (`categories.manage`).
     */
    public function manage(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::CategoriesManage);
    }

    /**
     * Determine whether the user can create a category.
     */
    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can update a category.
     */
    public function update(User $user, Category $category): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can delete a category.
     */
    public function delete(User $user, Category $category): bool
    {
        return $this->manage($user);
    }
}
