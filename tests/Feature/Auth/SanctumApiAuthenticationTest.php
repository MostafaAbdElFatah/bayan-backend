<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
});

describe('Laravel Sanctum /api/v1 dual SPA and Bearer token authentication', function (): void {
    it('authenticates active verified users via Sanctum personal access Bearer tokens without actingAs', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $plainTextToken = $contributor->createToken('mobile-client')->plainTextToken;

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/me/submissions')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['questions', 'answers', 'versions'],
            ]);

        $this->withToken($plainTextToken)
            ->postJson('/api/v1/questions', [
                'title' => 'Authentic Sanctum Bearer Question Submission',
                'body' => 'This inquiry verifies stateless personal access token authentication end-to-end.',
            ])
            ->assertCreated();
    });

    it('authenticates first-party SPA session requests via statefulApi cookies and Origin header', function (): void {
        $contributor = User::factory()->create([
            'email' => 'spa.contributor@example.com',
        ]);
        $contributor->assignRole(RoleName::User->value);

        $this->post('/login', [
            'email' => 'spa.contributor@example.com',
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        $this->withHeader('Referer', 'http://localhost/dashboard')
            ->getJson('/api/v1/me/submissions')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['questions', 'answers', 'versions'],
            ]);
    });

    it('returns 401 for missing or malformed Bearer tokens on protected /api/v1 endpoints', function (): void {
        $this->getJson('/api/v1/me/submissions')
            ->assertUnauthorized();

        $this->withToken('invalid-token-value')
            ->postJson('/api/v1/questions', [
                'title' => 'Unauthorized Question',
                'body' => 'Should be rejected with 401 before reaching validation or action.',
            ])
            ->assertUnauthorized();
    });

    it('enforces email verification (403) on protected /api/v1 endpoints even with a valid Bearer token', function (): void {
        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole(RoleName::User->value);
        $plainTextToken = $unverified->createToken('unverified-token')->plainTextToken;

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/me/submissions')
            ->assertForbidden();

        $this->withToken($plainTextToken)
            ->postJson('/api/v1/questions', [
                'title' => 'Unverified API Submission',
                'body' => 'Unverified accounts must be blocked on protected API routes.',
            ])
            ->assertForbidden();
    });

    it('blocks deactivated accounts with 403 ACCOUNT_INACTIVE when authenticating via stateless Bearer token', function (): void {
        $deactivated = User::factory()->inactive()->create();
        $deactivated->assignRole(RoleName::User->value);
        $plainTextToken = $deactivated->createToken('deactivated-token')->plainTextToken;

        $this->withToken($plainTextToken)
            ->withHeader('X-Locale', 'en')
            ->getJson('/api/v1/me/submissions')
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Your account is deactivated.',
                'code' => 'ACCOUNT_INACTIVE',
            ]);
    });

    it('resolves optional Bearer token identity on public revision history endpoints', function (): void {
        $arabic = Language::query()->where('code', 'ar')->firstOrFail();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);

        $v1 = Version::factory()->forVersionable($question)->approved()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'submitted_by' => $author->id,
        ]);

        $this->getJson("/api/v1/versions/question/{$question->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $authorToken = $author->createToken('history-reader')->plainTextToken;

        $this->withToken($authorToken)
            ->getJson("/api/v1/versions/question/{$question->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });
});
