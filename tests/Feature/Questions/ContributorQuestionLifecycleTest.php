<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Authenticated contributor question submission', function (): void {
    it('returns 401 when an unauthenticated guest submits POST /api/v1/questions', function (): void {
        $arabic = Language::factory()->arabic()->create();

        $response = $this->postJson('/api/v1/questions', [
            'language_id' => $arabic->id,
            'title' => 'هل يقبل الضيف إرسال سؤال دون تسجيل؟',
            'body' => 'نص سؤال تجريبي للتحقق من رفض الطلبات غير المصادق عليها على واجهة البرمجة.',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('questions', 0);
    });

    it('returns 403 when an authenticated user lacks the questions.submit permission', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $unprivilegedUser = User::factory()->create();

        $response = $this->actingAs($unprivilegedUser)->postJson('/api/v1/questions', [
            'language_id' => $arabic->id,
            'title' => 'محاولة إرسال سؤال بدون صلاحية',
            'body' => 'نص سؤال كامل يتجاوز الحد الأدنى للطول للتحقق من فحص صلاحية الإرسال.',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('questions', 0);
    });

    it('creates a pending question with dynamically detected language, defers taxonomy assignment to reviewers, records Version #1 snapshots, and notifies questions.moderate reviewers', function (): void {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $arabic = Language::factory()->arabic()->default()->create();
        Language::factory()->english()->create();
        $questionCategory = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        $tag = Tag::factory()->create(['slug' => 'historical-transmission']);

        $contributor = User::factory()->create(['name' => 'Zayd Contributor']);
        $contributor->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        $response = $this->actingAs($contributor)->postJson('/api/v1/questions?lang=en', [
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
            'category_ids' => [$questionCategory->id],
            'tag_ids' => [$tag->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Pending->wireValue())
            ->assertJsonPath('data.author.id', $contributor->id);

        $question = Question::query()->firstOrFail();

        expect($question->user_id)->toBe($contributor->id);
        expect($question->status)->toBe(ContentStatus::Pending);
        expect($question->reviewed_by)->toBeNull();
        expect($question->reviewed_at)->toBeNull();

        $translation = QuestionTranslation::query()
            ->where('question_id', $question->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($translation->title)->toBe('ما معيار التواتر في نقل الأخبار التاريخية؟');
        expect($translation->status)->toBe(ContentStatus::Pending);
        expect($translation->translated_by)->toBe($contributor->id);
        expect($translation->reviewed_by)->toBeNull();

        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('question_tags', 0);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question',
            'versionable_id' => $question->id,
            'version_number' => 1,
            'base_version_id' => null,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
        ]);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'version_number' => 1,
            'base_version_id' => null,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
        ]);

        Notification::assertSentTo(
            [$reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $question->id
                && $notification->versionNumber === 1,
        );
        Notification::assertNotSentTo(
            [$contributor, $translator, $peerContributor, $inactiveReviewer],
            SubmissionQueuedForReviewNotification::class,
        );

        app('auth')->forgetGuards();

        $this->getJson('/api/v1/questions')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/search?q=التواتر')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson("/api/v1/questions/{$question->id}")
            ->assertNotFound();
    });

    it('holds contributor submissions pending even when publish_immediately is requested, while allowing questions.publish actors to publish directly', function (): void {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $english = Language::factory()->english()->default()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $admin = User::factory()->admin()->create();

        $contributorResponse = $this->actingAs($contributor)->postJson('/api/v1/questions', [
            'language_id' => $english->id,
            'title' => 'Can a standard contributor bypass moderation?',
            'body' => 'Attempting to pass publish_immediately without holding the questions.publish permission.',
            'publish_immediately' => true,
        ]);

        $contributorResponse->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Pending->wireValue());

        $contributorQuestion = Question::query()->where('user_id', $contributor->id)->firstOrFail();
        expect($contributorQuestion->status)->toBe(ContentStatus::Pending);
        expect($contributorQuestion->reviewed_by)->toBeNull();

        $adminResponse = $this->actingAs($admin)->postJson('/api/v1/questions', [
            'language_id' => $english->id,
            'title' => 'Official directly published encyclopedic inquiry',
            'body' => 'Published immediately by an administrator holding the questions.publish capability.',
            'publish_immediately' => true,
        ]);

        $adminResponse->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Approved->wireValue());

        $adminQuestion = Question::query()->where('user_id', $admin->id)->firstOrFail();
        $adminTranslation = QuestionTranslation::query()->where('question_id', $adminQuestion->id)->firstOrFail();

        expect($adminQuestion->status)->toBe(ContentStatus::Approved);
        expect($adminQuestion->reviewed_by)->toBe($admin->id);
        expect($adminQuestion->reviewed_at)->not->toBeNull();
        expect($adminTranslation->status)->toBe(ContentStatus::Approved);
        expect($adminTranslation->reviewed_by)->toBe($admin->id);

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $adminTranslation->id,
            'version_number' => 1,
            'status' => VersionStatus::Approved->value,
            'reviewed_by' => $admin->id,
        ]);
    });

    it('returns 422 when question submission contains invalid fields, inactive language, answer-typed category, or prohibited privilege attributes', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $activeLanguage = Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $answerCategory = Category::factory()->forAnswers()->create(['slug' => 'answer-only-category']);
        $otherUser = User::factory()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $invalidPayloadResponse = $this->actingAs($contributor)->postJson('/api/v1/questions', [
            'language_id' => $inactiveLanguage->id,
            'title' => '',
            'body' => 'Too short',
            'category_ids' => [$answerCategory->id],
        ]);

        $invalidPayloadResponse->assertUnprocessable()
            ->assertJsonValidationErrors(['language_id', 'title', 'body', 'category_ids.0']);

        $prohibitedAttributesResponse = $this->actingAs($contributor)->postJson('/api/v1/questions', [
            'language_id' => $activeLanguage->id,
            'title' => 'Valid title attempting privilege injection',
            'body' => 'A sufficiently detailed question body attempting to inject ownership and approval fields.',
            'user_id' => $otherUser->id,
            'status' => ContentStatus::Approved->wireValue(),
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::QuestionsPublish->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
        ]);

        $prohibitedAttributesResponse->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id',
                'status',
                'role',
                'roles',
                'permissions',
                'reviewed_by',
                'reviewed_at',
            ]);

        $this->assertDatabaseCount('questions', 0);
    });

    it('exposes editorial language, category, and tag controls on GET /questions/create only to admin and questions.moderate actors while keeping regular contributors auto-detected', function (): void {
        Notification::fake();
        config()->set('inertia.testing.ensure_pages_exist', false);

        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $questionCategory = Category::factory()->forQuestions()->create(['slug' => 'theology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $questionCategory->id,
            'language_id' => $arabic->id,
            'name' => 'العقيدة',
        ]);
        $tag = Tag::factory()->create(['slug' => 'epistemology-tag']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'المعرفة',
        ]);

        $this->get('/questions/create')
            ->assertRedirect(route('login'));

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();

        foreach ([$contributor, $translator] as $nonEditorialActor) {
            $this->actingAs($nonEditorialActor)
                ->get('/questions/create')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('questions/create')
                    ->where('canAssignEditorialMetadata', false)
                    ->where('languages', [])
                    ->where('questionCategories', [])
                    ->where('tags', []),
                );
        }

        foreach ([$reviewer, $admin] as $editorialActor) {
            $this->actingAs($editorialActor)
                ->get('/questions/create')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('questions/create')
                    ->where('canAssignEditorialMetadata', true)
                    ->has('languages', 2)
                    ->has('questionCategories', 1)
                    ->has('tags', 1),
                );
        }

        // Regular contributor submitting tampered editorial fields has them ignored and language detected dynamically.
        $contributorStoreResponse = $this->actingAs($contributor)->post('/questions?lang=ar', [
            'language_id' => $arabic->id,
            'title' => 'What are the methodological criteria for historical verification?',
            'body' => 'Submitted through the web creation form where regular contributors have language detected dynamically.',
            'category_ids' => [$questionCategory->id],
            'tag_ids' => [$tag->id],
        ]);

        $contributorStoreResponse->assertSessionHasNoErrors()
            ->assertRedirect();

        $contributorQuestion = Question::query()->where('user_id', $contributor->id)->firstOrFail();

        expect($contributorQuestion->status)->toBe(ContentStatus::Pending);
        $this->assertDatabaseHas('question_translations', [
            'question_id' => $contributorQuestion->id,
            'language_id' => $english->id,
            'title' => 'What are the methodological criteria for historical verification?',
        ]);
        $this->assertDatabaseMissing('categorizables', [
            'categorizable_id' => $contributorQuestion->id,
        ]);
        $this->assertDatabaseMissing('question_tags', [
            'question_id' => $contributorQuestion->id,
        ]);

        // Reviewer holding questions.moderate assigns categories, tags, and explicit language over web POST /questions.
        $reviewerStoreResponse = $this->actingAs($reviewer)->post('/questions?lang=ar', [
            'language_id' => $arabic->id,
            'title' => 'ما المنهج العلمي في تحقيق النصوص التراثية وتوثيقها؟',
            'body' => 'سؤال مرسل عبر واجهة الويب التفاعلية بواسطة مراجع يملك صلاحية تصنيف السؤال وإضافة الوسوم.',
            'category_ids' => [$questionCategory->id],
            'tag_ids' => [$tag->id],
        ]);

        $reviewerStoreResponse->assertSessionHasNoErrors()
            ->assertRedirect();

        $reviewerQuestion = Question::query()->where('user_id', $reviewer->id)->firstOrFail();

        expect($reviewerQuestion->status)->toBe(ContentStatus::Pending);
        $this->assertDatabaseHas('question_translations', [
            'question_id' => $reviewerQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'ما المنهج العلمي في تحقيق النصوص التراثية وتوثيقها؟',
        ]);
        $this->assertDatabaseHas('categorizables', [
            'category_id' => $questionCategory->id,
            'categorizable_type' => $reviewerQuestion->getMorphClass(),
            'categorizable_id' => $reviewerQuestion->id,
        ]);
        $this->assertDatabaseHas('question_tags', [
            'question_id' => $reviewerQuestion->id,
            'tag_id' => $tag->id,
        ]);
    });
});

