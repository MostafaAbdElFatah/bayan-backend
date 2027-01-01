<?php

declare(strict_types=1);

namespace App\Features\Versioning\Actions;

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\TargetDeletedConflictException;
use App\Features\Versioning\Exceptions\VersionAlreadyReviewedConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Features\Versioning\Services\PromoteVersionSnapshotService;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class MergeResolveVersionConflict
{
    public function __construct(
        private readonly PromoteVersionSnapshotService $promoter = new PromoteVersionSnapshotService,
    ) {}

    /**
     * Resolve a Q2 stale `base_version_id` conflict atomically inside one `DB::transaction`:
     * creates and promotes a new merged `Version` referencing the current latest approved version,
     * marks the stale proposal `rejected` with a mandatory explanatory `VersionComment`, and notifies its submitter.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     * @throws TargetDeletedConflictException
     * @throws UnpublishableAnswerException
     * @throws ValidationException
     * @throws VersionAlreadyReviewedConflictException
     */
    public function handle(
        User $actor,
        Version $staleProposal,
        VersionSnapshotSchema $mergedSchema,
        string $commentBody,
        VersionCommentType $commentType = VersionCommentType::ChangeRequest,
    ): Version {
        if ($mergedSchema->versionableType !== $staleProposal->versionable_type) {
            throw new InvalidArgumentException('Merged snapshot schema type must match the stale proposal versionable_type.');
        }

        $trimmedBody = trim($commentBody);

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

        return DB::transaction(function () use (
            $actor,
            $staleProposal,
            $mergedSchema,
            $commentType,
            $trimmedBody,
        ): Version {
            $lockedStaleVersion = Version::query()
                ->whereKey($staleProposal->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($actor)->authorize('review', $lockedStaleVersion);

            if ($lockedStaleVersion->status !== VersionStatus::Pending) {
                throw new VersionAlreadyReviewedConflictException(
                    versionId: $lockedStaleVersion->id,
                    currentStatus: $lockedStaleVersion->status->wireValue(),
                );
            }

            $lockedTarget = $this->promoter->lockLiveTarget(
                versionId: $lockedStaleVersion->id,
                versionableType: $lockedStaleVersion->versionable_type,
                versionableId: $lockedStaleVersion->versionable_id,
            );

            if ($mergedSchema->isTranslation()) {
                $snapshotLanguageId = $mergedSchema->languageId();

                if ($snapshotLanguageId !== null && (int) $lockedTarget->getAttribute('language_id') !== $snapshotLanguageId) {
                    throw ValidationException::withMessages([
                        'snapshot.language_id' => [__('validation.in', ['attribute' => 'language'])],
                    ]);
                }
            }

            $latestApprovedVersion = Version::query()
                ->where('versionable_type', $lockedStaleVersion->versionable_type)
                ->where('versionable_id', $lockedStaleVersion->versionable_id)
                ->where('status', VersionStatus::Approved->value)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (
                ! $latestApprovedVersion instanceof Version
                || $lockedStaleVersion->base_version_id === $latestApprovedVersion->id
            ) {
                throw ValidationException::withMessages([
                    'base_version_id' => [__('common.stale_base_version')],
                ]);
            }

            $highestVersionNumber = Version::query()
                ->where('versionable_type', $lockedStaleVersion->versionable_type)
                ->where('versionable_id', $lockedStaleVersion->versionable_id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->value('version_number');

            $nextVersionNumber = is_numeric($highestVersionNumber)
                ? ((int) $highestVersionNumber + 1)
                : 1;

            $now = now();
            $this->promoter->promote($lockedTarget, $mergedSchema, $actor, $now);

            $lockedStaleVersion->update([
                'status' => VersionStatus::Rejected,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            VersionComment::query()->create([
                'version_id' => $lockedStaleVersion->id,
                'user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => $trimmedBody,
            ]);

            $mergedVersion = Version::query()->create([
                'versionable_type' => $lockedStaleVersion->versionable_type,
                'versionable_id' => $lockedStaleVersion->versionable_id,
                'version_number' => $nextVersionNumber,
                'base_version_id' => $latestApprovedVersion->id,
                'snapshot' => $mergedSchema->toArray(),
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $submitter = User::query()->find($lockedStaleVersion->submitted_by);

            if ($submitter instanceof User && $submitter->isActive()) {
                $submitter->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedStaleVersion->versionable_type,
                    versionableId: $lockedStaleVersion->versionable_id,
                    versionNumber: $lockedStaleVersion->version_number,
                    decision: VersionStatus::Rejected,
                    reviewerName: $actor->name,
                    versionId: $lockedStaleVersion->id,
                    commentType: $commentType,
                    commentBody: $trimmedBody,
                ));
            }

            $staleProposal->setRawAttributes($lockedStaleVersion->getAttributes(), true);

            return $mergedVersion->load(['submitter:id,name', 'reviewer:id,name', 'comments.author:id,name']);
        });
    }
}
