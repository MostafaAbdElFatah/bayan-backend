<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Actions\SoftDeleteQuestion;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('SoftDeleteQuestion owner and answered-question rules', function (): void {
    it('allows an active author holding questions.submit to soft-delete their own unanswered question while preserving translations, comments, and version history', function (): void {
        $arabic = Language::factory()->arabic()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $question = Question::factory()->pending()->create(['user_id' => $author->id]);
        $translation = QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
        ]);
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'language_code' => $arabic->code,
        ]);
        $questionVersion = Version::factory()->forVersionable($question)->pending()->create([
            'submitted_by' => $author->id,
        ]);
        $translationVersion = Version::factory()->forVersionable($translation)->pending()->create([
            'submitted_by' => $author->id,
        ]);

        (new SoftDeleteQuestion)->handle($author, $question);

        expect($question->trashed())->toBeTrue();
        $this->assertSoftDeleted('questions', ['id' => $question->id]);
        $this->assertModelExists($translation);
        $this->assertModelExists($comment);
        $this->assertModelExists($questionVersion);
        $this->assertModelExists($translationVersion);
    });

    it('throws QuestionHasAnswersDeletionException (409 QUESTION_HAS_ANSWERS) and preserves the question when an author attempts to delete a question with active or soft-deleted answers', function (
        ContentStatus $answerStatus,
        bool $softDeleteAnswer,
    ): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $answer = Answer::factory()->create([
            'question_id' => $question->id,
            'status' => $answerStatus,
        ]);

        if ($softDeleteAnswer) {
            $answer->delete();
        }

        try {
            (new SoftDeleteQuestion)->handle($author, $question);
            $this->fail('Expected QuestionHasAnswersDeletionException was not thrown.');
        } catch (QuestionHasAnswersDeletionException $exception) {
            expect($exception->getCode())->toBe(HttpResponse::HTTP_CONFLICT);
            expect($exception->questionId)->toBe($question->id);
            expect($exception->context()['error_code'])->toBe(QuestionHasAnswersDeletionException::ERROR_CODE);
        }

        expect($question->trashed())->toBeFalse();
        expect($question->fresh()?->deleted_at)->toBeNull();
    })->with([
        'pending answer' => [ContentStatus::Pending, false],
        'approved answer' => [ContentStatus::Approved, false],
        'rejected answer' => [ContentStatus::Rejected, false],
        'soft-deleted answer' => [ContentStatus::Pending, true],
    ]);
});

describe('SoftDeleteQuestion moderation override, authorization boundaries, and idempotency guards', function (): void {
    it('allows reviewers, admins, and active super-admins to soft-delete questions even when answers exist while preserving answer and version records', function (
        Closure $resolveModerator,
    ): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        /** @var User $moderator */
        $moderator = $resolveModerator();

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        $version = Version::factory()->forVersionable($question)->approved()->create([
            'submitted_by' => $author->id,
        ]);

        (new SoftDeleteQuestion)->handle($moderator, $question);

        expect($question->trashed())->toBeTrue();
        $this->assertSoftDeleted('questions', ['id' => $question->id]);
        $this->assertModelExists($answer);
        $this->assertModelExists($version);
    })->with([
        'reviewer (questions.moderate)' => [static fn (): User => User::factory()->reviewer()->create()],
        'admin (questions.moderate)' => [static fn (): User => User::factory()->admin()->create()],
        'active super-admin (Gate::before)' => [static fn (): User => User::factory()->superAdmin()->create()],
    ]);

    it('throws AuthorizationException when a non-owner, translator, inactive owner, inactive super-admin, or unprivileged user attempts deletion', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();

        $inactiveOwner = User::factory()->inactive()->create();
        $inactiveOwner->assignRole(RoleName::User->value);

        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();
        $unprivilegedOwner = User::factory()->create();

        $ownerQuestion = Question::factory()->pending()->create(['user_id' => $owner->id]);
        $inactiveOwnerQuestion = Question::factory()->pending()->create(['user_id' => $inactiveOwner->id]);
        $unprivilegedOwnerQuestion = Question::factory()->pending()->create(['user_id' => $unprivilegedOwner->id]);

        $action = new SoftDeleteQuestion;

        expect(fn () => $action->handle($otherContributor, $ownerQuestion))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $action->handle($translator, $ownerQuestion))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $action->handle($inactiveOwner, $inactiveOwnerQuestion))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $action->handle($inactiveSuperAdmin, $ownerQuestion))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $action->handle($unprivilegedOwner, $unprivilegedOwnerQuestion))
            ->toThrow(AuthorizationException::class);

        expect($ownerQuestion->fresh()?->deleted_at)->toBeNull();
        expect($inactiveOwnerQuestion->fresh()?->deleted_at)->toBeNull();
        expect($unprivilegedOwnerQuestion->fresh()?->deleted_at)->toBeNull();
    });

    it('throws ModelNotFoundException without overwriting deleted_at when the question is already soft-deleted or missing', function (): void {
        $moderator = User::factory()->reviewer()->create();

        $originalDeletedAt = now()->subHour()->startOfSecond();
        $alreadyDeletedQuestion = Question::factory()->pending()->create([
            'deleted_at' => $originalDeletedAt,
        ]);

        $missingQuestion = new Question;
        $missingQuestion->id = $alreadyDeletedQuestion->id + 999;

        $action = new SoftDeleteQuestion;

        expect(fn () => $action->handle($moderator, $alreadyDeletedQuestion))
            ->toThrow(ModelNotFoundException::class);
        expect(fn () => $action->handle($moderator, $missingQuestion))
            ->toThrow(ModelNotFoundException::class);

        $persistedDeletedAt = Question::withTrashed()
            ->findOrFail($alreadyDeletedQuestion->id)
            ->deleted_at;

        expect($persistedDeletedAt?->equalTo($originalDeletedAt))->toBeTrue();
    });
});
