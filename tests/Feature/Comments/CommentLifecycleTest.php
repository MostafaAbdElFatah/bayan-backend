<?php

declare(strict_types=1);

use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Creating comments on published questions', function (): void {
    it('returns 401 when an unauthenticated guest posts to POST /api/v1/questions/{question}/comments', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $response = $this->postJson("/api/v1/questions/{$question->id}/comments", [
            'language_code' => 'ar',
            'body' => 'محاولة تعليق من زائر غير مسجل.',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('comments', 0);
    });

    it('returns 403 when an authenticated user lacks the comments.create permission', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $unprivilegedUser = User::factory()->create();

        $response = $this->actingAs($unprivilegedUser)->postJson("/api/v1/questions/{$question->id}/comments", [
            'language_code' => 'ar',
            'body' => 'محاولة تعليق من حساب يفتقر لصلاحية إنشاء التعليقات.',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('comments', 0);
    });

    it('creates a comment in an active language, records Version #1, and includes it on the published question detail', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $contributor = User::factory()->create(['name' => 'Mariam Scholar']);
        $contributor->assignRole(RoleName::User->value);

        $response = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/comments", [
            'language_code' => 'ar',
            'body' => 'تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.language_code', 'ar')
            ->assertJsonPath('data.body', 'تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.')
            ->assertJsonPath('data.author.id', $contributor->id)
            ->assertJsonPath('data.author.name', 'Mariam Scholar');

        $comment = Comment::query()->firstOrFail();

        expect($comment->question_id)->toBe($question->id);
        expect($comment->user_id)->toBe($contributor->id);
        expect($comment->language_code)->toBe('ar');

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'comment',
            'versionable_id' => $comment->id,
            'version_number' => 1,
            'base_version_id' => null,
            'status' => VersionStatus::Approved->value,
            'submitted_by' => $contributor->id,
        ]);

        $this->getJson("/api/v1/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertJsonFragment([
                'id' => $comment->id,
                'language_code' => 'ar',
                'body' => 'تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.',
            ]);
    });

    it('returns 422 when comment language_code is unknown or inactive, body violates bounds, or user_id is injected', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $otherUser = User::factory()->create();

        $inactiveLocaleResponse = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/comments", [
            'language_code' => $inactiveLanguage->code,
            'body' => '',
        ]);

        $inactiveLocaleResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['language_code', 'body']);

        $oversizedAndInjectedResponse = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/comments", [
            'language_code' => 'unknown-code',
            'body' => str_repeat('a', 5001),
            'user_id' => $otherUser->id,
        ]);

        $oversizedAndInjectedResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['language_code', 'body', 'user_id']);

        $this->assertDatabaseCount('comments', 0);
    });

    it('returns 404 when attempting to comment on a soft-deleted or unapproved third-party question', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        Language::factory()->arabic()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $pendingThirdPartyQuestion = Question::factory()->pending()->create();

        $this->actingAs($contributor)
            ->postJson("/api/v1/questions/{$deletedQuestion->id}/comments", [
                'language_code' => 'ar',
                'body' => 'تعليق على سؤال محذوف.',
            ])
            ->assertNotFound();

        $this->actingAs($contributor)
            ->postJson("/api/v1/questions/{$pendingThirdPartyQuestion->id}/comments", [
                'language_code' => 'ar',
                'body' => 'تعليق على سؤال مسودة غير منشور لمستخدم آخر.',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('comments', 0);
    });
});

describe('Updating and soft-deleting comments with ownership and moderation guards', function (): void {
    it('allows the comment author to update their own comment and records sequential Version #2', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $arabic->code,
            'body' => 'النص الأولي للتعليق قبل التعديل.',
        ]);
        $version1 = Version::factory()->forVersionable($comment)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_code' => $arabic->code,
                'body' => $comment->body,
            ],
            'submitted_by' => $author->id,
            'reviewed_by' => $author->id,
        ]);

        $response = $this->actingAs($author)->patchJson("/api/v1/comments/{$comment->id}", [
            'language_code' => $english->code,
            'body' => 'Updated scholarly comment with primary source volume and page.',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.id', $comment->id)
            ->assertJsonPath('data.language_code', 'en')
            ->assertJsonPath('data.body', 'Updated scholarly comment with primary source volume and page.');

        $this->assertDatabaseHas('comments', [
            'id' => $comment->id,
            'language_code' => 'en',
            'body' => 'Updated scholarly comment with primary source volume and page.',
        ]);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'comment',
            'versionable_id' => $comment->id,
            'version_number' => 2,
            'base_version_id' => $version1->id,
            'submitted_by' => $author->id,
        ]);
    });

    it('returns 403 when another regular contributor attempts to update or delete a comment they do not own', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $owner->id,
            'language_code' => $arabic->code,
            'body' => 'تعليق محمي بملكية صاحبه.',
        ]);

        $this->actingAs($intruder)
            ->patchJson("/api/v1/comments/{$comment->id}", [
                'language_code' => 'ar',
                'body' => 'محاولة تعديل غير مصرح بها.',
            ])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->deleteJson("/api/v1/comments/{$comment->id}")
            ->assertForbidden();

        $freshComment = $comment->fresh();
        expect($freshComment?->body)->toBe('تعليق محمي بملكية صاحبه.');
        expect($freshComment?->deleted_at)->toBeNull();
    });

    it('allows the comment author to soft-delete their own comment while preserving version history and hiding it from public details', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $arabic->code,
        ]);
        $version = Version::factory()->forVersionable($comment)->approved()->create([
            'submitted_by' => $author->id,
        ]);

        $response = $this->actingAs($author)
            ->deleteJson("/api/v1/comments/{$comment->id}");

        $response->assertNoContent();
        $this->assertSoftDeleted('comments', ['id' => $comment->id]);
        $this->assertModelExists($version);

        $this->getJson("/api/v1/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertJsonCount(0, 'data.comments');
    });

    it('allows an actor holding comments.moderate to soft-delete any comment and supports web contributor comment endpoints', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $moderator = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $moderatedComment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $arabic->code,
        ]);

        $this->actingAs($moderator)
            ->deleteJson("/api/v1/comments/{$moderatedComment->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('comments', ['id' => $moderatedComment->id]);

        $this->actingAs($author)
            ->post("/questions/{$question->id}/comments", [
                'language_code' => 'ar',
                'body' => 'تعليق عبر مسار الويب.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $webComment = Comment::query()
            ->where('user_id', $author->id)
            ->whereNull('deleted_at')
            ->firstOrFail();

        $this->actingAs($otherContributor)
            ->patch("/comments/{$webComment->id}", [
                'language_code' => 'ar',
                'body' => 'تعديل مرفوض لمستخدم آخر.',
            ])
            ->assertForbidden();

        $this->actingAs($author)
            ->patch("/comments/{$webComment->id}", [
                'language_code' => 'ar',
                'body' => 'تعليق محدّث عبر مسار الويب.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        expect($webComment->fresh()?->body)->toBe('تعليق محدّث عبر مسار الويب.');

        $this->actingAs($author)
            ->delete("/comments/{$webComment->id}")
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSoftDeleted('comments', ['id' => $webComment->id]);
    });
});
