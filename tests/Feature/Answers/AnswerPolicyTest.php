<?php

declare(strict_types=1);

use App\Features\Answers\Exceptions\ApprovedAnswerImmutableException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Policies\AnswerPolicy;
use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('AnswerPolicy viewing abilities', function (): void {
    it('resolves AnswerPolicy automatically via Gate for Answer models and allows guests to browse and view approved answers', function (): void {
        $approvedAnswer = Answer::factory()->approved()->create();
        $pendingAnswer = Answer::factory()->pending()->create();
        $rejectedAnswer = Answer::factory()->rejected()->create();
        $deletedAnswer = Answer::factory()->approved()->create();
        $deletedAnswer->delete();

        expect(Gate::getPolicyFor(Answer::class))->toBeInstanceOf(AnswerPolicy::class);
        expect(Gate::allows('viewAny', Answer::class))->toBeTrue();
        expect(Gate::allows('view', $approvedAnswer))->toBeTrue();
        expect(Gate::allows('view', $pendingAnswer))->toBeFalse();
        expect(Gate::allows('view', $rejectedAnswer))->toBeFalse();
        expect(Gate::allows('view', $deletedAnswer))->toBeFalse();
    });

    it('restricts pending and rejected answers to active owners and answers.moderate reviewers', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $inactiveOwner = User::factory()->inactive()->create();
        $inactiveOwner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();

        $ownerPendingAnswer = Answer::factory()->pending()->create(['user_id' => $owner->id]);
        $ownerRejectedAnswer = Answer::factory()->rejected()->create(['user_id' => $owner->id]);
        $inactiveOwnerPendingAnswer = Answer::factory()->pending()->create(['user_id' => $inactiveOwner->id]);

        expect(Gate::forUser($owner)->allows('view', $ownerPendingAnswer))->toBeTrue();
        expect(Gate::forUser($owner)->allows('view', $ownerRejectedAnswer))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('view', $ownerPendingAnswer))->toBeTrue();
        expect(Gate::forUser($otherContributor)->allows('view', $ownerPendingAnswer))->toBeFalse();
        expect(Gate::forUser($translator)->allows('view', $ownerPendingAnswer))->toBeFalse();
        expect(Gate::forUser($inactiveOwner)->allows('view', $inactiveOwnerPendingAnswer))->toBeFalse();
    });
});

