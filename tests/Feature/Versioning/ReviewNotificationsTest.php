<?php

declare(strict_types=1);

use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

describe('SubmissionQueuedForReviewNotification', function (): void {
    beforeEach(function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seed(RoleAndPermissionSeeder::class);
    });

    it('is queued after commit and delivers via database and mail channels', function (): void {
        $notification = new SubmissionQueuedForReviewNotification(
            versionableType: 'question_translation',
            versionableId: 42,
            versionNumber: 2,
            submittedByName: 'Contributor',
            versionId: 99,
            summary: 'Clarified citation wording.',
        );

        $recipient = User::factory()->reviewer()->create();

        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($notification->afterCommit)->toBeTrue()
            ->and($notification->via($recipient))->toBe(['database', 'mail'])
            ->and($notification->toArray($recipient))->toBe([
                'event' => 'submission.queued_for_review',
                'version_id' => 99,
                'versionable_type' => 'question_translation',
                'versionable_id' => 42,
                'version_number' => 2,
                'submitted_by' => 'Contributor',
                'summary' => 'Clarified citation wording.',
            ]);

        $mail = $notification->toMail($recipient);

        expect($mail->subject)->toContain('question translation #42 (v2)')
            ->and($mail->introLines)->toContain('Clarified citation wording.');
    });

    it('resolves only active users with matching moderation permissions and excludes submitter', function (): void {
        $submitter = User::factory()->reviewer()->create();
        $activeReviewer = User::factory()->reviewer()->create();
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();
        $activeTranslator = User::factory()->translator()->create();
        $inactiveTranslator = User::factory()->translator()->inactive()->create();
        $activeAdmin = User::factory()->admin()->create();
        $activeSuperAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        $translationRecipientIds = SubmissionQueuedForReviewNotification::resolveRecipients(
            'question_translation',
            $submitter->id,
        )->pluck('id')->all();

        expect($translationRecipientIds)
            ->toContain($activeReviewer->id, $activeTranslator->id, $activeAdmin->id, $activeSuperAdmin->id)
            ->not->toContain($submitter->id, $inactiveReviewer->id, $inactiveTranslator->id, $regularUser->id);

        $answerRecipientIds = SubmissionQueuedForReviewNotification::resolveRecipients(
            'answer',
            $submitter->id,
        )->pluck('id')->all();

        expect($answerRecipientIds)
            ->toContain($activeReviewer->id, $activeAdmin->id, $activeSuperAdmin->id)
            ->not->toContain($submitter->id, $activeTranslator->id, $inactiveReviewer->id, $regularUser->id);
    });

    it('persists notifications to the database table when sent via database channel', function (): void {
        $reviewer = User::factory()->reviewer()->create();

        $reviewer->notifyNow(new SubmissionQueuedForReviewNotification(
            versionableType: 'answer',
            versionableId: 7,
            versionNumber: 1,
            submittedByName: 'Author Name',
        ), ['database']);

        $stored = $reviewer->notifications()->first();

        expect($stored)->not->toBeNull()
            ->and($stored?->data['event'])->toBe('submission.queued_for_review')
            ->and($stored?->data['versionable_type'])->toBe('answer')
            ->and($stored?->data['versionable_id'])->toBe(7);
    });
});

describe('SubmissionReviewedNotification', function (): void {
    it('is queued after commit, includes optional comment details, and dispatches cleanly', function (): void {
        Notification::fake();

        $author = User::factory()->create();
        $notification = new SubmissionReviewedNotification(
            versionableType: 'answer_translation',
            versionableId: 12,
            versionNumber: 3,
            decision: VersionStatus::Rejected,
            reviewerName: 'Senior Reviewer',
            versionId: 55,
            commentType: VersionCommentType::ChangeRequest,
            commentBody: 'Please cite the primary source explicitly.',
        );

        expect($notification)->toBeInstanceOf(ShouldQueue::class)
            ->and($notification->afterCommit)->toBeTrue()
            ->and($notification->via($author))->toBe(['database', 'mail'])
            ->and($notification->toArray($author))->toBe([
                'event' => 'submission.reviewed',
                'version_id' => 55,
                'versionable_type' => 'answer_translation',
                'versionable_id' => 12,
                'version_number' => 3,
                'decision' => 'rejected',
                'reviewer' => 'Senior Reviewer',
                'comment_type' => 'change_request',
                'comment_body' => 'Please cite the primary source explicitly.',
            ]);

        $mail = $notification->toMail($author);

        expect($mail->subject)->toContain('Submission rejected')
            ->and($mail->introLines)->toContain('Please cite the primary source explicitly.');

        $author->notify($notification);

        Notification::assertSentTo($author, SubmissionReviewedNotification::class);
    });
});
