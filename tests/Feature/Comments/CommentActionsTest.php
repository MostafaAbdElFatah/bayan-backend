<?php

declare(strict_types=1);

use App\Features\Comments\Actions\CreateComment;
use App\Features\Comments\Actions\SoftDeleteComment;
use App\Features\Comments\Actions\UpdateComment;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('CreateComment action', function (): void {
    it('creates a comment on an approved question, hydrates author, and records an approved Version #1 snapshot', function (): void {
        $question = Question::factory()->approved()->create();

        $contributor = User::factory()->create(['name' => 'Mariam Scholar']);
        $contributor->assignRole(RoleName::User->value);

        $comment = (new CreateComment)->handle($contributor, $question, [
            'body' => 'تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.',
        ]);

        expect($comment->question_id)->toBe($question->id);
        expect($comment->user_id)->toBe($contributor->id);
        expect($comment->body)->toBe('تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.');
        expect($comment->relationLoaded('author'))->toBeTrue();
        expect($comment->author->id)->toBe($contributor->id);

        $version = Version::query()
            ->where('versionable_type', 'comment')
            ->where('versionable_id', $comment->id)
            ->firstOrFail();

        expect($version->version_number)->toBe(1);
        expect($version->base_version_id)->toBeNull();
        expect($version->status)->toBe(VersionStatus::Approved);
        expect($version->submitted_by)->toBe($contributor->id);
        expect($version->reviewed_by)->toBe($contributor->id);
        expect($version->reviewed_at)->not->toBeNull();
        expect($version->snapshot)->toBe([
            'body' => 'تعليق منهجي يضيف إحالة موثقة إلى المصدر الأصلي.',
        ]);
    });

    it('enforces CommentPolicy create authorization including 403 unprivileged denials and 404 anti-enumeration denials on unapproved third-party questions', function (): void {
        $approvedQuestion = Question::factory()->approved()->create();
        $pendingThirdPartyQuestion = Question::factory()->pending()->create();

        $unprivilegedUser = User::factory()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $action = new CreateComment;

        expect(fn () => $action->handle($unprivilegedUser, $approvedQuestion, [
            'body' => 'محاولة تعليق بدون صلاحية.',
        ]))->toThrow(AuthorizationException::class);

        try {
            $action->handle($contributor, $pendingThirdPartyQuestion, [
                'body' => 'محاولة تعليق على سؤال غير منشور.',
            ]);
            $this->fail('Expected AuthorizationException was not thrown.');
        } catch (AuthorizationException $exception) {
            expect($exception->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
        }

        $this->assertDatabaseCount('comments', 0);
        $this->assertDatabaseCount('versions', 0);
    });
});

describe('UpdateComment action', function (): void {
    it('updates own comment and records sequential Version #2 and #3 linked to their latest approved base versions', function (): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        $comment = (new CreateComment)->handle($author, $question, [
            'body' => 'النص الأولي للتعليق قبل التعديل.',
        ]);

        $version1 = Version::query()
            ->where('versionable_type', 'comment')
            ->where('versionable_id', $comment->id)
            ->where('version_number', 1)
            ->firstOrFail();

        $updateAction = new UpdateComment;

        expect(fn () => $updateAction->handle($intruder, $comment, [
            'body' => 'محاولة تعديل غير مصرح بها.',
        ]))->toThrow(AuthorizationException::class);

        $updatedByAuthor = $updateAction->handle($author, $comment, [
            'body' => 'Updated scholarly comment with primary source volume and page.',
        ]);

        expect($updatedByAuthor->body)->toBe('Updated scholarly comment with primary source volume and page.');
        expect($updatedByAuthor->author->id)->toBe($author->id);

        $version2 = Version::query()
            ->where('versionable_type', 'comment')
            ->where('versionable_id', $comment->id)
            ->where('version_number', 2)
            ->firstOrFail();

        expect($version2->base_version_id)->toBe($version1->id);
        expect($version2->status)->toBe(VersionStatus::Approved);
        expect($version2->submitted_by)->toBe($author->id);
        expect($version2->snapshot)->toBe([
            'body' => 'Updated scholarly comment with primary source volume and page.',
        ]);

        $moderatedComment = $updateAction->handle($reviewer, $comment, [
            'body' => 'Moderated body updated by reviewer.',
        ]);

        expect($moderatedComment->body)->toBe('Moderated body updated by reviewer.');
        expect($moderatedComment->author->id)->toBe($author->id);

        $version3 = Version::query()
            ->where('versionable_type', 'comment')
            ->where('versionable_id', $comment->id)
            ->where('version_number', 3)
            ->firstOrFail();

        expect($version3->base_version_id)->toBe($version2->id);
        expect($version3->submitted_by)->toBe($reviewer->id);
    });

    it('throws ModelNotFoundException when attempting to update an already soft-deleted comment', function (): void {
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $deletedComment = Comment::factory()->create([
            'user_id' => $author->id,
            'deleted_at' => now()->subMinutes(10),
        ]);

        expect(fn () => (new UpdateComment)->handle($author, $deletedComment, [
            'body' => 'Cannot update a trashed comment.',
        ]))->toThrow(ModelNotFoundException::class);
    });
});

describe('SoftDeleteComment action', function (): void {
    it('allows comment authors and comments.moderate actors to soft-delete comments while preserving version history and denying non-owners', function (): void {
        $question = Question::factory()->approved()->create();

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();

        $ownComment = (new CreateComment)->handle($author, $question, [
            'body' => 'تعليق سيحذفه كاتبه.',
        ]);
        $moderatedComment = (new CreateComment)->handle($author, $question, [
            'body' => 'تعليق سيحذفه المراجع.',
        ]);

        $deleteAction = new SoftDeleteComment;

        expect(fn () => $deleteAction->handle($intruder, $ownComment))
            ->toThrow(AuthorizationException::class);

        $deleteAction->handle($author, $ownComment);
        expect($ownComment->trashed())->toBeTrue();
        $this->assertSoftDeleted('comments', ['id' => $ownComment->id]);

        $deleteAction->handle($reviewer, $moderatedComment);
        expect($moderatedComment->trashed())->toBeTrue();
        $this->assertSoftDeleted('comments', ['id' => $moderatedComment->id]);

        expect(Version::query()->where('versionable_type', 'comment')->count())->toBe(2);

        expect(fn () => $deleteAction->handle($reviewer, $moderatedComment))
            ->toThrow(ModelNotFoundException::class);
    });
});
