<?php

declare(strict_types=1);

use App\Features\Comments\Models\Comment;
use App\Features\Comments\Policies\CommentPolicy;
use App\Features\Questions\Models\Question;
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

describe('CommentPolicy viewing abilities', function (): void {
    it('resolves CommentPolicy automatically via Gate and allows guests to view non-deleted comments on approved questions', function (): void {
        $approvedQuestion = Question::factory()->approved()->create();
        $pendingQuestion = Question::factory()->pending()->create();

        $publicComment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
        ]);
        $deletedComment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
        ]);
        $deletedComment->delete();

        $commentOnPendingQuestion = Comment::factory()->create([
            'question_id' => $pendingQuestion->id,
        ]);

        expect(Gate::getPolicyFor(Comment::class))->toBeInstanceOf(CommentPolicy::class);
        expect(Gate::allows('viewAny', Comment::class))->toBeTrue();
        expect(Gate::allows('view', $publicComment))->toBeTrue();
        expect(Gate::allows('view', $deletedComment))->toBeFalse();
        expect(Gate::allows('view', $commentOnPendingQuestion))->toBeFalse();
    });

    it('restricts comments on unapproved questions to active owners and moderators while hiding comments on soft-deleted questions', function (): void {
        $questionOwner = User::factory()->create();
        $questionOwner->assignRole(RoleName::User->value);

        $commentAuthor = User::factory()->create();
        $commentAuthor->assignRole(RoleName::User->value);

        $outsider = User::factory()->create();
        $outsider->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $commentsModeratorOnly = User::factory()->create();
        $commentsModeratorOnly->givePermissionTo(PermissionName::CommentsModerate->value);
        $questionsModeratorOnly = User::factory()->create();
        $questionsModeratorOnly->givePermissionTo(PermissionName::QuestionsModerate->value);

        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $questionOwner->id]);
        $commentOnPending = Comment::factory()->create([
            'question_id' => $pendingQuestion->id,
            'user_id' => $commentAuthor->id,
        ]);

        $deletedQuestion = Question::factory()->approved()->create();
        $commentOnDeletedQuestion = Comment::factory()->create([
            'question_id' => $deletedQuestion->id,
            'user_id' => $commentAuthor->id,
        ]);
        $deletedQuestion->delete();
        $commentOnDeletedQuestion->unsetRelation('question');

        expect(Gate::forUser($questionOwner)->allows('view', $commentOnPending))->toBeTrue();
        expect(Gate::forUser($commentAuthor)->allows('view', $commentOnPending))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('view', $commentOnPending))->toBeTrue();
        expect(Gate::forUser($commentsModeratorOnly)->allows('view', $commentOnPending))->toBeTrue();
        expect(Gate::forUser($questionsModeratorOnly)->allows('view', $commentOnPending))->toBeTrue();
        expect(Gate::forUser($inactiveReviewer)->allows('view', $commentOnPending))->toBeFalse();
        expect(Gate::forUser($outsider)->allows('view', $commentOnPending))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('view', $commentOnDeletedQuestion))->toBeFalse();
    });
});

