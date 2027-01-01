<?php

declare(strict_types=1);

namespace App\Features\Versioning\Actions;

use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\VersionAlreadyReviewedConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RejectVersion
{
    /**
     * Reject a pending `Version` proposal with a mandatory `rejection` or `change_request` comment (`FR-014`).
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws VersionAlreadyReviewedConflictException
     */
    public function handle(
        User $actor,
        Version $version,
        VersionCommentType $commentType,
        string $body,
    ): Version {
        $trimmedBody = trim($body);

        if (! in_array($commentType, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
            throw ValidationException::withMessages([
                'comment_type' => [__('validation.in', ['attribute' => __('validation.attributes.comment_type')])],
            ]);
        }

        if ($trimmedBody === '' || mb_strlen($trimmedBody) < 10) {
            throw ValidationException::withMessages([
                'body' => [__('validation.min.string', ['attribute' => __('validation.attributes.body'), 'min' => 10])],
            ]);
        }

        return DB::transaction(function () use ($actor, $version, $commentType, $trimmedBody): Version {
            $lockedVersion = Version::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($actor)->authorize('review', $lockedVersion);

            if ($lockedVersion->status !== VersionStatus::Pending) {
                throw new VersionAlreadyReviewedConflictException(
                    versionId: $lockedVersion->id,
                    currentStatus: $lockedVersion->status->wireValue(),
                );
            }

            $now = now();

            $lockedVersion->update([
                'status' => VersionStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $this->markInitialPendingTranslationRejectedIfApplicable($lockedVersion, $actor, $now);

            VersionComment::query()->create([
                'version_id' => $lockedVersion->id,
                'user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => $trimmedBody,
            ]);

            $submitter = User::query()->find($lockedVersion->submitted_by);

            if ($submitter instanceof User && $submitter->isActive()) {
                $submitter->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedVersion->versionable_type,
                    versionableId: $lockedVersion->versionable_id,
                    versionNumber: $lockedVersion->version_number,
                    decision: VersionStatus::Rejected,
                    reviewerName: $actor->name,
                    versionId: $lockedVersion->id,
                    commentType: $commentType,
                    commentBody: $trimmedBody,
                ));
            }

            $version->setRawAttributes($lockedVersion->getAttributes(), true);

            return $lockedVersion->load(['submitter:id,name', 'reviewer:id,name', 'comments.author:id,name']);
        });
    }

    private function markInitialPendingTranslationRejectedIfApplicable(
        Version $lockedVersion,
        User $reviewer,
        CarbonInterface $reviewedAt,
    ): void {
        if (
            $lockedVersion->version_number !== 1
            || $lockedVersion->base_version_id !== null
            || ! VersionSnapshotSchema::isTranslationType($lockedVersion->versionable_type)
        ) {
            return;
        }

        $translationModelClass = VersionSnapshotSchema::modelClassFor($lockedVersion->versionable_type);
        $translation = $translationModelClass::query()
            ->whereKey($lockedVersion->versionable_id)
            ->lockForUpdate()
            ->first();

        if (
            $translation instanceof Model
            && $translation->getAttribute('status') === ContentStatus::Pending
        ) {
            $translation->update([
                'status' => ContentStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $reviewedAt,
            ]);
        }
    }
}
