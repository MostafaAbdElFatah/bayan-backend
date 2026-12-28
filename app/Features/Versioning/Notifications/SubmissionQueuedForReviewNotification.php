<?php

declare(strict_types=1);

namespace App\Features\Versioning\Notifications;

use App\Features\Users\Models\User;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SubmissionQueuedForReviewNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $versionableType,
        public readonly int $versionableId,
        public readonly int $versionNumber,
        public readonly string $submittedByName,
        public readonly ?int $versionId = null,
        public readonly ?string $summary = null,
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
        $parameters = [
            'type' => $label,
            'id' => (string) $this->versionableId,
            'version' => (string) $this->versionNumber,
            'author' => $this->submittedByName,
        ];

        $mail = (new MailMessage)
            ->subject($this->translate('common.notifications.queued_subject', $parameters))
            ->line($this->translate('common.notifications.queued_intro', $parameters));

        if ($this->summary !== null && $this->summary !== '') {
            $mail->line($this->summary);
        }

        return $mail->line($this->translate('common.notifications.queued_action_prompt'));
    }

    /**
     * Resolve a localized string message for mail rendering.
     *
     * @param  array<string, string>  $replace
     */
    private function translate(string $key, array $replace = []): string
    {
        $translated = __($key, $replace);

        return is_string($translated) ? $translated : $key;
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
     *     submitted_by: string,
     *     summary: string|null,
     * }
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'submission.queued_for_review',
            'version_id' => $this->versionId,
            'versionable_type' => $this->versionableType,
            'versionable_id' => $this->versionableId,
            'version_number' => $this->versionNumber,
            'submitted_by' => $this->submittedByName,
            'summary' => $this->summary,
        ];
    }

    /**
     * Resolve active users holding matching moderation permissions for the given versionable type.
     *
     * @return Collection<int, User>
     */
    public static function resolveRecipients(string $versionableType, ?int $excludeUserId = null): Collection
    {
        $permissionNames = self::moderationPermissionsFor($versionableType);

        /** @var list<string> $existingPermissions */
        $existingPermissions = Permission::query()
            ->whereIn('name', $permissionNames)
            ->where('guard_name', 'web')
            ->pluck('name')
            ->values()
            ->all();

        $hasSuperAdminRole = Role::query()
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', 'web')
            ->exists();

        if ($existingPermissions === [] && ! $hasSuperAdminRole) {
            return new Collection;
        }

        return User::query()
            ->where('is_active', true)
            ->when($excludeUserId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($excludeUserId))
            ->where(static function (Builder $query) use ($existingPermissions, $hasSuperAdminRole): void {
                if ($existingPermissions !== []) {
                    $query->where(static fn (Builder $permissionQuery): Builder => $permissionQuery->permission($existingPermissions));
                }

                if ($hasSuperAdminRole) {
                    $boolean = $existingPermissions !== [] ? 'or' : 'and';
                    $query->where(
                        static fn (Builder $roleQuery): Builder => $roleQuery->role(RoleName::SuperAdmin->value),
                        boolean: $boolean,
                    );
                }
            })
            ->get();
    }

    /**
     * Map a versionable morph alias to the moderation permissions authorized to review it.
     *
     * @return list<string>
     */
    public static function moderationPermissionsFor(string $versionableType): array
    {
        if (str_ends_with($versionableType, '_translation')) {
            return [
                PermissionName::VersionsReviewTranslations->value,
                PermissionName::TranslationsReview->value,
                PermissionName::VersionsReviewContent->value,
            ];
        }

        return match ($versionableType) {
            'question' => [
                PermissionName::QuestionsModerate->value,
                PermissionName::VersionsReviewContent->value,
            ],
            'answer' => [
                PermissionName::AnswersModerate->value,
                PermissionName::VersionsReviewContent->value,
            ],
            'comment' => [
                PermissionName::CommentsModerate->value,
                PermissionName::VersionsReviewContent->value,
            ],
            default => [
                PermissionName::VersionsReviewContent->value,
            ],
        };
    }
}
