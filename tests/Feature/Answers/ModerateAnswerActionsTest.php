<?php

declare(strict_types=1);

use App\Features\Answers\Actions\ApproveAnswer;
use App\Features\Answers\Actions\RejectAnswer;
use App\Features\Answers\Actions\SoftDeleteAnswer;
use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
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

/**
 * Create a pending answer fixture with optional complete methodology step and Version #1 records.
 *
 * @return array{
 *     answer: Answer,
 *     translation: AnswerTranslation,
 *     step: ResponseMethodologyStep|null,
 *     stepTranslation: ResponseMethodologyStepTranslation|null,
 *     answerVersion: Version,
 * }
 */
function createPendingAnswerFixture(User $author, Language $language, bool $withStep = true): array
{
    $question = Question::factory()->approved()->create();
    $answer = Answer::factory()->pending()->create([
        'question_id' => $question->id,
        'user_id' => $author->id,
    ]);
    $translation = AnswerTranslation::factory()->pending()->create([
        'answer_id' => $answer->id,
        'language_id' => $language->id,
        'short_answer' => 'خلاصة علمية محققة.',
        'detailed_answer' => 'بيان علمي مفصل موثق بالمصادر الأصلية المعتمدة.',
        'translated_by' => $author->id,
    ]);

    $answerVersion = Version::factory()->forVersionable($answer)->pending()->create([
        'version_number' => 1,
        'base_version_id' => null,
        'submitted_by' => $author->id,
    ]);
    Version::factory()->forVersionable($translation)->pending()->create([
        'version_number' => 1,
        'base_version_id' => null,
        'submitted_by' => $author->id,
    ]);

    $step = null;
    $stepTranslation = null;

    if ($withStep) {
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 1,
        ]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $language->id,
            'name' => 'تحليل الدليل النصي',
            'description' => 'مقارنة الدلالة السياقية بمقتضى الأدلة المحكمة.',
            'translated_by' => $author->id,
        ]);
        Version::factory()->forVersionable($step)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'submitted_by' => $author->id,
        ]);
        Version::factory()->forVersionable($stepTranslation)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'submitted_by' => $author->id,
        ]);
    }

    return [
        'answer' => $answer,
        'translation' => $translation,
        'step' => $step,
        'stepTranslation' => $stepTranslation,
        'answerVersion' => $answerVersion,
    ];
}

describe('ApproveAnswer action', function (): void {
    it('approves a complete pending answer with its translations, step translations, and pending versions, then notifies the author', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create(['name' => 'Reviewer Nadia']);

        [
            'answer' => $answer,
            'translation' => $translation,
            'stepTranslation' => $stepTranslation,
            'answerVersion' => $answerVersion,
        ] = createPendingAnswerFixture($author, $arabic, true);

        $approved = (new ApproveAnswer)->handle($reviewer, $answer);

        expect($approved->status)->toBe(ContentStatus::Approved);
        expect($answer->status)->toBe(ContentStatus::Approved);
        expect($answer->reviewed_by)->toBe($reviewer->id);
        expect($answer->reviewed_at)->not->toBeNull();
        expect($translation->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($translation->fresh()?->reviewed_by)->toBe($reviewer->id);
        expect($stepTranslation?->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($stepTranslation?->fresh()?->reviewed_by)->toBe($reviewer->id);

        expect(Version::query()->where('status', VersionStatus::Approved->value)->count())->toBe(4);
        expect($answerVersion->fresh()?->reviewed_by)->toBe($reviewer->id);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $answer->id
                && $notification->decision === VersionStatus::Approved
                && $notification->reviewerName === 'Reviewer Nadia'
                && $notification->versionId === $answerVersion->id,
        );
    });

    it('blocks approval with UnpublishableAnswerException when incomplete and enforces 403/404/409 guards', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        ['answer' => $incompleteAnswer] = createPendingAnswerFixture($author, $arabic, false);

        expect(fn () => (new ApproveAnswer)->handle($reviewer, $incompleteAnswer))
            ->toThrow(UnpublishableAnswerException::class);

        expect($incompleteAnswer->fresh()?->status)->toBe(ContentStatus::Pending);
        Notification::assertNothingSent();

        expect(fn () => (new ApproveAnswer)->handle($translator, $incompleteAnswer))
            ->toThrow(AuthorizationException::class);

        $approvedAnswer = Answer::factory()->approved()->create(['user_id' => $author->id]);

        try {
            (new ApproveAnswer)->handle($reviewer, $approvedAnswer);
            $this->fail('Expected 409 HttpException when approving non-pending answer.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(409);
        }

        $deletedAnswer = Answer::factory()->pending()->create(['user_id' => $author->id]);
        $deletedAnswer->delete();

        expect(fn () => (new ApproveAnswer)->handle($superAdmin, $deletedAnswer))
            ->toThrow(ModelNotFoundException::class);
    });
});

