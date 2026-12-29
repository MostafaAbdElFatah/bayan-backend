<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Actions\SubmitQuestion;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('SubmitQuestion contributor pending workflow', function (): void {
    it('creates a pending question, pending translation, normalized Version #1 snapshots, taxonomy links, and notifies active moderation reviewers', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->create();
        $firstCategory = Category::factory()->forQuestions()->create();
        $secondCategory = Category::factory()->forQuestions()->create();
        $firstTag = Tag::factory()->create();
        $secondTag = Tag::factory()->create();

        $contributor = User::factory()->create(['name' => 'Zayd Contributor']);
        $contributor->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        $question = (new SubmitQuestion)->handle($contributor, [
            'language_id' => $arabic->id,
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
            'category_ids' => [$secondCategory->id, $firstCategory->id, $secondCategory->id],
            'tag_ids' => [$secondTag->id, $firstTag->id],
        ]);

        expect($question->user_id)->toBe($contributor->id);
        expect($question->status)->toBe(ContentStatus::Pending);
        expect($question->reviewed_by)->toBeNull();
        expect($question->reviewed_at)->toBeNull();
        expect($question->relationLoaded('author'))->toBeTrue();
        expect($question->author->id)->toBe($contributor->id);

        $translation = QuestionTranslation::query()
            ->where('question_id', $question->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($translation->title)->toBe('ما معيار التواتر في نقل الأخبار التاريخية؟');
        expect($translation->status)->toBe(ContentStatus::Pending);
        expect($translation->translated_by)->toBe($contributor->id);
        expect($translation->reviewed_by)->toBeNull();
        expect($translation->reviewed_at)->toBeNull();

        $this->assertDatabaseHas('categorizables', [
            'category_id' => $firstCategory->id,
            'categorizable_type' => 'question',
            'categorizable_id' => $question->id,
        ]);
        $this->assertDatabaseHas('categorizables', [
            'category_id' => $secondCategory->id,
            'categorizable_type' => 'question',
            'categorizable_id' => $question->id,
        ]);
        $this->assertDatabaseHas('question_tags', [
            'question_id' => $question->id,
            'tag_id' => $firstTag->id,
        ]);
        $this->assertDatabaseHas('question_tags', [
            'question_id' => $question->id,
            'tag_id' => $secondTag->id,
        ]);

        $questionVersion = Version::query()
            ->where('versionable_type', 'question')
            ->where('versionable_id', $question->id)
            ->firstOrFail();

        expect($questionVersion->version_number)->toBe(1);
        expect($questionVersion->base_version_id)->toBeNull();
        expect($questionVersion->status)->toBe(VersionStatus::Pending);
        expect($questionVersion->submitted_by)->toBe($contributor->id);
        expect($questionVersion->reviewed_by)->toBeNull();
        expect($questionVersion->reviewed_at)->toBeNull();
        expect($questionVersion->snapshot)->toBe([
            'category_ids' => [$firstCategory->id, $secondCategory->id],
            'tag_ids' => [$firstTag->id, $secondTag->id],
        ]);

        $translationVersion = Version::query()
            ->where('versionable_type', 'question_translation')
            ->where('versionable_id', $translation->id)
            ->firstOrFail();

        expect($translationVersion->version_number)->toBe(1);
        expect($translationVersion->base_version_id)->toBeNull();
        expect($translationVersion->status)->toBe(VersionStatus::Pending);
        expect($translationVersion->submitted_by)->toBe($contributor->id);
        expect($translationVersion->reviewed_by)->toBeNull();
        expect($translationVersion->snapshot)->toBe([
            'language_id' => $arabic->id,
            'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
            'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
        ]);

        Notification::assertSentTo(
            [$reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $question->id
                && $notification->versionNumber === 1
                && $notification->versionId === $questionVersion->id
                && $notification->submittedByName === 'Zayd Contributor',
        );
        Notification::assertNotSentTo(
            [$contributor, $translator, $peerContributor, $inactiveReviewer],
            SubmissionQueuedForReviewNotification::class,
        );
    });

    it('holds submissions pending when publish_immediately is requested by an actor lacking questions.publish', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->create();
        $submittingReviewer = User::factory()->reviewer()->create();
        $peerAdmin = User::factory()->admin()->create();

        $question = (new SubmitQuestion)->handle($submittingReviewer, [
            'language_id' => $english->id,
            'title' => 'Can a reviewer without questions.publish bypass moderation?',
            'body' => 'Reviewers moderate submissions but do not hold the questions.publish direct-publish capability.',
            'publish_immediately' => true,
        ]);

        expect($question->status)->toBe(ContentStatus::Pending);
        expect($question->reviewed_by)->toBeNull();
        expect($question->reviewed_at)->toBeNull();

        Notification::assertSentTo($peerAdmin, SubmissionQueuedForReviewNotification::class);
        Notification::assertNotSentTo($submittingReviewer, SubmissionQueuedForReviewNotification::class);
    });
});

describe('SubmitQuestion direct publication and transaction atomicity', function (): void {
    it('publishes directly as approved with reviewer attribution and zero queue notifications when a questions.publish actor requests publish_immediately', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->create();
        $admin = User::factory()->admin()->create();
        $reviewer = User::factory()->reviewer()->create();

        $question = (new SubmitQuestion)->handle($admin, [
            'language_id' => $english->id,
            'title' => 'Official directly published encyclopedic inquiry',
            'body' => 'Published immediately by an administrator holding the questions.publish capability.',
            'publish_immediately' => true,
        ]);

        $translation = QuestionTranslation::query()
            ->where('question_id', $question->id)
            ->firstOrFail();

        expect($question->status)->toBe(ContentStatus::Approved);
        expect($question->reviewed_by)->toBe($admin->id);
        expect($question->reviewed_at)->not->toBeNull();

        expect($translation->status)->toBe(ContentStatus::Approved);
        expect($translation->translated_by)->toBe($admin->id);
        expect($translation->reviewed_by)->toBe($admin->id);
        expect($translation->reviewed_at)->not->toBeNull();

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question',
            'versionable_id' => $question->id,
            'version_number' => 1,
            'status' => VersionStatus::Approved->value,
            'submitted_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'version_number' => 1,
            'status' => VersionStatus::Approved->value,
            'submitted_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);

        Notification::assertNothingSent();
        Notification::assertNotSentTo($reviewer, SubmissionQueuedForReviewNotification::class);
    });

    it('rolls back all database writes and sends zero notifications when a transactional constraint fails', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->create();
        $category = Category::factory()->forQuestions()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        User::factory()->reviewer()->create();

        expect(fn () => (new SubmitQuestion)->handle($contributor, [
            'language_id' => $arabic->id,
            'title' => 'سؤال يفشل ربط الوسوم فيه لاختبار الذرية',
            'body' => 'نص سؤال كامل لاختبار التراجع الذري الكامل عند فشل قيد المفتاح الأجنبي داخل المعاملة.',
            'category_ids' => [$category->id],
            'tag_ids' => [999999],
        ]))->toThrow(QueryException::class);

        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_translations', 0);
        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('versions', 0);
        Notification::assertNothingSent();
    });
});
