<?php

declare(strict_types=1);

namespace App\Features\Languages\Policies;

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Authorization\Concerns\ChecksUserPermissions;
use App\Shared\Enums\PermissionName;

final class LanguagePolicy
{
    use ChecksUserPermissions;

    /**
     * Determine whether any visitor can list active public languages.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can inspect and manage all languages (`languages.manage`).
     */
    public function manage(User $user): bool
    {
        return $this->hasPermission($user, PermissionName::LanguagesManage);
    }

    /**
     * Determine whether the user can create a new language.
     */
    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can update a language or switch default language.
     */
    public function update(User $user, Language $language): bool
    {
        return $this->manage($user);
    }

    /**
     * Determine whether the user can delete a non-default language.
     */
    public function delete(User $user, Language $language): bool
    {
        return $this->manage($user);
    }
}
