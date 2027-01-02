<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
    Language::factory()->arabic()->default()->create();
});

describe('User active-status, multi-role/direct-permission sync, escalation block, and last-super-admin protection', function (): void {
    it('allows users.manage admins to list users, toggle active status with session/token revocation, and sync non-super-admin roles', function (): void {
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create();
        $targetUser->assignRole(RoleName::User->value);

        // Seed an active web session and Sanctum token for targetUser.
        DB::table('sessions')->insert([
            'id' => 'session-target-user-1',
            'user_id' => $targetUser->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);
        $targetUser->createToken('mobile-client');

        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
        $this->actingAs($reviewer)->getJson('/api/v1/admin/users')->assertForbidden();
        $this->actingAs($reviewer)->get('/admin/users')->assertForbidden();

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'email', 'is_active', 'roles', 'direct_permissions', 'permissions'],
                ],
            ]);

        $this->actingAs($admin)
            ->get('/admin/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/users/index')
                ->has('users.data')
                ->has('availableRoles')
                ->has('availablePermissions'),
            );

        // Deactivate targetUser -> revokes active sessions and Sanctum tokens.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$targetUser->id}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        expect($targetUser->fresh()?->is_active)->toBeFalse()
            ->and(DB::table('sessions')->where('user_id', $targetUser->id)->count())->toBe(0)
            ->and($targetUser->tokens()->count())->toBe(0);

        // Reactivate targetUser and assign multiple roles (translator + reviewer).
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$targetUser->id}", [
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$targetUser->id}/authorization", [
                'roles' => [RoleName::Translator->value, RoleName::Reviewer->value],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles', [RoleName::Reviewer->value, RoleName::Translator->value]);

        $refreshedTarget = $targetUser->fresh();
        expect($refreshedTarget?->hasRole(RoleName::Translator->value))->toBeTrue()
            ->and($refreshedTarget?->hasRole(RoleName::Reviewer->value))->toBeTrue()
            ->and($refreshedTarget?->checkPermissionTo(PermissionName::VersionsReviewContent->value, 'web'))->toBeTrue();
    });

    it('blocks non-super-admins from mutating super-admin accounts, granting or revoking admin/super-admin roles, or mutating direct permissions without roles.manage (403)', function (): void {
        $admin = User::factory()->admin()->create();
        $peerAdmin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $secondSuperAdmin = User::factory()->superAdmin()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        // Admin cannot deactivate or anonymize a super-admin (even when 2 super-admins exist).
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$secondSuperAdmin->id}", [
                'is_active' => false,
            ])
            ->assertForbidden();

        // Admin cannot modify roles/permissions on a super-admin.
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$secondSuperAdmin->id}/authorization", [
                'roles' => [RoleName::Admin->value],
            ])
            ->assertForbidden();

        // Admin cannot grant the super-admin role to a regular user or themselves.
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::SuperAdmin->value],
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$admin->id}/authorization", [
                'roles' => [RoleName::Admin->value, RoleName::SuperAdmin->value],
            ])
            ->assertForbidden();

        // Admin cannot grant the admin role to a regular user or revoke the admin role from another admin (FR-021).
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::Admin->value],
            ])
            ->assertForbidden();

        expect($contributor->fresh()?->hasRole(RoleName::Admin->value))->toBeFalse();

        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$peerAdmin->id}/authorization", [
                'roles' => [RoleName::Reviewer->value],
            ])
            ->assertForbidden();

        expect($peerAdmin->fresh()?->hasRole(RoleName::Admin->value))->toBeTrue();

        // Super-admin CAN grant and revoke the admin role on non-super-admin accounts.
        $this->actingAs($superAdmin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::Admin->value],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles', [RoleName::Admin->value]);

        expect($contributor->fresh()?->hasRole(RoleName::Admin->value))->toBeTrue();

        $this->actingAs($superAdmin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::User->value],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles', [RoleName::User->value]);

        expect($contributor->fresh()?->hasRole(RoleName::Admin->value))->toBeFalse();

        // Admin without roles.manage cannot assign direct permissions.
        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::User->value],
                'permissions' => [PermissionName::RolesManage->value],
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::User->value],
                'permissions' => [PermissionName::CategoriesManage->value],
            ])
            ->assertForbidden();

        // Super-admin CAN assign both roles and direct permissions immediately reflected in capabilities.
        $this->actingAs($superAdmin)
            ->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
                'roles' => [RoleName::User->value],
                'permissions' => [PermissionName::CategoriesManage->value, PermissionName::TagsManage->value],
            ])
            ->assertOk()
            ->assertJsonPath('data.direct_permissions', [
                PermissionName::CategoriesManage->value,
                PermissionName::TagsManage->value,
            ]);

        expect($contributor->fresh()?->checkPermissionTo(PermissionName::CategoriesManage->value, 'web'))->toBeTrue();
    });

    it('protects the last active super-admin from deactivation, anonymization, or losing the super-admin role with 409 LAST_SUPER_ADMIN_PROTECTED', function (): void {
        $soleActiveSuperAdmin = User::factory()->superAdmin()->create();
        $inactiveSuperAdmin = User::factory()->inactive()->superAdmin()->create();

        // Ensure historical record exists so anonymization path is also exercised safely.
        Question::factory()->approved()->create(['user_id' => $soleActiveSuperAdmin->id]);

        // Deactivating sole active super-admin (even though an inactive super-admin exists!) -> 409.
        $this->actingAs($soleActiveSuperAdmin)
            ->patchJson("/api/v1/admin/users/{$soleActiveSuperAdmin->id}", [
                'is_active' => false,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'LAST_SUPER_ADMIN_PROTECTED');

        // Anonymizing sole active super-admin -> 409.
        $this->actingAs($soleActiveSuperAdmin)
            ->patchJson("/api/v1/admin/users/{$soleActiveSuperAdmin->id}", [
                'anonymize' => true,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'LAST_SUPER_ADMIN_PROTECTED');

        // Stripping super-admin role from sole active super-admin -> 409.
        $this->actingAs($soleActiveSuperAdmin)
            ->putJson("/api/v1/admin/users/{$soleActiveSuperAdmin->id}/authorization", [
                'roles' => [RoleName::Admin->value],
                'permissions' => [],
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'LAST_SUPER_ADMIN_PROTECTED');

        // Activate the second super-admin -> now revoking super-admin from the first succeeds cleanly.
        $this->actingAs($soleActiveSuperAdmin)
            ->patchJson("/api/v1/admin/users/{$inactiveSuperAdmin->id}", [
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $reactivatedSuperAdmin = $inactiveSuperAdmin->fresh();
        expect($reactivatedSuperAdmin)->not->toBeNull();

        $this->actingAs($reactivatedSuperAdmin)
            ->putJson("/api/v1/admin/users/{$soleActiveSuperAdmin->id}/authorization", [
                'roles' => [RoleName::Admin->value],
                'permissions' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.roles', [RoleName::Admin->value]);

        expect($soleActiveSuperAdmin->fresh()?->hasRole(RoleName::SuperAdmin->value))->toBeFalse();
    });
});
