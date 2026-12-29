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
    it('auto-detects question language dynamically for regular contributors, leaves taxonomy empty for reviewer assignment, records Version #1 snapshots, and notifies reviewers', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $ignoredCategory = Category::factory()->forQuestions()->create();
        $ignoredTag = Tag::factory()->create();

        $contributor = User::factory()->create(['name' => 'Zayd Contributor']);
        $contributor->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        // English inquiry submitted while fallback locale is Arabic (and attempting to pass taxonomy/language overrides as a regular user)
        $englishQuestion = (new SubmitQuestion)->handle(
            $contributor,
            [
                'language_id' => $arabic->id,
                'title' => 'What is the epistemic criterion for historical corroboration?',
                'body' => 'How does classical transmission methodology distinguish independent corroboration from single-source reports?',
                'category_ids' => [$ignoredCategory->id],
                'tag_ids' => [$ignoredTag->id],
            ],
            $arabic->id,
        );

        expect($englishQuestion->user_id)->toBe($contributor->id);
        expect($englishQuestion->status)->toBe(ContentStatus::Pending);
        expect($englishQuestion->reviewed_by)->toBeNull();
        expect($englishQuestion->reviewed_at)->toBeNull();
        expect($englishQuestion->relationLoaded('author'))->toBeTrue();
        expect($englishQuestion->author->id)->toBe($contributor->id);

        $englishTranslation = QuestionTranslation::query()
            ->where('question_id', $englishQuestion->id)
            ->firstOrFail();

        expect($englishTranslation->language_id)->toBe($english->id);
        expect($englishTranslation->title)->toBe('What is the epistemic criterion for historical corroboration?');
        expect($englishTranslation->status)->toBe(ContentStatus::Pending);
        expect($englishTranslation->translated_by)->toBe($contributor->id);
        expect($englishTranslation->reviewed_by)->toBeNull();
        expect($englishTranslation->reviewed_at)->toBeNull();

        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('question_tags', 0);

        $questionVersion = Version::query()
            ->where('versionable_type', 'question')
            ->where('versionable_id', $englishQuestion->id)
            ->firstOrFail();

        expect($questionVersion->version_number)->toBe(1);
        expect($questionVersion->base_version_id)->toBeNull();
        expect($questionVersion->status)->toBe(VersionStatus::Pending);
        expect($questionVersion->submitted_by)->toBe($contributor->id);
        expect($questionVersion->reviewed_by)->toBeNull();
        expect($questionVersion->reviewed_at)->toBeNull();
        expect($questionVersion->snapshot)->toBe([
            'category_ids' => [],
            'tag_ids' => [],
        ]);

        $translationVersion = Version::query()
            ->where('versionable_type', 'question_translation')
            ->where('versionable_id', $englishTranslation->id)
            ->firstOrFail();

        expect($translationVersion->version_number)->toBe(1);
        expect($translationVersion->base_version_id)->toBeNull();
        expect($translationVersion->status)->toBe(VersionStatus::Pending);
        expect($translationVersion->submitted_by)->toBe($contributor->id);
        expect($translationVersion->reviewed_by)->toBeNull();
        expect($translationVersion->snapshot)->toBe([
            'language_id' => $english->id,
            'title' => 'What is the epistemic criterion for historical corroboration?',
            'body' => 'How does classical transmission methodology distinguish independent corroboration from single-source reports?',
        ]);

        // Arabic inquiry submitted without language_id while fallback locale is English
        $arabicQuestion = (new SubmitQuestion)->handle(
            $contributor,
            [
                'title' => 'ما معيار التواتر في نقل الأخبار التاريخية؟',
                'body' => 'نرجو بيان الشروط المعرفية للتواتر وكيفية تمييزه عن أخبار الآحاد في المصادر المعتمدة.',
            ],
            $english->id,
        );

        $arabicTranslation = QuestionTranslation::query()
            ->where('question_id', $arabicQuestion->id)
            ->firstOrFail();

        expect($arabicTranslation->language_id)->toBe($arabic->id);

        Notification::assertSentTo(
            [$reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $englishQuestion->id
                && $notification->versionNumber === 1
                && $notification->versionId === $questionVersion->id
                && $notification->submittedByName === 'Zayd Contributor',
        );
        Notification::assertNotSentTo(
            [$contributor, $translator, $peerContributor, $inactiveReviewer],
            SubmissionQueuedForReviewNotification::class,
        );
    });

    it('allows reviewers holding questions.moderate to assign categories, tags, and explicit language_id while still holding submissions pending when lacking questions.publish', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $firstCategory = Category::factory()->forQuestions()->create();
        $secondCategory = Category::factory()->forQuestions()->create();
        $firstTag = Tag::factory()->create();
        $secondTag = Tag::factory()->create();

        $submittingReviewer = User::factory()->reviewer()->create();
        $peerAdmin = User::factory()->admin()->create();

        $question = (new SubmitQuestion)->handle($submittingReviewer, [
            'language_id' => $english->id,
            'title' => 'Can a reviewer without questions.publish bypass moderation?',
            'body' => 'Reviewers moderate submissions and can classify taxonomy, but do not hold direct-publish capability.',
            'category_ids' => [$secondCategory->id, $firstCategory->id, $secondCategory->id],
            'tag_ids' => [$secondTag->id, $firstTag->id],
            'publish_immediately' => true,
        ]);

        expect($question->status)->toBe(ContentStatus::Pending);
        expect($question->reviewed_by)->toBeNull();
        expect($question->reviewed_at)->toBeNull();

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

        expect($questionVersion->snapshot)->toBe([
            'category_ids' => [$firstCategory->id, $secondCategory->id],
            'tag_ids' => [$firstTag->id, $secondTag->id],
        ]);

        Notification::assertSentTo($peerAdmin, SubmissionQueuedForReviewNotification::class);
        Notification::assertNotSentTo($submittingReviewer, SubmissionQueuedForReviewNotification::class);
    });
});

describe('SubmitQuestion direct publication and transaction atomicity', function (): void {
    it('publishes directly as approved with reviewer attribution and zero queue notifications when a questions.publish actor requests publish_immediately', function (): void {
        Notification::fake();

        Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $admin = User::factory()->admin()->create();
        $reviewer = User::factory()->reviewer()->create();

        $question = (new SubmitQuestion)->handle($admin, [
            'title' => 'What are the official editorial guidelines for primary source verification?',
            'body' => 'Published immediately by an administrator holding the questions.publish capability with automatic English detection.',
            'publish_immediately' => true,
        ]);

        $translation = QuestionTranslation::query()
            ->where('question_id', $question->id)
            ->firstOrFail();

        expect($question->status)->toBe(ContentStatus::Approved);
        expect($question->reviewed_by)->toBe($admin->id);
        expect($question->reviewed_at)->not->toBeNull();

        expect($translation->language_id)->toBe($english->id);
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
        $reviewer = User::factory()->reviewer()->create();
        User::factory()->admin()->create();

        expect(fn () => (new SubmitQuestion)->handle($reviewer, [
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
