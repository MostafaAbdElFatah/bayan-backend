<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Seed a complete pending contributor answer with Version #1 records ready for moderation tests.
 *
 * @return array{answer: Answer, translation: AnswerTranslation, stepTranslation: ResponseMethodologyStepTranslation, version: Version}
 */
function seedPendingPublishableAnswer(Question $question, Language $language, User $author): array
{
    $answer = Answer::factory()->pending()->create([
        'question_id' => $question->id,
        'user_id' => $author->id,
    ]);
    $translation = AnswerTranslation::factory()->pending()->create([
        'answer_id' => $answer->id,
        'language_id' => $language->id,
        'short_answer' => 'خلاصة علمية محققة.',
        'detailed_answer' => 'تفصيل علمي موثق بالأدلة والمصادر الأصلية [Ref: كتاب البرهان ص77].',
        'translated_by' => $author->id,
    ]);
    $step = ResponseMethodologyStep::factory()->create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Analytical,
        'step_order' => 1,
    ]);
    $stepTranslation = ResponseMethodologyStepTranslation::factory()->pending()->create([
        'step_id' => $step->id,
        'language_id' => $language->id,
        'name' => 'تحليل الدليل النصي',
        'description' => 'تفكيك دلالات النص ومطابقتها مع القرائن السياقية.',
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

    return [
        'answer' => $answer,
        'translation' => $translation,
        'stepTranslation' => $stepTranslation,
        'version' => $answerVersion,
    ];
}

describe('Initial answer and question approval workflows and RBAC boundaries', function (): void {
    it('allows reviewers and admins to approve complete pending answers, publishes them publicly, and notifies the author', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create(['name' => 'Dr. Layla Reviewer']);

        ['answer' => $answer, 'translation' => $translation, 'stepTranslation' => $stepTranslation] = seedPendingPublishableAnswer(
            $question,
            $arabic,
            $author,
        );

        $response = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$answer->id}/approve");

        $response->assertOk();

        $freshAnswer = $answer->fresh();
        expect($freshAnswer?->status)->toBe(ContentStatus::Approved);
        expect($freshAnswer?->reviewed_by)->toBe($reviewer->id);
        expect($freshAnswer?->reviewed_at)->not->toBeNull();
        expect($translation->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($translation->fresh()?->reviewed_by)->toBe($reviewer->id);
        expect($stepTranslation->fresh()?->status)->toBe(ContentStatus::Approved);

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'answer',
            'versionable_id' => $answer->id,
            'version_number' => 1,
            'status' => VersionStatus::Approved->value,
            'reviewed_by' => $reviewer->id,
        ]);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $answer->id
                && $notification->decision === VersionStatus::Approved
                && $notification->reviewerName === 'Dr. Layla Reviewer',
        );

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertJsonCount(1, 'data.answers')
            ->assertJsonPath('data.answers.0.id', $answer->id);
    });

    it('allows reviewers and admins to approve initial pending questions, makes them publicly discoverable, and notifies the author', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);
        $admin = User::factory()->admin()->create(['name' => 'Chief Editor']);

        $question = Question::factory()->pending()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال معلق بانتظار اعتماد المراجع العلمي',
            'body' => 'تفاصيل سؤال علمي كامل للتحقق من انتقاله إلى النشر العام فور اعتماده.',
            'translated_by' => $author->id,
        ]);
        Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/admin/moderation/questions/{$question->id}/approve");

        $response->assertOk();

        expect($question->fresh()?->status)->toBe(ContentStatus::Approved);
        expect($question->fresh()?->reviewed_by)->toBe($admin->id);
        expect($translation->fresh()?->status)->toBe(ContentStatus::Approved);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $question->id
                && $notification->decision === VersionStatus::Approved,
        );

        app('auth')->forgetGuards();

        $this->getJson('/api/v1/questions?lang=ar')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $question->id);
    });

    it('returns 401 for guests and 403 for translators and regular contributors on non-translation question and answer moderation endpoints', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $regularUser = User::factory()->create();
        $regularUser->assignRole(RoleName::User->value);

        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);

        $approvedQuestion = Question::factory()->approved()->create();
        ['answer' => $pendingAnswer] = seedPendingPublishableAnswer($approvedQuestion, $arabic, $author);

        $this->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/approve")
            ->assertUnauthorized();

        foreach ([$translator, $regularUser] as $unauthorizedActor) {
            $this->actingAs($unauthorizedActor)
                ->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/approve")
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/reject", [
                    'comment_type' => 'rejection',
                    'body' => 'Unauthorized rejection attempt by an actor lacking answers.moderate.',
                ])
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->postJson("/api/v1/admin/moderation/questions/{$pendingQuestion->id}/approve")
                ->assertForbidden();

            $this->actingAs($unauthorizedActor)
                ->postJson("/api/v1/admin/moderation/questions/{$pendingQuestion->id}/reject", [
                    'comment_type' => 'rejection',
                    'body' => 'Unauthorized rejection attempt by an actor lacking questions.moderate.',
                ])
                ->assertForbidden();
        }

        expect($pendingAnswer->fresh()?->status)->toBe(ContentStatus::Pending);
        expect($pendingQuestion->fresh()?->status)->toBe(ContentStatus::Pending);
        Notification::assertNothingSent();
    });
});

