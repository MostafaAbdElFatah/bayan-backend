<?php

declare(strict_types=1);

namespace App\Features\Versioning\Actions;

use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ProposeVersionEdit
{
    /**
     * Queue a non-destructive edit snapshot on an existing entity (`Version #2+`) or create a pending
     * new-language `*_translation` record with its initial `Version #1 (pending)` snapshot.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     * @throws ValidationException
     */
    public function handle(
        User $actor,
        VersionSnapshotSchema $schema,
        ?int $versionableId = null,
        ?int $baseVersionId = null,
        ?int $parentId = null,
    ): Version {
        $versionableType = $schema->versionableType;
        $isNewTranslation = $versionableId === null && $parentId !== null;

        Gate::forUser($actor)->authorize(
            'propose',
            [Version::class, $versionableType, $isNewTranslation],
        );

        if ($isNewTranslation) {
            return $this->createNewTranslationProposal($actor, $schema, $parentId);
        }

        if ($versionableId === null || $baseVersionId === null) {
            throw new InvalidArgumentException(
                'Existing-entity version proposals require both versionableId and baseVersionId.',
            );
        }

        return $this->createExistingEntityProposal($actor, $schema, $versionableId, $baseVersionId);
    }

    /**
     * Allocate the next sequential `version_number` under row locks without mutating the live target record.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    private function createExistingEntityProposal(
        User $actor,
        VersionSnapshotSchema $schema,
        int $versionableId,
        int $baseVersionId,
    ): Version {
        $versionableType = $schema->versionableType;
        $modelClass = VersionSnapshotSchema::modelClassFor($versionableType);

        return DB::transaction(function () use (
            $actor,
            $schema,
            $versionableType,
            $modelClass,
            $versionableId,
            $baseVersionId,
        ): Version {
            $lockedTarget = $modelClass::query()
                ->whereKey($versionableId)
                ->lockForUpdate()
                ->first();

            if (! $lockedTarget instanceof Model || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($lockedTarget)) {
                throw ValidationException::withMessages([
                    'versionable_id' => [__('validation.exists', ['attribute' => 'versionable id'])],
                ]);
            }

            Gate::forUser($actor)->authorize('propose', [Version::class, $lockedTarget, false]);

            if ($schema->isTranslation()) {
                $snapshotLanguageId = $schema->languageId();

                if ($snapshotLanguageId !== null && (int) $lockedTarget->getAttribute('language_id') !== $snapshotLanguageId) {
                    throw ValidationException::withMessages([
                        'snapshot.language_id' => [__('validation.in', ['attribute' => 'language'])],
                    ]);
                }
            }

            $baseVersion = Version::query()
                ->whereKey($baseVersionId)
                ->where('versionable_type', $versionableType)
                ->where('versionable_id', $versionableId)
                ->where('status', VersionStatus::Approved->value)
                ->lockForUpdate()
                ->first();

            if (! $baseVersion instanceof Version) {
                throw ValidationException::withMessages([
                    'base_version_id' => [__('validation.exists', ['attribute' => 'base version'])],
                ]);
            }

            $latestVersionNumber = Version::query()
                ->where('versionable_type', $versionableType)
                ->where('versionable_id', $versionableId)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->value('version_number');

            $nextVersionNumber = is_numeric($latestVersionNumber)
                ? ((int) $latestVersionNumber + 1)
                : 1;

            $snapshotPayload = $schema->toArray();

            $version = Version::query()->create([
                'versionable_type' => $versionableType,
                'versionable_id' => $versionableId,
                'version_number' => $nextVersionNumber,
                'base_version_id' => $baseVersion->id,
                'snapshot' => $snapshotPayload,
                'status' => VersionStatus::Pending,
                'submitted_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $this->notifyReviewers($actor, $version, $snapshotPayload);
            $version->setRelation('submitter', $actor);

            return $version;
        });
    }

    /**
     * Persist a pending `*_translation` row for an untranslated active language alongside `Version #1 (pending)`.
     *
     * @throws InvalidArgumentException
     * @throws ValidationException
     */
    private function createNewTranslationProposal(
        User $actor,
        VersionSnapshotSchema $schema,
        int $parentId,
    ): Version {
        $versionableType = $schema->versionableType;
        $parentDefinition = VersionSnapshotSchema::translationParentDefinition($versionableType);
        $languageId = $schema->languageId();

        if ($parentDefinition === null || $languageId === null) {
            throw new InvalidArgumentException(
                "Morph alias [{$versionableType}] does not support new-language translation proposals.",
            );
        }

        $parentModelClass = $parentDefinition['parent_model'];
        $parentForeignKey = $parentDefinition['foreign_key'];
        $translationModelClass = VersionSnapshotSchema::modelClassFor($versionableType);

        return DB::transaction(function () use (
            $actor,
            $schema,
            $versionableType,
            $parentModelClass,
            $parentForeignKey,
            $translationModelClass,
            $parentId,
            $languageId,
        ): Version {
            $lockedParent = $parentModelClass::query()
                ->whereKey($parentId)
                ->lockForUpdate()
                ->first();

            if (! $lockedParent instanceof Model || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($lockedParent)) {
                throw ValidationException::withMessages([
                    'parent_id' => [__('validation.exists', ['attribute' => 'parent id'])],
                ]);
            }

            /** @var Model|null $existingTranslation */
            $existingTranslation = $translationModelClass::query()
                ->where($parentForeignKey, $lockedParent->getKey())
                ->where('language_id', $languageId)
                ->lockForUpdate()
                ->first();

            if ($existingTranslation instanceof Model) {
                $existingTranslationId = (int) $existingTranslation->getKey();
                $hasApprovedPublication = $existingTranslation->getAttribute('status') === ContentStatus::Approved
                    || Version::query()
                        ->where('versionable_type', $versionableType)
                        ->where('versionable_id', $existingTranslationId)
                        ->where('status', VersionStatus::Approved->value)
                        ->lockForUpdate()
                        ->exists();

                if ($hasApprovedPublication) {
                    throw ValidationException::withMessages([
                        'snapshot.language_id' => [__('validation.unique', ['attribute' => 'language'])],
                    ]);
                }

                return $this->upsertUnapprovedTranslationProposal(
                    actor: $actor,
                    existingTranslation: $existingTranslation,
                    versionableType: $versionableType,
                    snapshotPayload: $schema->toArray(),
                );
            }

            $snapshotPayload = $schema->toArray();

            /** @var Model $translation */
            $translation = $translationModelClass::query()->create([
                $parentForeignKey => $lockedParent->getKey(),
                ...$snapshotPayload,
                'status' => ContentStatus::Pending,
                'translated_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $translationId = (int) $translation->getKey();

            $version = Version::query()->create([
                'versionable_type' => $versionableType,
                'versionable_id' => $translationId,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => $snapshotPayload,
                'status' => VersionStatus::Pending,
                'submitted_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);

            $this->notifyReviewers($actor, $version, $snapshotPayload);
            $version->setRelation('submitter', $actor);

            return $version;
        });
    }

    /**
     * Handle a duplicate pending/unapproved translation submission for an existing `(parent_id, language_id)` pair:
     * updates the submitter's own pending draft in place, or appends a sequential pending `Version` snapshot
     * for another contributor without creating duplicate `*_translation` rows (Edge Case 6, FR-011).
     *
     * @param  array<string, mixed>  $snapshotPayload
     */
    private function upsertUnapprovedTranslationProposal(
        User $actor,
        Model $existingTranslation,
        string $versionableType,
        array $snapshotPayload,
    ): Version {
        $translationId = (int) $existingTranslation->getKey();

        $ownPendingVersion = Version::query()
            ->where('versionable_type', $versionableType)
            ->where('versionable_id', $translationId)
            ->where('status', VersionStatus::Pending->value)
            ->where('submitted_by', $actor->id)
            ->orderByDesc('version_number')
            ->lockForUpdate()
            ->first();

        if ($ownPendingVersion instanceof Version) {
            if (
                (int) $existingTranslation->getAttribute('translated_by') === $actor->id
                && $existingTranslation->getAttribute('status') === ContentStatus::Pending
            ) {
                $existingTranslation->update($snapshotPayload);
            }

            $ownPendingVersion->update([
                'snapshot' => $snapshotPayload,
            ]);

            $this->notifyReviewers($actor, $ownPendingVersion, $snapshotPayload);
            $ownPendingVersion->setRelation('submitter', $actor);

            return $ownPendingVersion;
        }

        $latestVersionNumber = Version::query()
            ->where('versionable_type', $versionableType)
            ->where('versionable_id', $translationId)
            ->orderByDesc('version_number')
            ->lockForUpdate()
            ->value('version_number');

        $nextVersionNumber = is_numeric($latestVersionNumber)
            ? ((int) $latestVersionNumber + 1)
            : 1;

        if ($existingTranslation->getAttribute('status') === ContentStatus::Rejected) {
            $existingTranslation->update([
                ...$snapshotPayload,
                'status' => ContentStatus::Pending,
                'translated_by' => $actor->id,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ]);
        }

        $version = Version::query()->create([
            'versionable_type' => $versionableType,
            'versionable_id' => $translationId,
            'version_number' => $nextVersionNumber,
            'base_version_id' => null,
            'snapshot' => $snapshotPayload,
            'status' => VersionStatus::Pending,
            'submitted_by' => $actor->id,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);

        $this->notifyReviewers($actor, $version, $snapshotPayload);
        $version->setRelation('submitter', $actor);

        return $version;
    }

    /**
     * Dispatch queued `afterCommit` review notifications to active moderators matching the target scope.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function notifyReviewers(User $actor, Version $version, array $snapshot): void
    {
        $recipients = SubmissionQueuedForReviewNotification::resolveRecipients(
            $version->versionable_type,
            $actor->id,
        );

        if ($recipients->isEmpty()) {
            return;
        }

        Notification::send(
            $recipients,
            new SubmissionQueuedForReviewNotification(
                versionableType: $version->versionable_type,
                versionableId: $version->versionable_id,
                versionNumber: $version->version_number,
                submittedByName: $actor->name,
                versionId: $version->id,
                summary: $this->extractSnapshotSummary($snapshot),
            ),
        );
    }

    /**
     * Extract a short human-readable summary snippet from a normalized snapshot payload.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function extractSnapshotSummary(array $snapshot): ?string
    {
        foreach (['title', 'short_answer', 'name', 'body'] as $candidateKey) {
            $value = $snapshot[$candidateKey] ?? null;

            if (is_string($value) && $value !== '') {
                return mb_strlen($value) > 160
                    ? mb_substr($value, 0, 157).'...'
                    : $value;
            }
        }

        return null;
    }
}
