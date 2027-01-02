<?php

declare(strict_types=1);

use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    config()->set('app.debug', false);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Account deletion anonymization and credential revocation', function (): void {
    it('anonymizes PII, revokes sessions/passkeys/2FA, detaches Spatie roles and permissions, and preserves foreign-key lineage when historical records exist', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $author = User::factory()->withTwoFactor()->create([
            'name' => 'Dr. Kareem Mansour',
            'email' => 'kareem@example.com',
        ]);
        $author->assignRole([RoleName::User->value, RoleName::Translator->value]);
        $author->givePermissionTo(PermissionName::QuestionsModerate->value);

        $question = Question::factory()->approved()->create([
            'user_id' => $author->id,
        ]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
        ]);
        $version = Version::factory()->forVersionable($translation)->approved()->create([
            'submitted_by' => $author->id,
        ]);

        DB::table('passkeys')->insert([
            'user_id' => $author->id,
            'name' => 'MacBook Touch ID',
            'credential_id' => 'cred-kareem-001',
            'credential' => json_encode(['id' => 'cred-kareem-001'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'session-kareem-001',
            'user_id' => $author->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
            'payload' => 'serialized-session-payload',
            'last_activity' => now()->getTimestamp(),
        ]);
        DB::table('password_reset_tokens')->insert([
            'email' => 'kareem@example.com',
            'token' => 'reset-token-hash',
            'created_at' => now(),
        ]);
        $author->createToken('cli-integration-token');

        $response = $this->actingAs($author)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();

        expect(User::query()->find($author->id))->toBeNull();
        $anonymized = User::withTrashed()->find($author->id);

        expect($anonymized)->not->toBeNull();
        expect($anonymized?->is_active)->toBeFalse();
        expect($anonymized?->deleted_at)->not->toBeNull();
        expect($anonymized?->trashed())->toBeTrue();
        expect($anonymized?->isAnonymized())->toBeTrue();
        expect($anonymized?->name)->not->toBe('Dr. Kareem Mansour');
        expect($anonymized?->email)->not->toBe('kareem@example.com');
        expect($anonymized?->email_verified_at)->toBeNull();
        expect($anonymized?->remember_token)->toBeNull();
        expect($anonymized?->two_factor_secret)->toBeNull();
        expect($anonymized?->two_factor_recovery_codes)->toBeNull();
        expect($anonymized?->two_factor_confirmed_at)->toBeNull();
        expect(Hash::check('password', (string) $anonymized?->password))->toBeFalse();

        expect($anonymized?->roles()->count())->toBe(0);
        expect($anonymized?->permissions()->count())->toBe(0);
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $author->id]);
        $this->assertDatabaseMissing('model_has_permissions', ['model_id' => $author->id]);
        $this->assertDatabaseMissing('passkeys', ['user_id' => $author->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $author->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'kareem@example.com']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_type' => 'user', 'tokenable_id' => $author->id]);

        $this->assertModelExists($question);
        $this->assertModelExists($translation);
        $this->assertModelExists($comment);
        $this->assertModelExists($version);
        expect($question->fresh()?->user_id)->toBe($author->id);
        expect($translation->fresh()?->translated_by)->toBe($author->id);
        expect($comment->fresh()?->user_id)->toBe($author->id);
        expect($version->fresh()?->submitted_by)->toBe($author->id);
    });

    it('anonymizes rather than hard-deletes a reviewer account whose historical footprint is review attribution and version comments', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $reviewer = User::factory()->reviewer()->create([
            'name' => 'Reviewer Fatima',
            'email' => 'fatima.reviewer@example.com',
        ]);
        $contributor = User::factory()->create();

        $question = Question::factory()->approved()->create([
            'user_id' => $contributor->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $version = Version::factory()->forVersionable($question)->approved()->create([
            'submitted_by' => $contributor->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $versionComment = VersionComment::factory()->general()->create([
            'version_id' => $version->id,
            'user_id' => $reviewer->id,
        ]);

        $response = $this->actingAs($reviewer)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();

        expect(User::query()->find($reviewer->id))->toBeNull();
        $anonymizedReviewer = User::withTrashed()->find($reviewer->id);

        expect($anonymizedReviewer)->not->toBeNull();
        expect($anonymizedReviewer?->is_active)->toBeFalse();
        expect($anonymizedReviewer?->deleted_at)->not->toBeNull();
        expect($anonymizedReviewer?->trashed())->toBeTrue();
        expect($anonymizedReviewer?->roles()->count())->toBe(0);
        expect($question->fresh()?->reviewed_by)->toBe($reviewer->id);
        expect($version->fresh()?->reviewed_by)->toBe($reviewer->id);
        $this->assertModelExists($versionComment);
    });

    it('hard-deletes an account with zero historical records while detaching its Spatie roles and permissions', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $cleanUser = User::factory()->create();
        $cleanUser->assignRole(RoleName::User->value);
        $cleanUser->givePermissionTo(PermissionName::TranslationsSubmit->value);

        $response = $this->actingAs($cleanUser)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        expect($cleanUser->fresh())->toBeNull();
        $this->assertDatabaseMissing('model_has_roles', ['model_id' => $cleanUser->id]);
        $this->assertDatabaseMissing('model_has_permissions', ['model_id' => $cleanUser->id]);
    });
});

