<?php

declare(strict_types=1);

namespace App\Features\Versioning\Notifications;

use App\Features\Versioning\Enums\VersionCommentType;
use App\Shared\Enums\VersionStatus;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubmissionReviewedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $versionableType,
        public readonly int $versionableId,
        public readonly int $versionNumber,
        public readonly VersionStatus $decision,
        public readonly string $reviewerName,
        public readonly ?int $versionId = null,
        public readonly ?VersionCommentType $commentType = null,
        public readonly ?string $commentBody = null,
    ) {
        $this->afterCommit();
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Build the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $label = str_replace('_', ' ', $this->versionableType);
        $decisionLabel = $this->decision->value;

        $mail = (new MailMessage)
            ->subject("Submission {$decisionLabel}: {$label} #{$this->versionableId} (v{$this->versionNumber})")
            ->line("Your {$label} submission (v{$this->versionNumber}) was {$decisionLabel} by {$this->reviewerName}.");

        if ($this->commentBody !== null && $this->commentBody !== '') {
            $commentHeading = $this->commentType !== null
                ? 'Reviewer note ('.str_replace('_', ' ', $this->commentType->value).'):'
                : 'Reviewer note:';

            $mail->line($commentHeading)
                ->line($this->commentBody);
        }

        return $mail;
    }

    /**
     * Build the array representation for database storage.
     *
     * @return array{
     *     event: string,
     *     version_id: int|null,
     *     versionable_type: string,
     *     versionable_id: int,
     *     version_number: int,
     *     decision: string,
     *     reviewer: string,
     *     comment_type: string|null,
     *     comment_body: string|null,
     * }
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'submission.reviewed',
            'version_id' => $this->versionId,
            'versionable_type' => $this->versionableType,
            'versionable_id' => $this->versionableId,
            'version_number' => $this->versionNumber,
            'decision' => $this->decision->value,
            'reviewer' => $this->reviewerName,
            'comment_type' => $this->commentType?->value,
            'comment_body' => $this->commentBody,
        ];
    }
}