describe('RejectAnswer action', function (): void {
    it('rejects a pending answer with mandatory VersionComment feedback, creates a fallback Version if absent, and notifies the author', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create(['name' => 'Reviewer Omar']);

        [
            'answer' => $answer,
            'translation' => $translation,
            'stepTranslation' => $stepTranslation,
            'answerVersion' => $answerVersion,
        ] = createPendingAnswerFixture($author, $arabic, true);

        (new RejectAnswer)->handle(
            $reviewer,
            $answer,
            VersionCommentType::ChangeRequest,
            '  يرجى توثيق المرجع الأصلي برقم الجزء والصفحة قبل إعادة الإرسال.  ',
        );

        expect($answer->status)->toBe(ContentStatus::Rejected);
        expect($answer->reviewed_by)->toBe($reviewer->id);
        expect($translation->fresh()?->status)->toBe(ContentStatus::Rejected);
        expect($stepTranslation?->fresh()?->status)->toBe(ContentStatus::Rejected);
        expect(Version::query()->where('status', VersionStatus::Rejected->value)->count())->toBe(4);

        $this->assertDatabaseHas('version_comments', [
            'version_id' => $answerVersion->id,
            'user_id' => $reviewer->id,
            'comment_type' => VersionCommentType::ChangeRequest->value,
            'body' => 'يرجى توثيق المرجع الأصلي برقم الجزء والصفحة قبل إعادة الإرسال.',
        ]);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $answer->id
                && $notification->decision === VersionStatus::Rejected
                && $notification->commentType === VersionCommentType::ChangeRequest
                && $notification->reviewerName === 'Reviewer Omar',
        );

        $versionlessAnswer = Answer::factory()->pending()->create(['user_id' => $author->id]);

        (new RejectAnswer)->handle(
            $reviewer,
            $versionlessAnswer,
            VersionCommentType::Rejection,
            'إجابة خارج نطاق السؤال المعتمد ولا تستوفي معايير القبول.',
        );

        $fallbackVersion = Version::query()
            ->where('versionable_type', 'answer')
            ->where('versionable_id', $versionlessAnswer->id)
            ->firstOrFail();

        expect($fallbackVersion->status)->toBe(VersionStatus::Rejected);
        $this->assertDatabaseHas('version_comments', [
            'version_id' => $fallbackVersion->id,
            'comment_type' => VersionCommentType::Rejection->value,
        ]);
    });

    it('validates comment_type and minimum body length and enforces 403/404/409 guards', function (): void {
        Notification::fake();

        $reviewer = User::factory()->reviewer()->create();
        $translator = User::factory()->translator()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $pendingAnswer = Answer::factory()->pending()->create();

        expect(fn () => (new RejectAnswer)->handle(
            $reviewer,
            $pendingAnswer,
            VersionCommentType::General,
            'Valid length comment using disallowed general type.',
        ))->toThrow(ValidationException::class);

        expect(fn () => (new RejectAnswer)->handle(
            $reviewer,
            $pendingAnswer,
            VersionCommentType::Rejection,
            '  short  ',
        ))->toThrow(ValidationException::class);

        expect(fn () => (new RejectAnswer)->handle(
            $translator,
            $pendingAnswer,
            VersionCommentType::Rejection,
            'Unauthorized actor attempting to reject a pending answer.',
        ))->toThrow(AuthorizationException::class);

        $approvedAnswer = Answer::factory()->approved()->create();

        try {
            (new RejectAnswer)->handle(
                $reviewer,
                $approvedAnswer,
                VersionCommentType::Rejection,
                'Cannot reject an answer that is already published.',
            );
            $this->fail('Expected 409 HttpException when rejecting non-pending answer.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(409);
        }

        $deletedAnswer = Answer::factory()->pending()->create();
        $deletedAnswer->delete();

        expect(fn () => (new RejectAnswer)->handle(
            $superAdmin,
            $deletedAnswer,
            VersionCommentType::Rejection,
            'Cannot reject a soft-deleted answer submission.',
        ))->toThrow(ModelNotFoundException::class);

        Notification::assertNothingSent();
    });
});

describe('SoftDeleteAnswer action', function (): void {
    it('allows unapproved authors and answers.moderate actors while denying approved owners, intruders, and already-deleted answers', function (): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $moderator = User::factory()->reviewer()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $pendingAnswer = Answer::factory()->pending()->create(['user_id' => $author->id]);
        $pendingVersion = Version::factory()->forVersionable($pendingAnswer)->pending()->create([
            'submitted_by' => $author->id,
        ]);

        $approvedAnswer = Answer::factory()->approved()->create(['user_id' => $author->id]);

        expect(fn () => (new SoftDeleteAnswer)->handle($intruder, $pendingAnswer))
            ->toThrow(AuthorizationException::class);

        (new SoftDeleteAnswer)->handle($author, $pendingAnswer);

        expect($pendingAnswer->trashed())->toBeTrue();
        $this->assertSoftDeleted('answers', ['id' => $pendingAnswer->id]);
        $this->assertModelExists($pendingVersion);

        expect(fn () => (new SoftDeleteAnswer)->handle($superAdmin, $pendingAnswer))
            ->toThrow(ModelNotFoundException::class);

        expect(fn () => (new SoftDeleteAnswer)->handle($author, $approvedAnswer))
            ->toThrow(AuthorizationException::class);

        (new SoftDeleteAnswer)->handle($moderator, $approvedAnswer);
        $this->assertSoftDeleted('answers', ['id' => $approvedAnswer->id]);
    });
});