describe('CommentPolicy creation rules', function (): void {
    it('requires active accounts holding comments.create and allows commenting only on non-trashed approved questions', function (): void {
        $unprivilegedUser = User::factory()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);

        $approvedQuestion = Question::factory()->approved()->create();

        expect(Gate::allows('create', Comment::class))->toBeFalse();
        expect(Gate::forUser($unprivilegedUser)->allows('create', [Comment::class, $approvedQuestion]))->toBeFalse();
        expect(Gate::forUser($inactiveContributor)->allows('create', [Comment::class, $approvedQuestion]))->toBeFalse();
        expect(Gate::forUser($contributor)->allows('create', Comment::class))->toBeTrue();
        expect(Gate::forUser($contributor)->allows('create', [Comment::class, $approvedQuestion]))->toBeTrue();
    });

    it('denies commenting on soft-deleted or third-party unapproved questions with 404 status to avoid draft enumeration', function (): void {
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $thirdPartyPendingQuestion = Question::factory()->pending()->create();
        $ownPendingQuestion = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        $questionModeratorCommenter = User::factory()->create();
        $questionModeratorCommenter->givePermissionTo([
            PermissionName::CommentsCreate->value,
            PermissionName::QuestionsModerate->value,
        ]);

        $deletedInspection = Gate::forUser($contributor)->inspect('create', [Comment::class, $deletedQuestion]);
        $thirdPartyPendingInspection = Gate::forUser($contributor)->inspect('create', [Comment::class, $thirdPartyPendingQuestion]);
        $ownPendingInspection = Gate::forUser($contributor)->inspect('create', [Comment::class, $ownPendingQuestion]);
        $moderatorPendingInspection = Gate::forUser($questionModeratorCommenter)->inspect('create', [Comment::class, $thirdPartyPendingQuestion]);

        expect($deletedInspection->allowed())->toBeFalse();
        expect($deletedInspection->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        expect($thirdPartyPendingInspection->allowed())->toBeFalse();
        expect($thirdPartyPendingInspection->status())->toBe(HttpResponse::HTTP_NOT_FOUND);

        expect($ownPendingInspection->allowed())->toBeFalse();
        expect($ownPendingInspection->status())->toBeNull();

        expect($moderatorPendingInspection->allowed())->toBeFalse();
        expect($moderatorPendingInspection->status())->toBeNull();

        try {
            Gate::forUser($contributor)->authorize('create', [Comment::class, $thirdPartyPendingQuestion]);
            $this->fail('Expected AuthorizationException was not thrown.');
        } catch (AuthorizationException $exception) {
            expect($exception->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
        }
    });
});

describe('CommentPolicy ownership and comments.moderate update/delete rules', function (): void {
    it('allows active authors with comments.create and comments.moderate actors to update and soft-delete non-trashed comments while denying other contributors', function (): void {
        $approvedQuestion = Question::factory()->approved()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $otherContributor = User::factory()->create();
        $otherContributor->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $unprivilegedAuthor = User::factory()->create();
        $inactiveAuthor = User::factory()->inactive()->create();
        $inactiveAuthor->assignRole(RoleName::User->value);

        $comment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $author->id,
        ]);
        $unprivilegedComment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $unprivilegedAuthor->id,
        ]);
        $inactiveComment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $inactiveAuthor->id,
        ]);
        $deletedComment = Comment::factory()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $author->id,
        ]);
        $deletedComment->delete();

        expect(Gate::forUser($author)->allows('update', $comment))->toBeTrue();
        expect(Gate::forUser($author)->allows('delete', $comment))->toBeTrue();

        expect(Gate::forUser($otherContributor)->allows('update', $comment))->toBeFalse();
        expect(Gate::forUser($otherContributor)->allows('delete', $comment))->toBeFalse();
        expect(Gate::forUser($translator)->allows('update', $comment))->toBeFalse();
        expect(Gate::forUser($translator)->allows('delete', $comment))->toBeFalse();

        expect(Gate::allows('moderate', Comment::class))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('moderate', Comment::class))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('update', $comment))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('delete', $comment))->toBeTrue();
        expect(Gate::forUser($reviewer)->allows('moderate', $comment))->toBeTrue();
        expect(Gate::forUser($admin)->allows('delete', $comment))->toBeTrue();
        expect(Gate::forUser($translator)->allows('moderate', Comment::class))->toBeFalse();
        expect(Gate::forUser($translator)->allows('moderate', $comment))->toBeFalse();

        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', Comment::class))->toBeFalse();
        expect(Gate::forUser($inactiveReviewer)->allows('moderate', $comment))->toBeFalse();

        expect(Gate::forUser($unprivilegedAuthor)->allows('update', $unprivilegedComment))->toBeFalse();
        expect(Gate::forUser($unprivilegedAuthor)->allows('delete', $unprivilegedComment))->toBeFalse();
        expect(Gate::forUser($inactiveAuthor)->allows('update', $inactiveComment))->toBeFalse();
        expect(Gate::forUser($inactiveAuthor)->allows('delete', $inactiveComment))->toBeFalse();

        expect(Gate::forUser($author)->allows('update', $deletedComment))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('delete', $deletedComment))->toBeFalse();
        expect(Gate::forUser($reviewer)->allows('moderate', $deletedComment))->toBeFalse();
    });
});
