<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Actions\ApproveQuestion;
use App\Features\Questions\Actions\RejectQuestion;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('ApproveQuestion action', function (): void {
    it('approves a pending question with optional category, tag, and language overrides reflected in live tables and Version #1 snapshots, then notifies the author', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $firstCategory = Category::factory()->forQuestions()->create();
        $secondCategory = Category::factory()->forQuestions()->create();
        $firstTag = Tag::factory()->create();
        $secondTag = Tag::factory()->create();

        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create(['name' => 'Dr. Hadi Reviewer']);

        $question = Question::factory()->pending()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'Overridden question language title',
            'body' => 'Full inquiry body reclassified by the moderator during approval.',
            'translated_by' => $author->id,
        ]);
        $questionVersion = Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
            'submitted_by' => $author->id,
        ]);
        $translationVersion = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $translation->title,
                'body' => $translation->body,
            ],
            'submitted_by' => $author->id,
        ]);

        $approved = (new ApproveQuestion)->handle($reviewer, $question, [
            'category_ids' => [$secondCategory->id, $firstCategory->id, $secondCategory->id],
            'tag_ids' => [$secondTag->id, $firstTag->id],
            'language_id' => $english->id,
        ]);

        $expectedCategories = [$firstCategory->id, $secondCategory->id];
        sort($expectedCategories);
        $expectedTags = [$firstTag->id, $secondTag->id];
        sort($expectedTags);

        expect($approved->status)->toBe(ContentStatus::Approved);
        expect($question->status)->toBe(ContentStatus::Approved);
        expect($question->reviewed_by)->toBe($reviewer->id);
        expect($question->reviewed_at)->not->toBeNull();

        $freshTranslation = $translation->fresh();
        expect($freshTranslation?->status)->toBe(ContentStatus::Approved);
        expect($freshTranslation?->language_id)->toBe($english->id);
        expect($freshTranslation?->reviewed_by)->toBe($reviewer->id);

        $freshQuestionVersion = $questionVersion->fresh();
        expect($freshQuestionVersion?->status)->toBe(VersionStatus::Approved);
        expect($freshQuestionVersion?->reviewed_by)->toBe($reviewer->id);
        expect($freshQuestionVersion?->snapshot)->toBe([
            'category_ids' => $expectedCategories,
            'tag_ids' => $expectedTags,
        ]);

        $freshTranslationVersion = $translationVersion->fresh();
        expect($freshTranslationVersion?->status)->toBe(VersionStatus::Approved);
        expect($freshTranslationVersion?->snapshot['language_id'])->toBe($english->id);

        foreach ($expectedCategories as $categoryId) {
            $this->assertDatabaseHas('categorizables', [
                'category_id' => $categoryId,
                'categorizable_type' => 'question',
                'categorizable_id' => $question->id,
            ]);
        }

        foreach ($expectedTags as $tagId) {
            $this->assertDatabaseHas('question_tags', [
                'question_id' => $question->id,
                'tag_id' => $tagId,
            ]);
        }

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $question->id
                && $notification->decision === VersionStatus::Approved
                && $notification->reviewerName === 'Dr. Hadi Reviewer'
                && $notification->versionId === $questionVersion->id,
        );
    });

    it('rejects duplicate language override with 409 and enforces 403/404/409 guards', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $question = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
        ]);

        try {
            (new ApproveQuestion)->handle($reviewer, $question, ['language_id' => $english->id]);
            $this->fail('Expected 409 HttpException when overriding to an existing translation language.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(409);
        }

        expect($question->fresh()?->status)->toBe(ContentStatus::Pending);

        expect(fn () => (new ApproveQuestion)->handle($translator, $question))
            ->toThrow(AuthorizationException::class);

        $approvedQuestion = Question::factory()->approved()->create();

        try {
            (new ApproveQuestion)->handle($reviewer, $approvedQuestion);
            $this->fail('Expected 409 HttpException when approving non-pending question.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(409);
        }

        $deletedQuestion = Question::factory()->pending()->create();
        $deletedQuestion->delete();

        expect(fn () => (new ApproveQuestion)->handle($superAdmin, $deletedQuestion))
            ->toThrow(ModelNotFoundException::class);

        Notification::assertNothingSent();
    });
});

