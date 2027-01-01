<?php

declare(strict_types=1);

namespace App\Features\Versioning\Resources;

use App\Features\Users\Models\User;
use App\Features\Versioning\DTOs\VersionDiffData;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class VersionDiffResource extends JsonResource
{
    public function __construct(
        VersionDiffData $resource,
        private readonly ?Version $versionModel = null,
    ) {
        parent::__construct($resource);
    }

    /**
     * Transform a `VersionDiffData` payload and attached editorial context for Editorial Diff Studio.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var VersionDiffData $diff */
        $diff = $this->resource;
        $version = $this->versionModel;

        $submitter = $version !== null && $version->relationLoaded('submitter')
            ? $version->getRelation('submitter')
            : null;
        $reviewer = $version !== null && $version->relationLoaded('reviewer')
            ? $version->getRelation('reviewer')
            : null;

        /** @var list<VersionComment> $comments */
        $comments = [];

        if ($version !== null && $version->relationLoaded('comments')) {
            /** @var EloquentCollection<int, VersionComment> $loadedComments */
            $loadedComments = $version->getRelation('comments');
            $comments = array_values($loadedComments->all());
        }

        return [
            'version_id' => $diff->versionId,
            'versionable_type' => $diff->versionableType,
            'versionable_id' => $diff->versionableId,
            'version_number' => $diff->versionNumber,
            'status' => $diff->status->wireValue(),
            'base_version_id' => $diff->baseVersionId,
            'base_version_number' => $diff->baseVersionNumber,
            'latest_approved_version_id' => $diff->latestApprovedVersionId,
            'latest_approved_version_number' => $diff->latestApprovedVersionNumber,
            'has_base_conflict' => $diff->hasBaseConflict,
            'is_target_deleted' => $diff->isTargetDeleted,
            'base_snapshot' => $diff->baseSnapshot,
            'proposed_snapshot' => $diff->proposedSnapshot,
            'latest_approved_snapshot' => $diff->latestApprovedSnapshot,
            'field_diffs' => $diff->fieldDiffs,
            'answer_publishability' => $diff->answerMissingRequirements !== null ? [
                'is_publishable' => $diff->answerMissingRequirements === [],
                'missing_requirements' => $diff->answerMissingRequirements,
            ] : null,
            'submitted_by' => $version?->submitted_by,
            'submitter' => $submitter instanceof User ? [
                'id' => $submitter->id,
                'name' => $submitter->name,
            ] : null,
            'reviewed_by' => $version?->reviewed_by,
            'reviewer' => $reviewer instanceof User ? [
                'id' => $reviewer->id,
                'name' => $reviewer->name,
            ] : null,
            'reviewed_at' => $version?->reviewed_at?->toIso8601ZuluString(),
            'created_at' => $version?->created_at->toIso8601ZuluString(),
            'comments' => VersionCommentResource::collection($comments)->resolve($request),
        ];
    }
}
