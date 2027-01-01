<?php

declare(strict_types=1);

namespace App\Features\Versioning\Actions;

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Exceptions\StaleBaseVersionConflictException;
use App\Features\Versioning\Exceptions\TargetDeletedConflictException;
use App\Features\Versioning\Exceptions\VersionAlreadyReviewedConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Features\Versioning\Services\PromoteVersionSnapshotService;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ApproveVersion
{
    public function __construct(
        private readonly PromoteVersionSnapshotService $promoter = new PromoteVersionSnapshotService,
    ) {}

    /**
     * Atomically verify base-version freshness, target liveness, and Q5 answer completeness,
     * promote the snapshot onto the live model, record reviewer attribution, and notify the submitter.
     *
     * @throws AuthorizationException
     * @throws StaleBaseVersionConflictException
     * @throws TargetDeletedConflictException
     * @throws UnpublishableAnswerException
     * @throws VersionAlreadyReviewedConflictException
     */
    public function handle(User $actor, Version $version): Version
    {
        return DB::transaction(function () use ($actor, $version): Version {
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

            $lockedTarget = $this->promoter->lockLiveTarget(
                versionId: $lockedVersion->id,
                versionableType: $lockedVersion->versionable_type,
                versionableId: $lockedVersion->versionable_id,
            );

            $latestApprovedVersion = Version::query()
                ->where('versionable_type', $lockedVersion->versionable_type)
                ->where('versionable_id', $lockedVersion->versionable_id)
                ->where('status', VersionStatus::Approved->value)
                ->orderByDesc('version_number')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $hasStaleConflict = $lockedVersion->base_version_id === null
                ? ($latestApprovedVersion !== null)
                : ($latestApprovedVersion === null || $lockedVersion->base_version_id !== $latestApprovedVersion->id);

            if ($hasStaleConflict) {
                throw new StaleBaseVersionConflictException(
                    versionId: $lockedVersion->id,
                    baseVersionId: $lockedVersion->base_version_id,
                    latestApprovedVersionId: $latestApprovedVersion?->id,
                );
            }

            $schema = VersionSnapshotSchema::normalize(
                $lockedVersion->versionable_type,
                $lockedVersion->snapshot,
            );

            $now = now();
            $this->promoter->promote($lockedTarget, $schema, $actor, $now);

            $lockedVersion->update([
                'status' => VersionStatus::Approved,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $submitter = User::query()->find($lockedVersion->submitted_by);

            if ($submitter instanceof User && $submitter->isActive()) {
                $submitter->notify(new SubmissionReviewedNotification(
                    versionableType: $lockedVersion->versionable_type,
                    versionableId: $lockedVersion->versionable_id,
                    versionNumber: $lockedVersion->version_number,
                    decision: VersionStatus::Approved,
                    reviewerName: $actor->name,
                    versionId: $lockedVersion->id,
                ));
            }

            $version->setRawAttributes($lockedVersion->getAttributes(), true);

            return $lockedVersion->load(['submitter:id,name', 'reviewer:id,name', 'comments.author:id,name']);
        });
    }
}
