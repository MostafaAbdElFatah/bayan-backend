<?php

declare(strict_types=1);

namespace App\Features\Versioning\Resources;

use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin Version
 */
final class VersionHistoryResource extends JsonResource
{
    /**
     * Transform a `Version` revision record while redacting unapproved snapshots and private review comments (`FR-015`).
     *
     * @return array{
     *     id: int,
     *     versionable_type: string,
     *     versionable_id: int,
     *     version_number: int,
     *     base_version_id: int|null,
     *     status: string,
     *     snapshot: array<string, mixed>|null,
     *     submitted_by: int,
     *     submitter: array{id: int, name: string}|null,
     *     reviewed_by: int|null,
     *     reviewer: array{id: int, name: string}|null,
     *     reviewed_at: string|null,
     *     created_at: string,
     *     comments: list<array<string, mixed>>,
     * }
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $resolvedViewer = $viewer instanceof User ? $viewer : null;

        /** @var Version $version */
        $version = $this->resource;
        $canViewSnapshot = Gate::forUser($resolvedViewer)->allows('viewSnapshot', $version);
        $canViewPrivateFeedback = $this->canViewPrivateFeedback($resolvedViewer, $version);

        $submitter = $version->relationLoaded('submitter')
            ? $version->getRelation('submitter')
            : null;
        $reviewer = $version->relationLoaded('reviewer')
            ? $version->getRelation('reviewer')
            : null;

        $visibleComments = $this->resolveVisibleComments($version, $canViewSnapshot, $canViewPrivateFeedback);

        /** @var list<array<string, mixed>> $serializedComments */
        $serializedComments = VersionCommentResource::collection($visibleComments)->resolve($request);

        return [
            'id' => $this->id,
            'versionable_type' => $this->versionable_type,
            'versionable_id' => $this->versionable_id,
            'version_number' => $this->version_number,
            'base_version_id' => $this->base_version_id,
            'status' => $this->status->wireValue(),
            'snapshot' => $canViewSnapshot ? $this->snapshot : null,
            'submitted_by' => $this->submitted_by,
            'submitter' => $submitter instanceof User ? [
                'id' => $submitter->id,
                'name' => $submitter->name,
            ] : null,
            'reviewed_by' => $this->reviewed_by,
            'reviewer' => $reviewer instanceof User ? [
                'id' => $reviewer->id,
                'name' => $reviewer->name,
            ] : null,
            'reviewed_at' => $this->reviewed_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'comments' => $serializedComments,
        ];
    }

    private function canViewPrivateFeedback(?User $viewer, Version $version): bool
    {
        if ($viewer === null || ! $viewer->isActive()) {
            return false;
        }

        if ($version->submitted_by === $viewer->id) {
            return true;
        }

        return Gate::forUser($viewer)->allows('review', $version);
    }

    /**
     * @return list<VersionComment>
     */
    private function resolveVisibleComments(
        Version $version,
        bool $canViewSnapshot,
        bool $canViewPrivateFeedback,
    ): array {
        if (! $canViewSnapshot || ! $version->relationLoaded('comments')) {
            return [];
        }

        /** @var EloquentCollection<int, VersionComment> $loadedComments */
        $loadedComments = $version->getRelation('comments');

        if ($canViewPrivateFeedback) {
            return array_values($loadedComments->all());
        }

        if ($version->status !== VersionStatus::Approved) {
            return [];
        }

        $publicComments = [];

        foreach ($loadedComments as $comment) {
            if ($comment->comment_type === VersionCommentType::General) {
                $publicComments[] = $comment;
            }
        }

        return $publicComments;
    }
}