describe('Last active super-admin lockout protection on account deletion', function (): void {
    it('returns 409 LAST_SUPER_ADMIN_PROTECTED and blocks self-deletion of the sole active super-admin even when inactive super-admins or active admins exist', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $soleActiveSuperAdmin = User::factory()->superAdmin()->create([
            'email' => 'root@example.com',
        ]);
        User::factory()->superAdmin()->inactive()->create();
        User::factory()->admin()->create();

        $response = $this->actingAs($soleActiveSuperAdmin)->deleteJson(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertConflict()
            ->assertJsonPath('code', LastSuperAdminProtectedException::ERROR_CODE);

        $freshSuperAdmin = $soleActiveSuperAdmin->fresh();

        expect($freshSuperAdmin)->not->toBeNull();
        expect($freshSuperAdmin?->is_active)->toBeTrue();
        expect($freshSuperAdmin?->deleted_at)->toBeNull();
        expect($freshSuperAdmin?->email)->toBe('root@example.com');
        expect($freshSuperAdmin?->hasRole(RoleName::SuperAdmin->value))->toBeTrue();

        $inertiaResponse = $this->actingAs($soleActiveSuperAdmin)
            ->from(route('profile.edit'))
            ->withHeader('X-Inertia', 'true')
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $inertiaResponse->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors(['domain']);

        $htmlResponse = $this->withoutHeader('X-Inertia')
            ->actingAs($soleActiveSuperAdmin)
            ->delete(route('profile.destroy'), [
                'password' => 'password',
            ]);

        $htmlResponse->assertConflict();
    });

    it('allows a super-admin to delete and anonymize their own account when at least one other active super-admin remains', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $departingSuperAdmin = User::factory()->superAdmin()->create([
            'name' => 'Departing Super Admin',
            'email' => 'departing-root@example.com',
        ]);
        $remainingSuperAdmin = User::factory()->superAdmin()->create([
            'email' => 'remaining-root@example.com',
        ]);

        Question::factory()->approved()->create([
            'user_id' => $departingSuperAdmin->id,
            'reviewed_by' => $departingSuperAdmin->id,
        ]);

        $response = $this->actingAs($departingSuperAdmin)->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();

        $freshDeparting = $departingSuperAdmin->fresh();
        $freshRemaining = $remainingSuperAdmin->fresh();

        expect($freshDeparting?->is_active)->toBeFalse();
        expect($freshDeparting?->deleted_at)->not->toBeNull();
        expect($freshDeparting?->trashed())->toBeTrue();
        expect($freshDeparting?->roles()->count())->toBe(0);
        expect($freshRemaining?->is_active)->toBeTrue();
        expect($freshRemaining?->hasRole(RoleName::SuperAdmin->value))->toBeTrue();
    });
});
