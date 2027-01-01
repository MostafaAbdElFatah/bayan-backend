<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
    Language::factory()->arabic()->default()->create();
});

describe('Spatie custom Role CRUD, read-only 19-Permission catalog, and 5-system-role protection', function (): void {
    it('restricts roles and permissions catalog management strictly to actors holding roles.manage', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $this->getJson('/api/v1/admin/permissions')->assertUnauthorized();
        $this->getJson('/api/v1/admin/roles')->assertUnauthorized();

        foreach ([$contributor, $translator, $reviewer, $admin] as $nonRoleManager) {
            $this->actingAs($nonRoleManager)->getJson('/api/v1/admin/permissions')->assertForbidden();
            $this->actingAs($nonRoleManager)->getJson('/api/v1/admin/roles')->assertForbidden();
            $this->actingAs($nonRoleManager)->postJson('/api/v1/admin/roles', [
                'name' => 'unauthorized-role',
                'permissions' => [PermissionName::TagsManage->value],
            ])->assertForbidden();
            $this->actingAs($nonRoleManager)->get('/admin/roles')->assertForbidden();
        }

        // Read-only catalog returns all 19 code-defined PermissionName cases.
        $permissionsResponse = $this->actingAs($superAdmin)
            ->getJson('/api/v1/admin/permissions')
            ->assertOk()
            ->assertJsonCount(count(PermissionName::cases()), 'data');

        $returnedNames = array_column($permissionsResponse->json('data'), 'name');
        $expectedNames = array_map(
            static fn (PermissionName $permission): string => $permission->value,
            PermissionName::cases(),
        );
        expect($returnedNames)->toEqualCanonicalizing($expectedNames);

        // Inertia Role & Permission Matrix page renders for super-admin.
        $this->actingAs($superAdmin)
            ->get('/admin/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/roles/index')
                ->has('roles', 5)
                ->has('permissions', count(PermissionName::cases())),
            );
    });

    it('creates, updates, assigns, and deletes custom Spatie roles while rejecting unknown permission names', function (): void {
        $superAdmin = User::factory()->superAdmin()->create();
        $curatorUser = User::factory()->create();
        $curatorUser->assignRole(RoleName::User->value);

        // Reject permissions not backed by PermissionName enum (422).
        $this->actingAs($superAdmin)
            ->postJson('/api/v1/admin/roles', [
                'name' => 'rogue-role',
                'permissions' => ['nonexistent.capability'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['permissions.0']);

        // Create custom role `taxonomy-curator` with categories.manage.
        $createResponse = $this->actingAs($superAdmin)
            ->postJson('/api/v1/admin/roles', [
                'name' => 'taxonomy-curator',
                'permissions' => [PermissionName::CategoriesManage->value],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'taxonomy-curator')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions', [PermissionName::CategoriesManage->value]);

        $customRoleId = (int) $createResponse->json('data.id');

        // Assign custom role to curatorUser and confirm immediate effective permissions.
        $this->actingAs($superAdmin)
            ->putJson("/api/v1/admin/users/{$curatorUser->id}/authorization", [
                'roles' => [RoleName::User->value, 'taxonomy-curator'],
                'permissions' => [],
            ])
            ->assertOk();

        expect($curatorUser->fresh()?->checkPermissionTo(PermissionName::CategoriesManage->value, 'web'))->toBeTrue()
            ->and($curatorUser->fresh()?->checkPermissionTo(PermissionName::TagsManage->value, 'web'))->toBeFalse();

        // Update custom role permissions (+ rename) and verify immediate cache flush & capability update.
        $this->actingAs($superAdmin)
            ->patchJson("/api/v1/admin/roles/{$customRoleId}", [
                'name' => 'senior-taxonomy-curator',
                'permissions' => [
                    PermissionName::CategoriesManage->value,
                    PermissionName::TagsManage->value,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'senior-taxonomy-curator')
            ->assertJsonPath('data.is_system', false);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $refreshedCurator = $curatorUser->fresh();
        expect($refreshedCurator?->hasRole('senior-taxonomy-curator'))->toBeTrue()
            ->and($refreshedCurator?->checkPermissionTo(PermissionName::TagsManage->value, 'web'))->toBeTrue();

        // Delete custom role cleanly (204).
        $this->actingAs($superAdmin)
            ->deleteJson("/api/v1/admin/roles/{$customRoleId}")
            ->assertNoContent();

        expect(Role::query()->whereKey($customRoleId)->exists())->toBeFalse()
            ->and($curatorUser->fresh()?->checkPermissionTo(PermissionName::TagsManage->value, 'web'))->toBeFalse();
    });

    it('blocks deleting, renaming, or mutating any of the 5 seeded system roles with 409 SYSTEM_ROLE_PROTECTED', function (): void {
        $superAdmin = User::factory()->superAdmin()->create();

        foreach (RoleName::cases() as $systemRoleEnum) {
            $systemRole = Role::findByName($systemRoleEnum->value, 'web');

            $this->actingAs($superAdmin)
                ->deleteJson("/api/v1/admin/roles/{$systemRole->id}")
                ->assertConflict()
                ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

            $this->actingAs($superAdmin)
                ->patchJson("/api/v1/admin/roles/{$systemRole->id}", [
                    'name' => "renamed-{$systemRoleEnum->value}",
                ])
                ->assertConflict()
                ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

            $this->actingAs($superAdmin)
                ->patchJson("/api/v1/admin/roles/{$systemRole->id}", [
                    'permissions' => [PermissionName::QuestionsSubmit->value],
                ])
                ->assertConflict()
                ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

            expect(Role::query()->whereKey($systemRole->id)->value('name'))->toBe($systemRoleEnum->value);
        }
    });
});