describe('AnswerPolicy creation, direct publishing, and moderation capabilities', function (): void {
    it('enforces answers.submit, answers.publish, and answers.moderate across roles and active account states', function (): void {
        $unprivilegedUser = User::factory()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $directPublishOnlyUser = User::factory()->create();
        $directPublishOnlyUser->givePermissionTo(PermissionName::AnswersPublish->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $pendingAnswer = Answer::factory()->pending()->create();
        $deletedAnswer = Answer::factory()->pending()->create();
        $deletedAnswer->delete();

        expect(Gate::allows('create', Answer::class))->toBeFalse();
        expect(Gate::forUser($unprivilegedUser)->allows('create', Answer::class))->toBeFalse();
        expect(Gate::forUser($inactiveContributor)->allows('create', Answer::class))->toBeFalse();
        expect(Gate::forUser($contributor)->allows('create', Answer::class))->toBeTrue();
        expect(Gate::forUser($directPublishOnlyUser)->allows('create', Answer::class))->toBeTrue();

        expect(Gate::forUser($contributor)->allows('publish', Answer::class))->toBeFalse();
        expect(Gate::forUser($translator)->allows('publish', Answer::class))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('publish', Answer::class))->toBeFalse();
        expect(Gate::forUser($admin)->allows('publish', Answer::class))->toBeTrue();
        expect(Gate::forUser($directPublishOnlyUser)->allows('publish', Answer::class))->toBeTrue();

        expect(Gate::forUser($contributor)->allows('moderate', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($translator)->allows('moderate', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('moderate', $pendingAnswer))->toBeTrue();
        expect(Gate::forUser($admin)->allows('moderate', $pendingAnswer))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('moderate', $deletedAnswer))->toBeFalse();
        expect(Gate::forUser($superAdmin)->allows('moderate', $pendingAnswer))->toBeTrue();
    });
});

describe('AnswerPolicy update and delete rules', function (): void {
    it('allows active owners with contributor permissions and answers.moderate actors to update non-trashed answers', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $unprivilegedOwner = User::factory()->create();
        $versionProposerOwner = User::factory()->create();
        $versionProposerOwner->givePermissionTo(PermissionName::VersionsPropose->value);

        $reviewer = User::factory()->reviewer()->create();

        $ownerAnswer = Answer::factory()->approved()->create(['user_id' => $owner->id]);
        $unprivilegedAnswer = Answer::factory()->approved()->create(['user_id' => $unprivilegedOwner->id]);
        $proposerAnswer = Answer::factory()->approved()->create(['user_id' => $versionProposerOwner->id]);
        $deletedAnswer = Answer::factory()->approved()->create(['user_id' => $owner->id]);
        $deletedAnswer->delete();

        expect(Gate::forUser($owner)->allows('update', $ownerAnswer))->toBeTrue();
        expect(Gate::forUser($versionProposerOwner)->allows('update', $proposerAnswer))->toBeTrue();
        expect(Gate::forUser($unprivilegedOwner)->allows('update', $unprivilegedAnswer))->toBeFalse();
        expect(Gate::forUser($otherContributor)->allows('update', $ownerAnswer))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('update', $ownerAnswer))->toBeTrue();
        expect(Gate::forUser($owner)->allows('update', $deletedAnswer))->toBeFalse();
    });

    it('allows authors to soft-delete only their own unapproved answers and allows answers.moderate actors to delete any non-trashed answer', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();

        $pendingAnswer = Answer::factory()->pending()->create(['user_id' => $owner->id]);
        $rejectedAnswer = Answer::factory()->rejected()->create(['user_id' => $owner->id]);
        $approvedAnswer = Answer::factory()->approved()->create(['user_id' => $owner->id]);
        $deletedAnswer = Answer::factory()->pending()->create(['user_id' => $owner->id]);
        $deletedAnswer->delete();

        expect(Gate::forUser($owner)->allows('delete', $pendingAnswer))->toBeTrue();
        expect(Gate::forUser($owner)->allows('delete', $rejectedAnswer))->toBeTrue();
        expect(Gate::forUser($owner)->allows('delete', $approvedAnswer))->toBeFalse();
        expect(Gate::forUser($owner)->allows('delete', $deletedAnswer))->toBeFalse();
        expect(Gate::forUser($otherContributor)->allows('delete', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($translator)->allows('delete', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('delete', $approvedAnswer))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('delete', $deletedAnswer))->toBeFalse();
    });

    it('denies guests, inactive or soft-deleted actors, and unprivileged owners across mutating and moderation abilities', function (): void {
        $unprivilegedOwner = User::factory()->create();

        $softDeletedOwner = User::factory()->create();
        $softDeletedOwner->assignRole(RoleName::User->value);
        $softDeletedOwner->delete();

        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $softDeletedReviewer = User::factory()->reviewer()->create();
        $softDeletedReviewer->delete();

        $inactivePublisher = User::factory()->admin()->inactive()->create();

        $submitOnlyOwner = User::factory()->create();
        $submitOnlyOwner->givePermissionTo(PermissionName::AnswersSubmit->value);

        $publishOnlyUser = User::factory()->create();
        $publishOnlyUser->givePermissionTo(PermissionName::AnswersPublish->value);

        $proposeOnlyOwner = User::factory()->create();
        $proposeOnlyOwner->givePermissionTo(PermissionName::VersionsPropose->value);

        $pendingAnswer = Answer::factory()->pending()->create(['user_id' => $unprivilegedOwner->id]);
        $softDeletedOwnerAnswer = Answer::factory()->pending()->create(['user_id' => $softDeletedOwner->id]);
        $submitOnlyAnswer = Answer::factory()->pending()->create(['user_id' => $submitOnlyOwner->id]);
        $proposeOnlyAnswer = Answer::factory()->pending()->create(['user_id' => $proposeOnlyOwner->id]);

        expect(Gate::allows('publish', Answer::class))->toBeFalse();
        expect(Gate::allows('moderate', Answer::class))->toBeFalse();
        expect(Gate::allows('moderate', $pendingAnswer))->toBeFalse();
        expect(Gate::allows('update', $pendingAnswer))->toBeFalse();
        expect(Gate::allows('delete', $pendingAnswer))->toBeFalse();

        expect(Gate::forUser($unprivilegedOwner)->allows('delete', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($softDeletedOwner)->allows('view', $softDeletedOwnerAnswer))->toBeFalse();
        expect(Gate::forUser($softDeletedOwner)->allows('update', $softDeletedOwnerAnswer))->toBeFalse();
        expect(Gate::forUser($softDeletedOwner)->allows('delete', $softDeletedOwnerAnswer))->toBeFalse();

        expect(Gate::forUser($inactivePublisher)->allows('publish', Answer::class))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', Answer::class))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('update', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('delete', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($softDeletedReviewer)->allows('moderate', Answer::class))->toBeFalse();

        expect(Gate::forUser($submitOnlyOwner)->allows('create', Answer::class))->toBeTrue();
        expect(Gate::forUser($submitOnlyOwner)->allows('update', $submitOnlyAnswer))->toBeTrue();
        expect(Gate::forUser($submitOnlyOwner)->allows('delete', $submitOnlyAnswer))->toBeTrue();
        expect(Gate::forUser($publishOnlyUser)->allows('create', Answer::class))->toBeTrue();
        expect(Gate::forUser($publishOnlyUser)->allows('update', $pendingAnswer))->toBeFalse();
        expect(Gate::forUser($proposeOnlyOwner)->allows('create', Answer::class))->toBeFalse();
        expect(Gate::forUser($proposeOnlyOwner)->allows('update', $proposeOnlyAnswer))->toBeTrue();
        expect(Gate::forUser($proposeOnlyOwner)->allows('delete', $proposeOnlyAnswer))->toBeFalse();
    });

    it('restricts updateOwnUnapproved and submitForReview to active answer owners while unapproved and locks once approved', function (): void {
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);

        $publishOnlyOwner = User::factory()->create();
        $publishOnlyOwner->givePermissionTo(PermissionName::AnswersPublish->value);

        $proposeOnlyOwner = User::factory()->create();
        $proposeOnlyOwner->givePermissionTo(PermissionName::VersionsPropose->value);

        $inactiveOwner = User::factory()->inactive()->create();
        $inactiveOwner->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();

        $unsubmittedAnswer = Answer::factory()->unsubmitted()->create(['user_id' => $owner->id]);
        $queuedPendingAnswer = Answer::factory()->pending()->create(['user_id' => $owner->id]);
        $rejectedAnswer = Answer::factory()->rejected()->create(['user_id' => $owner->id]);
        $approvedAnswer = Answer::factory()->approved()->create(['user_id' => $owner->id]);
        $deletedAnswer = Answer::factory()->unsubmitted()->create(['user_id' => $owner->id]);
        $deletedAnswer->delete();

        $publishOwnerAnswer = Answer::factory()->unsubmitted()->create(['user_id' => $publishOnlyOwner->id]);
        $proposeOwnerAnswer = Answer::factory()->unsubmitted()->create(['user_id' => $proposeOnlyOwner->id]);
        $inactiveOwnerAnswer = Answer::factory()->unsubmitted()->create(['user_id' => $inactiveOwner->id]);

        expect($unsubmittedAnswer->isSubmittedForReview())->toBeFalse()
            ->and($queuedPendingAnswer->isSubmittedForReview())->toBeTrue();

        foreach (['updateOwnUnapproved', 'submitForReview'] as $ability) {
            expect(Gate::forUser($owner)->allows($ability, $unsubmittedAnswer))->toBeTrue();
            expect(Gate::forUser($owner)->allows($ability, $queuedPendingAnswer))->toBeTrue();
            expect(Gate::forUser($owner)->allows($ability, $rejectedAnswer))->toBeTrue();
            expect(Gate::forUser($publishOnlyOwner)->allows($ability, $publishOwnerAnswer))->toBeTrue();

            expect(Gate::forUser($owner)->allows($ability, $approvedAnswer))->toBeFalse();
            expect(Gate::forUser($owner)->allows($ability, $deletedAnswer))->toBeFalse();
            expect(Gate::forUser($reviewer)->allows($ability, $unsubmittedAnswer))->toBeFalse();
            expect(Gate::forUser($proposeOnlyOwner)->allows($ability, $proposeOwnerAnswer))->toBeFalse();
            expect(Gate::forUser($inactiveOwner)->allows($ability, $inactiveOwnerAnswer))->toBeFalse();
        }

        $exception = new ApprovedAnswerImmutableException(answerId: $approvedAnswer->id);
        expect($exception->errorCode())->toBe('ANSWER_ALREADY_APPROVED')
            ->and($exception->getStatusCode())->toBe(409)
            ->and($exception->context())->toBe([
                'error_code' => 'ANSWER_ALREADY_APPROVED',
                'answer_id' => $approvedAnswer->id,
            ]);
    });
});
