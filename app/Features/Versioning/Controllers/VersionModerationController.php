<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Users\Models\User;
use App\Features\Versioning\Actions\AddVersionComment;
use App\Features\Versioning\Actions\ApproveVersion;
use App\Features\Versioning\Actions\MergeResolveVersionConflict;
use App\Features\Versioning\Actions\RejectVersion;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Requests\MergeResolveVersionRequest;
use App\Features\Versioning\Requests\RejectVersionRequest;
use App\Features\Versioning\Requests\StoreVersionCommentRequest;
use App\Features\Versioning\Resources\VersionCommentResource;
use App\Features\Versioning\Resources\VersionDiffResource;
use App\Features\Versioning\Resources\VersionHistoryResource;
use App\Features\Versioning\Services\VersionDiffService;
use App\Features\Versioning\Services\VersionModerationQueueService;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;

class VersionModerationController
{
    public function __construct(
        private readonly PaginationResolver $paginationResolver,
        private readonly VersionModerationQueueService $moderationQueueService,
    ) {}

    /**
     * List permission-scoped moderation queue `Version` records (`GET /api/v1/admin/moderation/versions`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('review', Version::class);

        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));
        $statusFilter = is_string($request->query('status')) ? $request->query('status') : null;
        $typeFilter = is_string($request->query('versionable_type')) ? $request->query('versionable_type') : null;
        $rawLanguage = is_scalar($request->query('language')) ? (string) $request->query('language') : null;
        $rawLanguageId = is_scalar($request->query('language_id')) ? (string) $request->query('language_id') : null;
        $filterLanguageId = $this->moderationQueueService->resolveFilterLanguageId($rawLanguage, $rawLanguageId);

        $versions = $this->moderationQueueService->paginateScopedVersions(
            actor: $actor,
            perPage: $perPage,
            statusFilter: $statusFilter,
            versionableTypeFilter: $typeFilter,
            filterLanguageId: $filterLanguageId,
        );

        return VersionHistoryResource::collection($versions);
    }

    /**
     * Compute field-level snapshot diff and Q2 base-version conflict metadata (`GET /api/v1/admin/moderation/versions/{version}/compare`).
     */
    public function compare(
        Request $request,
        Version $version,
        VersionDiffService $diffService,
    ): VersionDiffResource {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('review', $version);

        $version->loadMissing(['submitter:id,name', 'reviewer:id,name', 'comments.author:id,name']);

        return new VersionDiffResource($diffService->compare($version), $version);
    }

    /**
     * Atomically approve and promote a pending `Version` (`POST /api/v1/admin/moderation/versions/{version}/approve`).
     */
    public function approve(
        Request $request,
        Version $version,
        ApproveVersion $approveVersion,
    ): VersionHistoryResource {
        /** @var User $actor */
        $actor = $request->user();
        $approved = $approveVersion->handle($actor, $version);

        return new VersionHistoryResource($approved);
    }

    /**
     * Reject a pending `Version` with mandatory feedback (`POST /api/v1/admin/moderation/versions/{version}/reject`).
     */
    public function reject(
        RejectVersionRequest $request,
        Version $version,
        RejectVersion $rejectVersion,
    ): VersionHistoryResource {
        /** @var User $actor */
        $actor = $request->user();
        $rejected = $rejectVersion->handle(
            actor: $actor,
            version: $version,
            commentType: $request->commentType(),
            body: $request->commentBody(),
        );

        return new VersionHistoryResource($rejected);
    }

    /**
     * Resolve a Q2 stale base-version conflict manually (`POST /api/v1/admin/moderation/versions/{version}/merge-resolve`).
     */
    public function mergeResolve(
        MergeResolveVersionRequest $request,
        Version $version,
        MergeResolveVersionConflict $mergeResolve,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $mergedVersion = $mergeResolve->handle(
            actor: $actor,
            staleProposal: $version,
            mergedSchema: $request->snapshotSchema($version->versionable_type),
            commentBody: $request->commentBody(),
            commentType: $request->commentType(),
        );

        return (new VersionHistoryResource($mergedVersion))
            ->response($request)
            ->setStatusCode(HttpResponse::HTTP_CREATED);
    }

    /**
     * Add a typed editorial `VersionComment` (`POST /api/v1/admin/moderation/versions/{version}/comments`).
     */
    public function storeComment(
        StoreVersionCommentRequest $request,
        Version $version,
        AddVersionComment $addVersionComment,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $comment = $addVersionComment->handle(
            actor: $actor,
            version: $version,
            commentType: $request->commentType(),
            body: $request->commentBody(),
        );

        return (new VersionCommentResource($comment))
            ->response($request)
            ->setStatusCode(HttpResponse::HTTP_CREATED);
    }
}