describe('Mandatory rejection comments and author feedback notifications', function (): void {
    it('returns 422 when rejecting an answer or question without a valid rejection/change_request comment and succeeds with 200 when provided', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create(['name' => 'Reviewer Tariq']);

        $approvedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'language_id' => $arabic->id,
        ]);

        ['answer' => $pendingAnswer, 'version' => $answerVersion] = seedPendingPublishableAnswer(
            $approvedQuestion,
            $arabic,
            $author,
        );

        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);
        $pendingQuestionTranslation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);
        $questionVersion = Version::factory()->forVersionable($pendingQuestion)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);
        Version::factory()->forVersionable($pendingQuestionTranslation)->pending()->create([
            'version_number' => 1,
            'submitted_by' => $author->id,
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['comment_type', 'body']);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/reject", [
                'comment_type' => 'general',
                'body' => 'Too short',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['comment_type', 'body']);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/questions/{$pendingQuestion->id}/reject", [
                'comment_type' => 'rejection',
                'body' => 'Short',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['body']);

        expect($pendingAnswer->fresh()?->status)->toBe(ContentStatus::Pending);
        expect($pendingQuestion->fresh()?->status)->toBe(ContentStatus::Pending);
        $this->assertDatabaseCount('version_comments', 0);
        Notification::assertNothingSent();

        $rejectAnswerResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/answers/{$pendingAnswer->id}/reject", [
                'comment_type' => 'change_request',
                'body' => 'يرجى توثيق الشاهد التاريخي برقم الجزء والصفحة من الطبعة المحققة قبل إعادة الاعتماد.',
            ]);

        $rejectAnswerResponse->assertOk();

        expect($pendingAnswer->fresh()?->status)->toBe(ContentStatus::Rejected);
        expect($pendingAnswer->fresh()?->reviewed_by)->toBe($reviewer->id);

        $this->assertDatabaseHas('versions', [
            'id' => $answerVersion->id,
            'status' => VersionStatus::Rejected->value,
            'reviewed_by' => $reviewer->id,
        ]);
        $this->assertDatabaseHas('version_comments', [
            'version_id' => $answerVersion->id,
            'user_id' => $reviewer->id,
            'comment_type' => VersionCommentType::ChangeRequest->value,
            'body' => 'يرجى توثيق الشاهد التاريخي برقم الجزء والصفحة من الطبعة المحققة قبل إعادة الاعتماد.',
        ]);

        $rejectQuestionResponse = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/questions/{$pendingQuestion->id}/reject", [
                'comment_type' => 'rejection',
                'body' => 'السؤال مكرر نصاً ومضموناً مع مدخل منشور في قسم العقيدة والمناهج.',
            ]);

        $rejectQuestionResponse->assertOk();

        expect($pendingQuestion->fresh()?->status)->toBe(ContentStatus::Rejected);
        $this->assertDatabaseHas('version_comments', [
            'version_id' => $questionVersion->id,
            'user_id' => $reviewer->id,
            'comment_type' => VersionCommentType::Rejection->value,
        ]);

        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $pendingAnswer->id
                && $notification->decision === VersionStatus::Rejected
                && $notification->commentType === VersionCommentType::ChangeRequest,
        );
        Notification::assertSentTo(
            $author,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionableType === 'question'
                && $notification->versionableId === $pendingQuestion->id
                && $notification->decision === VersionStatus::Rejected
                && $notification->commentType === VersionCommentType::Rejection,
        );
    });
});
