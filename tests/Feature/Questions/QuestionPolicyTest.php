<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Policies\QuestionPolicy;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('QuestionPolicy viewing abilities', function (): void {
    it('resolves QuestionPolicy automatically via Gate for Question models and allows guests to browse and view approved questions', function (): void {
        $approvedQuestion = Question::factory()->approved()->create();
        $pendingQuestion = Question::factory()->pending()->create();
        $rejectedQuestion = Question::factory()->rejected()->create();
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        expect(Gate::getPolicyFor(Question::class))->toBeInstanceOf(QuestionPolicy::class);
        expect(Gate::allows('viewAny', Question::class))->toBeTrue();
        expect(Gate::allows('view', $approvedQuestion))->toBeTrue();
        expect(Gate::allows('view', $pendingQuestion))->toBeFalse();
        expect(Gate::allows('view', $rejectedQuestion))->toBeFalse();
        expect(Gate::allows('view', $deletedQuestion))->toBeFalse();
    });

    it('restricts pending and rejected questions to active owners and questions.moderate reviewers', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $inactiveOwner = User::factory()->inactive()->create();
        $inactiveOwner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();

        $ownerPendingQuestion = Question::factory()->pending()->create(['user_id' => $owner->id]);
        $ownerRejectedQuestion = Question::factory()->rejected()->create(['user_id' => $owner->id]);
        $inactiveOwnerPendingQuestion = Question::factory()->pending()->create(['user_id' => $inactiveOwner->id]);

        expect(Gate::forUser($owner)->allows('view', $ownerPendingQuestion))->toBeTrue();
        expect(Gate::forUser($owner)->allows('view', $ownerRejectedQuestion))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('view', $ownerPendingQuestion))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('view', $ownerRejectedQuestion))->toBeTrue();
        expect(Gate::forUser($otherContributor)->allows('view', $ownerPendingQuestion))->toBeFalse();
        expect(Gate::forUser($otherContributor)->allows('view', $ownerRejectedQuestion))->toBeFalse();
        expect(Gate::forUser($translator)->allows('view', $ownerPendingQuestion))->toBeFalse();
        expect(Gate::forUser($inactiveOwner)->allows('view', $inactiveOwnerPendingQuestion))->toBeFalse();
    });
});

describe('QuestionPolicy creation, direct publishing, and moderation capabilities', function (): void {
    it('enforces questions.submit, questions.publish, and questions.moderate across roles and active account states', function (): void {
        $unprivilegedUser = User::factory()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $directPublishOnlyUser = User::factory()->create();
        $directPublishOnlyUser->givePermissionTo(PermissionName::QuestionsPublish->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $softDeletedReviewer = User::factory()->reviewer()->create();
        $softDeletedReviewer->delete();
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $pendingQuestion = Question::factory()->pending()->create();
        $deletedQuestion = Question::factory()->pending()->create();
        $deletedQuestion->delete();

        expect(Gate::allows('create', Question::class))->toBeFalse();
        expect(Gate::allows('publish', Question::class))->toBeFalse();
        expect(Gate::allows('moderate', Question::class))->toBeFalse();
        expect(Gate::forUser($unprivilegedUser)->allows('create', Question::class))->toBeFalse();
        expect(Gate::forUser($inactiveContributor)->allows('create', Question::class))->toBeFalse();
        expect(Gate::forUser($contributor)->allows('create', Question::class))->toBeTrue();
        expect(Gate::forUser($directPublishOnlyUser)->allows('create', Question::class))->toBeTrue();

        expect(Gate::forUser($contributor)->allows('publish', Question::class))->toBeFalse();
        expect(Gate::forUser($translator)->allows('publish', Question::class))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('publish', Question::class))->toBeFalse();
        expect(Gate::forUser($admin)->allows('publish', Question::class))->toBeTrue();
        expect(Gate::forUser($inactiveAdmin)->allows('publish', Question::class))->toBeFalse();
        expect(Gate::forUser($directPublishOnlyUser)->allows('publish', Question::class))->toBeTrue();

        expect(Gate::forUser($contributor)->allows('moderate', Question::class))->toBeFalse();
        expect(Gate::forUser($contributor)->allows('moderate', $pendingQuestion))->toBeFalse();
        expect(Gate::forUser($translator)->allows('moderate', $pendingQuestion))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('moderate', Question::class))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('moderate', $pendingQuestion))->toBeTrue();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', Question::class))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', $pendingQuestion))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('update', $pendingQuestion))->toBeFalse();
        expect(Gate::forUser($softDeletedReviewer)->allows('moderate', Question::class))->toBeFalse();
        expect(Gate::forUser($admin)->allows('moderate', $pendingQuestion))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('moderate', $deletedQuestion))->toBeFalse();
        expect(Gate::forUser($superAdmin)->allows('moderate', $pendingQuestion))->toBeTrue();
    });
});