describe('Contributor question soft-deletion and answered-question lock', function (): void {
    it('returns 401 when an unauthenticated guest attempts DELETE /api/v1/questions/{question}', function (): void {
        $question = Question::factory()->pending()->create();

        $this->deleteJson("/api/v1/questions/{$question->id}")
            ->assertUnauthorized();

        expect($question->fresh()?->deleted_at)->toBeNull();
    });

    it('allows an author to soft-delete their own unanswered question while preserving immutable version history', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $question = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        $translation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $contributor->id,
        ]);
        $version = Version::factory()->forVersionable($translation)->pending()->create([
            'submitted_by' => $contributor->id,
        ]);

        $response = $this->actingAs($contributor)
            ->deleteJson("/api/v1/questions/{$question->id}");

        $response->assertNoContent();
        $this->assertSoftDeleted('questions', ['id' => $question->id]);
        $this->assertModelExists($translation);
        $this->assertModelExists($version);
    });

    it('returns 403 when a contributor attempts to delete a question owned by another user', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $question = Question::factory()->pending()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($otherContributor)
            ->deleteJson("/api/v1/questions/{$question->id}");

        $response->assertForbidden();
        expect($question->fresh()?->deleted_at)->toBeNull();
    });

    it('returns 409 QUESTION_HAS_ANSWERS when an author attempts to delete their own question that already has an answer', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create(['user_id' => $contributor->id]);
        Answer::factory()->pending()->create(['question_id' => $question->id]);

        $response = $this->actingAs($contributor)
            ->deleteJson("/api/v1/questions/{$question->id}");

        $response->assertConflict()
            ->assertJsonPath('code', QuestionHasAnswersDeletionException::ERROR_CODE);

        expect($question->fresh()?->deleted_at)->toBeNull();
    });

    it('allows an actor holding questions.moderate to soft-delete a question even when answers exist', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $moderator = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        $version = Version::factory()->forVersionable($question)->approved()->create([
            'submitted_by' => $author->id,
        ]);

        $response = $this->actingAs($moderator)
            ->deleteJson("/api/v1/questions/{$question->id}");

        $response->assertNoContent();
        $this->assertSoftDeleted('questions', ['id' => $question->id]);
        $this->assertModelExists($answer);
        $this->assertModelExists($version);
    });
});
