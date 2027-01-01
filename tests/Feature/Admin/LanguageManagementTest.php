<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Localization\AvailableLanguageProvider;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Language governance CRUD, single-default invariant, and default-deactivation protection', function (): void {
    it('enforces languages.manage permission boundaries across guests, standard roles, admins, and direct-permission holders', function (): void {
        Language::factory()->arabic()->default()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $delegatedManager = User::factory()->create();
        $delegatedManager->assignRole(RoleName::User->value);
        $delegatedManager->givePermissionTo(PermissionName::LanguagesManage->value);

        $payload = [
            'code' => 'fr',
            'name' => 'Français',
            'direction' => 'ltr',
            'is_active' => true,
            'is_default' => false,
        ];

        $this->getJson('/api/v1/admin/languages')->assertUnauthorized();
        $this->postJson('/api/v1/admin/languages', $payload)->assertUnauthorized();

        foreach ([$contributor, $translator, $reviewer] as $unauthorizedActor) {
            $this->actingAs($unauthorizedActor)
                ->getJson('/api/v1/admin/languages')
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->postJson('/api/v1/admin/languages', $payload)
                ->assertForbidden();
        }

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/languages', $payload)
            ->assertCreated()
            ->assertJsonPath('data.code', 'fr')
            ->assertJsonPath('data.direction', 'ltr')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_default', false);

        $this->actingAs($delegatedManager)
            ->postJson('/api/v1/admin/languages', [
                'code' => 'tr',
                'name' => 'Türkçe',
                'direction' => 'ltr',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'tr');
    });

    it('creates, updates, switches the sole default language atomically, and blocks deactivating or deleting the current default language with 409', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create(['is_default' => false]);
        $admin = User::factory()->admin()->create();

        // Validation guards: duplicate code, invalid direction, or inactive default creation.
        $this->actingAs($admin)
            ->postJson('/api/v1/admin/languages', [
                'code' => 'ar',
                'name' => 'Duplicate Arabic',
                'direction' => 'rtl',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/languages', [
                'code' => 'es',
                'name' => 'Español',
                'direction' => 'diagonal',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['direction']);

        $this->actingAs($admin)
            ->postJson('/api/v1/admin/languages', [
                'code' => 'de',
                'name' => 'Deutsch',
                'direction' => 'ltr',
                'is_active' => false,
                'is_default' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['is_default']);

        // Blocking deactivation or deletion of the sole default language (`ar`) -> 409 DEFAULT_LANGUAGE_PROTECTED.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$arabic->id}", [
                'is_active' => false,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'DEFAULT_LANGUAGE_PROTECTED');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$arabic->id}", [
                'is_default' => false,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'DEFAULT_LANGUAGE_PROTECTED');

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/languages/{$arabic->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'DEFAULT_LANGUAGE_PROTECTED');

        expect($arabic->fresh()?->is_default)->toBeTrue()
            ->and($arabic->fresh()?->is_active)->toBeTrue();

        // Deactivate English first, then promote it to default -> atomically reactivates English and clears Arabic default.
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$english->id}", [
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($admin)
            ->postJson("/api/v1/admin/languages/{$english->id}/default")
            ->assertOk()
            ->assertJsonPath('data.code', 'en')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_default', true);

        expect(Language::query()->where('is_default', true)->count())->toBe(1)
            ->and($english->fresh()?->is_default)->toBeTrue()
            ->and($english->fresh()?->is_active)->toBeTrue()
            ->and($arabic->fresh()?->is_default)->toBeFalse();

        // Creating a new language marked as default atomically takes over the single default slot.
        $urduResponse = $this->actingAs($admin)
            ->postJson('/api/v1/admin/languages', [
                'code' => 'ur',
                'name' => 'اردو',
                'direction' => 'rtl',
                'is_active' => true,
                'is_default' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'ur')
            ->assertJsonPath('data.direction', 'rtl')
            ->assertJsonPath('data.is_default', true);

        $urduId = (int) $urduResponse->json('data.id');

        expect(Language::query()->where('is_default', true)->pluck('id')->all())->toBe([$urduId])
            ->and(app(AvailableLanguageProvider::class)->getAvailableLanguages()[0]['code'])->toBe('ur');

        // Switch default back to Arabic via PATCH, then delete unused Urdu language cleanly (204).
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/languages/{$arabic->id}", [
                'is_default' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->actingAs($admin)
            ->deleteJson("/api/v1/admin/languages/{$urduId}")
            ->assertNoContent();

        expect(Language::query()->whereKey($urduId)->exists())->toBeFalse()
            ->and(Language::query()->where('is_default', true)->value('code'))->toBe('ar');
    });
});
