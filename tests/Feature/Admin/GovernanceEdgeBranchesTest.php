<?php

declare(strict_types=1);

use App\Features\Auth\Resources\PermissionResource;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Exceptions\CategoryHasChildrenConflictException;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Exceptions\LanguageInUseConflictException;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Actions\SyncRelatedQuestions;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Phase 8 Governance Policy, Resource, Action, and Controller edge branches', function (): void {
    it('exercises RolePolicy directly via a non-super-admin custom role holding roles.manage and PermissionResource input variants', function (): void {
        Language::factory()->arabic()->default()->create();

        $delegatedRoleManager = User::factory()->create();
        $delegatedRoleManager->assignRole(RoleName::User->value);
        $delegatedRoleManager->givePermissionTo(PermissionName::RolesManage->value);

        $regularUser = User::factory()->create();
        $regularUser->assignRole(RoleName::User->value);

        $systemAdminRole = Role::findByName(RoleName::Admin->value, 'web');

        // Non-super-admin without roles.manage gets denied by RolePolicy across viewAny/create/update/delete.
        expect(Gate::forUser($regularUser)->allows('viewAny', Role::class))->toBeFalse()
            ->and(Gate::forUser($regularUser)->allows('create', Role::class))->toBeFalse()
            ->and(Gate::forUser($regularUser)->allows('update', $systemAdminRole))->toBeFalse()
            ->and(Gate::forUser($regularUser)->allows('delete', $systemAdminRole))->toBeFalse();

        // Non-super-admin WITH roles.manage executes RolePolicy directly (no Gate::before bypass!).
        $this->actingAs($delegatedRoleManager)
            ->getJson('/api/v1/admin/roles')
            ->assertOk();

        $createdId = (int) $this->actingAs($delegatedRoleManager)
            ->postJson('/api/v1/admin/roles', [
                'name' => 'delegated-editor',
                'permissions' => [PermissionName::TagsManage->value],
            ])
            ->assertCreated()
            ->json('data.id');

        // Updating and deleting custom role via RolePolicy::update & RolePolicy::delete -> allowed.
        $this->actingAs($delegatedRoleManager)
            ->patchJson("/api/v1/admin/roles/{$createdId}", [
                'permissions' => [PermissionName::CategoriesManage->value],
            ])
            ->assertOk();

        $this->actingAs($delegatedRoleManager)
            ->deleteJson("/api/v1/admin/roles/{$createdId}")
            ->assertNoContent();

        // Attempting update or delete on a system role as non-super-admin triggers RolePolicy::systemRoleConflictResponse -> 409!
        $this->actingAs($delegatedRoleManager)
            ->patchJson("/api/v1/admin/roles/{$systemAdminRole->id}", [
                'name' => 'cannot-rename-admin',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

        $this->actingAs($delegatedRoleManager)
            ->deleteJson("/api/v1/admin/roles/{$systemAdminRole->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');

        // PermissionResource resolves Permission model instances and raw string fallbacks cleanly.
        $request = Request::create('/api/v1/admin/permissions', 'GET');
        $spatiePerm = Permission::findByName(PermissionName::TagsManage->value, 'web');

        expect((new PermissionResource($spatiePerm))->resolve($request)['name'])->toBe('tags.manage')
            ->and((new PermissionResource('custom.capability'))->resolve($request))->toBe([
                'name' => 'custom.capability',
                'domain' => 'custom',
                'label' => 'custom.capability',
            ]);
    });

    it('covers AdminLanguage/Category/Tag index endpoints, flat translation updates, language-in-use 409, category type-change guard, and clean-user force-delete anonymization', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $french = Language::factory()->create([
            'code' => 'fr',
            'name' => 'Français',
            'is_active' => true,
            'is_default' => false,
        ]);

        $admin = User::factory()->admin()->create();
        $tagsOnlyActor = User::factory()->create();
        $tagsOnlyActor->assignRole(RoleName::User->value);
        $tagsOnlyActor->givePermissionTo(PermissionName::TagsManage->value);

        // 1. AdminLanguageController::index, UpdateLanguage fields, and LanguageInUseConflictException (409).
        $this->actingAs($admin)
            ->getJson('/api/v1/admin/languages')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$french->id}", [
                'code' => 'fr-fr',
                'name' => 'Français (France)',
                'direction' => 'ltr',
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'fr-fr');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$french->id}", [
                'is_default' => true,
                'is_active' => false,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Reference French in a question translation -> hard-deleting French throws 409 LANGUAGE_IN_USE.
        $q1 = Question::factory()->approved()->create(['user_id' => $admin->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $q1->id,
            'language_id' => $french->id,
            'title' => 'Question en français',
            'body' => 'Texte détaillé de la question en français.',
        ]);

        $langInUseEx = new LanguageInUseConflictException($french->id, 'fr-fr');
        expect($langInUseEx->context()['error_code'])->toBe('LANGUAGE_IN_USE');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/languages/{$french->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'LANGUAGE_IN_USE');

        // 2. Categories: flat payload creation, AdminCategoryController::index, adding new language translation on update, no-op update, and parent type-change block.
        $parentCatId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'slug' => 'flat-parent-cat',
                'type' => 'question',
                'language_id' => $arabic->id,
                'name' => 'تصنيف أب مسطح',
                'description' => 'وصف التصنيف الأب',
            ])
            ->assertCreated()
            ->json('data.id');

        $childCatId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/categories', [
                'slug' => 'flat-child-cat',
                'type' => CategoryType::Question->value,
                'parent_id' => $parentCatId,
                'language_id' => $arabic->id,
                'name' => 'تصنيف فرعي',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/categories?lang=en')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Cannot change parent category's type to Answer while Question child exists -> 422.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$parentCatId}", [
                'type' => CategoryType::Answer->value,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);

        // Update child category: change slug, add English translation (flat), and repeat no-op same English translation.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$childCatId}", [
                'slug' => 'renamed-child-cat',
                'parent_id' => null,
                'language_id' => $english->id,
                'name' => 'Renamed Child Category',
                'description' => 'English overview',
            ])
            ->assertOk()
            ->assertJsonPath('data.slug', 'renamed-child-cat');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/categories/{$childCatId}", [
                'type' => CategoryType::Answer->value,
                'language_id' => $english->id,
                'name' => 'Renamed Child Category',
                'description' => 'English overview',
            ])
            ->assertOk()
            ->assertJsonPath('data.type', CategoryType::Answer->value);

        $catChildrenEx = new CategoryHasChildrenConflictException($parentCatId);
        expect($catChildrenEx->context()['category_id'])->toBe($parentCatId);

        // 3. Tags: flat payload creation, AdminTagController::index, adding new language + updating slug + no-op update.
        $tagId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/admin/tags', [
                'slug' => 'flat-tag',
                'language_id' => $arabic->id,
                'name' => 'وسم مسطح',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/tags?lang=en')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/tags/{$tagId}", [
                'slug' => 'updated-flat-tag',
                'language_id' => $english->id,
                'name' => 'Updated Flat Tag',
            ])
            ->assertOk()
            ->assertJsonPath('data.slug', 'updated-flat-tag');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/tags/{$tagId}", [
                'language_id' => $english->id,
                'name' => 'Updated Flat Tag',
            ])
            ->assertOk();

        // 4. Related Questions: body-based POST /api/v1/admin/questions/{question}/related + populated /admin/taxonomy Inertia overview (including fallback language & single-permission actor).
        $q2 = Question::factory()->approved()->create(['user_id' => $admin->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $q2->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال الثاني المرتبط',
            'body' => 'متن السؤال الثاني المرتبط.',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/questions/{$q1->id}/related", [
                'related_question_id' => $q2->id,
            ])
            ->assertCreated();

        // Idempotent Action calls (existing link & self unlink no-op).
        $syncRelated = app(SyncRelatedQuestions::class);
        expect($syncRelated->link($admin, $q1, $q2)->question_id)->toBe(min($q1->id, $q2->id));
        $syncRelated->unlink($admin, $q1, $q1);
        expect(fn () => $syncRelated->link($admin, $q1, $q1))->toThrow(InvalidArgumentException::class);

        // Render `/admin/taxonomy?lang=en` with populated categories, tags, and related pairs (exercising fallback translation resolution in TaxonomyGovernanceOverviewService!).
        $this->actingAs($admin)
            ->get('/admin/taxonomy?lang=en')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/taxonomy/index')
                ->has('categories', 2)
                ->has('tags', 1)
                ->has('relatedQuestions', 1)
                ->has('questionOptions', 2),
            );

        $this->actingAs($tagsOnlyActor)
            ->get('/admin/taxonomy')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('capabilities.canManageLanguages', false)
                ->where('capabilities.canManageTags', true)
                ->where('categories', []),
            );

        // 5. AdminUserController filters (`?q=`, `?role=`, `?is_active=`) and clean-user force-delete anonymization!
        $cleanUser = User::factory()->create(['name' => 'Ephemeral Clean Account', 'email' => 'ephemeral@bayan.test']);
        $cleanUser->assignRole(RoleName::User->value);

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/users?q=ephemeral&role=user&is_active=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)
            ->get('/admin/users?q=ephemeral&role=user&is_active=1')
            ->assertOk();

        // Anonymizing an account with zero authored/reviewed historical records force-deletes the row cleanly.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$cleanUser->id}", [
                'anonymize' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        expect(User::withTrashed()->whereKey($cleanUser->id)->exists())->toBeFalse();

        // Also test anonymizing an account WITH historical records via AdminUserController (`retainedAnonymizedRow === true`).
        $historicalUser = User::factory()->create();
        $historicalUser->assignRole(RoleName::User->value);
        Question::factory()->pending()->create(['user_id' => $historicalUser->id]);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/users/{$historicalUser->id}", [
                'anonymize' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_anonymized', true)
            ->assertJsonPath('data.is_active', false);
    });
});
