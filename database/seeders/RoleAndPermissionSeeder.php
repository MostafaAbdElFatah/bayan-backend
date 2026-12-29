<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Seed all canonical permissions and the five baseline roles.
     */
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        $registrar->forgetCachedPermissions();

        foreach ($this->rolePermissionMap() as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions(array_map(
                static fn (PermissionName $permission): string => $permission->value,
                $permissions,
            ));
        }

        $registrar->forgetCachedPermissions();
    }

    /**
     * Define the baseline permission matrix for each seeded system role.
     *
     * @return array<string, list<PermissionName>>
     */
    private function rolePermissionMap(): array
    {
        $userPermissions = [
            PermissionName::QuestionsSubmit,
            PermissionName::CommentsCreate,
            PermissionName::AnswersSubmit,
            PermissionName::VersionsPropose,
            PermissionName::TranslationsSubmit,
        ];

        $translatorPermissions = [
            ...$userPermissions,
            PermissionName::TranslationsReview,
            PermissionName::VersionsReviewTranslations,
        ];

        $reviewerPermissions = [
            ...$translatorPermissions,
            PermissionName::QuestionsModerate,
            PermissionName::CommentsModerate,
            PermissionName::AnswersModerate,
            PermissionName::VersionsReviewContent,
        ];

        $adminPermissions = [
            ...$reviewerPermissions,
            PermissionName::QuestionsPublish,
            PermissionName::AnswersPublish,
            PermissionName::LanguagesManage,
            PermissionName::CategoriesManage,
            PermissionName::TagsManage,
            PermissionName::RelatedQuestionsManage,
            PermissionName::UsersManage,
        ];

        return [
            RoleName::User->value => $userPermissions,
            RoleName::Translator->value => $translatorPermissions,
            RoleName::Reviewer->value => $reviewerPermissions,
            RoleName::Admin->value => $adminPermissions,
            RoleName::SuperAdmin->value => PermissionName::cases(),
        ];
    }
}