describe('RejectQuestion action', function (): void {
    it('rejects a pending question with mandatory VersionComment, fallback version creation, and author notification', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create(['name' => 'Reviewer Rami']);

        $question = Question::factory()->pending()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $questionVersion = Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);

        (new RejectQuestion)->handle(
            $reviewer,
            $question,
            VersionCommentType::Rejection,
            '  السؤال مكرر مع مدخل معتمد ومنشور في قسم المناهج.  ',
        );

        expect($question->status)->toBe(ContentStatus::Rejected);
        expect($question->reviewed_by)->toBe($reviewer->id);
        expect($translation->fresh()?->status)->toBe(ContentStatus::Rejected);
        expect(Version::query()->where('status', VersionStatus::Rejected->value)->count())->toBe(2);

        $this->assertDatabaseHas('version_comments', [
            'version_id' => $questionVersion->id,
            'user_id' => $reviewer->id,
            'comment_type' => VersionCommentType::Rejection->value,
            'body' => 'السؤال مكرر مع مدخل معتمد ومنشور في قسم المناهج.',
        ]);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $question->id
                && $notification->decision === VersionStatus::Rejected
                && $notification->commentType === VersionCommentType::Rejection
                && $notification->reviewerName === 'Reviewer Rami',
        );

        $versionlessQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);

        (new RejectQuestion)->handle(
            $reviewer,
            $versionlessQuestion,
            VersionCommentType::ChangeRequest,
            'يرجى إعادة صياغة عنوان السؤال وتوضيح سياق الإشكال العلمي.',
        );

        $fallbackVersion = Version::query()
            ->where('versionable_type', 'question')
            ->where('versionable_id', $versionlessQuestion->id)
            ->firstOrFail();

        expect($fallbackVersion->status)->toBe(VersionStatus::Rejected);
        $this->assertDatabaseHas('version_comments', [
            'version_id' => $fallbackVersion->id,
            'comment_type' => VersionCommentType::ChangeRequest->value,
        ]);
    });

    it('validates mandatory feedback and enforces 403/404/409 guards', function (): void {
        Notification::fake();

        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $pendingQuestion = Question::factory()->pending()->create();

        expect(fn () => (new RejectQuestion)->handle(
            $reviewer,
            $pendingQuestion,
            VersionCommentType::General,
            'Valid length comment using disallowed general type.',
        ))->toThrow(ValidationException::class);

        expect(fn () => (new RejectQuestion)->handle(
            $reviewer,
            $pendingQuestion,
            VersionCommentType::Rejection,
            '  short  ',
        ))->toThrow(ValidationException::class);

        expect(fn () => (new RejectQuestion)->handle(
            $translator,
            $pendingQuestion,
            VersionCommentType::Rejection,
            'Unauthorized actor attempting to reject a pending question.',
        ))->toThrow(AuthorizationException::class);

        $approvedQuestion = Question::factory()->approved()->create();

        try {
            (new RejectQuestion)->handle(
                $reviewer,
                $approvedQuestion,
                VersionCommentType::Rejection,
                'Cannot reject a question that is already published.',
            );
            $this->fail('Expected 409 HttpException when rejecting non-pending question.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(409);
        }

        $deletedQuestion = Question::factory()->pending()->create();
        $deletedQuestion->delete();

        expect(fn () => (new RejectQuestion)->handle(
            $superAdmin,
            $deletedQuestion,
            VersionCommentType::Rejection,
            'Cannot reject a soft-deleted question submission.',
        ))->toThrow(ModelNotFoundException::class);

        Notification::assertNothingSent();
    });
});
