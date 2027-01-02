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
use App\Features\Versioning\Resources\VersionDiffResource;
use App\Features\Versioning\Resources\VersionHistoryResource;
use App\Features\Versioning\Services\VersionDiffService;
use App\Features\Versioning\Services\VersionModerationQueueService;
use App\Shared\Localization\TranslationService;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ModerationStudioController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly VersionModerationQueueService $moderationQueueService,
        private readonly TranslationService $translator,
    ) {}

    /**
     * Render the permission-scoped Editorial Moderation Queue (`GET /admin/moderation`).
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);
        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));
        $statusFilter = is_string($request->query('status')) ? $request->query('status') : null;
        $typeFilter = is_string($request->query('versionable_type')) ? $request->query('versionable_type') : null;
        $rawLanguage = is_scalar($request->query('language')) ? trim((string) $request->query('language')) : null;
        $rawLanguageId = is_scalar($request->query('language_id')) ? trim((string) $request->query('language_id')) : null;
        $normalizedLanguageFilter = ($rawLanguage !== null && $rawLanguage !== '')
            ? $rawLanguage
            : (($rawLanguageId !== null && $rawLanguageId !== '') ? $rawLanguageId : null);
        $filterLanguageId = $this->moderationQueueService->resolveFilterLanguageId($rawLanguage, $rawLanguageId);

        $versions = $this->moderationQueueService->paginateScopedVersions(
            actor: $actor,
            perPage: $perPage,
            statusFilter: $statusFilter,
            versionableTypeFilter: $typeFilter,
            filterLanguageId: $filterLanguageId,
        );

        return Inertia::render('admin/moderation/index', [
            'versions' => VersionHistoryResource::collection($versions),
            'pendingQuestions' => $this->moderationQueueService->listPendingQuestions($actor, $activeLanguageId, $filterLanguageId),
            'pendingAnswers' => $this->moderationQueueService->listPendingAnswers($actor, $activeLanguageId, $filterLanguageId),
            'scope' => $this->moderationQueueService->resolveScope($actor),
            'availableTypes' => $this->moderationQueueService->allowedVersionableTypes($actor),
            'filters' => [
                'status' => $statusFilter ?? 'pending',
                'versionable_type' => $typeFilter,
                'language' => $normalizedLanguageFilter,
            ],
        ]);
    }

    /**
     * Render the Editorial Diff Studio for a specific `Version` (`GET /admin/moderation/versions/{version}`).
     */
    public function show(
        Request $request,
        Version $version,
        VersionDiffService $diffService,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('review', $version);

        $version->load(['submitter:id,name', 'reviewer:id,name', 'comments.author:id,name']);
        $diff = $diffService->compare($version);

        return Inertia::render('admin/moderation/show', [
            'diff' => (new VersionDiffResource($diff, $version))->resolve($request),
            'scope' => $this->moderationQueueService->resolveScope($actor),
        ]);
    }

    /**
     * Approve a pending `Version` from Editorial Diff Studio (`POST /admin/moderation/versions/{version}/approve`).
     */
    public function approve(
        Request $request,
        Version $version,
        ApproveVersion $approveVersion,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $approveVersion->handle($actor, $version);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('common.version_approved'),
        ]);

        return to_route('admin.moderation.show', ['version' => $version->id]);
    }

    /**
     * Reject a pending `Version` from Editorial Diff Studio (`POST /admin/moderation/versions/{version}/reject`).
     */
    public function reject(
        RejectVersionRequest $request,
        Version $version,
        RejectVersion $rejectVersion,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $rejectVersion->handle(
            actor: $actor,
            version: $version,
            commentType: $request->commentType(),
            body: $request->commentBody(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('common.version_rejected'),
        ]);

        return to_route('admin.moderation.show', ['version' => $version->id]);
    }

    /**
     * Manually merge-resolve a stale `Version` from Editorial Diff Studio (`POST /admin/moderation/versions/{version}/merge-resolve`).
     */
    public function mergeResolve(
        MergeResolveVersionRequest $request,
        Version $version,
        MergeResolveVersionConflict $mergeResolve,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $mergedVersion = $mergeResolve->handle(
            actor: $actor,
            staleProposal: $version,
            mergedSchema: $request->snapshotSchema($version->versionable_type),
            commentBody: $request->commentBody(),
            commentType: $request->commentType(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('common.version_merged'),
        ]);

        return to_route('admin.moderation.show', ['version' => $mergedVersion->id]);
    }

    /**
     * Record a typed `VersionComment` from Editorial Diff Studio (`POST /admin/moderation/versions/{version}/comments`).
     */
    public function storeComment(
        StoreVersionCommentRequest $request,
        Version $version,
        AddVersionComment $addVersionComment,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $addVersionComment->handle(
            actor: $actor,
            version: $version,
            commentType: $request->commentType(),
            body: $request->commentBody(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('common.version_comment_added'),
        ]);

        return to_route('admin.moderation.show', ['version' => $version->id]);
    }
}