describe('QuestionPolicy update and answered-question deletion rules', function (): void {
    it('allows active owners with contributor permissions and questions.moderate actors to update non-trashed questions', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $unprivilegedOwner = User::factory()->create();
        $versionProposerOwner = User::factory()->create();
        $versionProposerOwner->givePermissionTo(PermissionName::VersionsPropose->value);

        $reviewer = User::factory()->reviewer()->create();

        $ownerQuestion = Question::factory()->approved()->create(['user_id' => $owner->id]);
        $unprivilegedQuestion = Question::factory()->approved()->create(['user_id' => $unprivilegedOwner->id]);
        $proposerQuestion = Question::factory()->approved()->create(['user_id' => $versionProposerOwner->id]);
        $deletedQuestion = Question::factory()->approved()->create(['user_id' => $owner->id]);
        $deletedQuestion->delete();

        expect(Gate::forUser($owner)->allows('update', $ownerQuestion))->toBeTrue();
        expect(Gate::forUser($versionProposerOwner)->allows('update', $proposerQuestion))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('update', $ownerQuestion))->toBeTrue();
        expect(Gate::forUser($otherContributor)->allows('update', $ownerQuestion))->toBeFalse();
        expect(Gate::forUser($unprivilegedOwner)->allows('update', $unprivilegedQuestion))->toBeFalse();
        expect(Gate::forUser($owner)->allows('update', $deletedQuestion))->toBeFalse();
    });

    it('allows an active owner to delete their own unanswered question and denies non-owners with 403', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $unansweredQuestion = Question::factory()->pending()->create(['user_id' => $owner->id]);

        expect(Gate::forUser($owner)->allows('delete', $unansweredQuestion))->toBeTrue();
        expect(Gate::forUser($otherContributor)->allows('delete', $unansweredQuestion))->toBeFalse();
        expect(fn () => Gate::forUser($otherContributor)->authorize('delete', $unansweredQuestion))
            ->toThrow(AuthorizationException::class);
    });

    it('denies owner deletion with 409 QUESTION_HAS_ANSWERS when active or soft-deleted answers exist while allowing questions.moderate actors', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();

        $questionWithPendingAnswer = Question::factory()->approved()->create(['user_id' => $owner->id]);
        Answer::factory()->pending()->create(['question_id' => $questionWithPendingAnswer->id]);

        $questionWithSoftDeletedAnswer = Question::factory()->approved()->create(['user_id' => $owner->id]);
        $softDeletedAnswer = Answer::factory()->pending()->create(['question_id' => $questionWithSoftDeletedAnswer->id]);
        $softDeletedAnswer->delete();

        $inspection = Gate::forUser($owner)->inspect('delete', $questionWithPendingAnswer);

        expect($inspection->allowed())->toBeFalse();
        expect($inspection->status())->toBe(HttpResponse::HTTP_CONFLICT);
        expect($inspection->code())->toBe(QuestionHasAnswersDeletionException::ERROR_CODE);

        expect(Gate::forUser($owner)->allows('delete', $questionWithPendingAnswer))->toBeFalse();
        expect(Gate::forUser($owner)->allows('delete', $questionWithSoftDeletedAnswer))->toBeFalse();
        expect(fn () => Gate::forUser($owner)->authorize('delete', $questionWithPendingAnswer))
            ->toThrow(QuestionHasAnswersDeletionException::class);

        expect(Gate::forUser($reviewer)->allows('delete', $questionWithPendingAnswer))->toBeTrue();
        expect(Gate::forUser($admin)->allows('delete', $questionWithSoftDeletedAnswer))->toBeTrue();
    });

    it('denies deletion when the question is already soft-deleted or the actor is inactive', function (): void {
        $inactiveOwner = User::factory()->inactive()->create();
        $inactiveOwner->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();

        $inactiveOwnerQuestion = Question::factory()->pending()->create(['user_id' => $inactiveOwner->id]);
        $alreadyDeletedQuestion = Question::factory()->pending()->create();
        $alreadyDeletedQuestion->delete();

        expect(Gate::forUser($inactiveOwner)->allows('delete', $inactiveOwnerQuestion))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('delete', $alreadyDeletedQuestion))->toBeFalse();
    });
});
