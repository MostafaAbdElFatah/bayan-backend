<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Users\Models\User;
use App\Features\Versioning\Actions\ProposeVersionEdit;
use App\Features\Versioning\Requests\StoreVersionProposalRequest;
use App\Features\Versioning\Resources\VersionHistoryResource;
use App\Features\Versioning\Services\VersionHistoryService;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;

class VersionController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
        private readonly VersionHistoryService $versionHistoryService,
    ) {}

    /**
     * Submit a non-destructive edit proposal or new-language translation proposal (`POST /api/v1/versions`).
     */
    public function store(
        StoreVersionProposalRequest $request,
        ProposeVersionEdit $proposeVersionEdit,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $version = $proposeVersionEdit->handle(
            actor: $actor,
            schema: $request->snapshotSchema(),
            versionableId: $request->versionableId(),
            baseVersionId: $request->baseVersionId(),
            parentId: $request->parentId(),
        );

        return (new VersionHistoryResource($version))
            ->response($request)
            ->setStatusCode(HttpResponse::HTTP_CREATED);
    }

    /**
     * List role- and ownership-scoped revision history for a versionable target (`GET /api/v1/versions/{type}/{id}`).
     */
    public function history(
        Request $request,
        string $versionableType,
        int $versionableId,
    ): AnonymousResourceCollection {
        $viewer = $request->user() ?? $request->user('sanctum');
        $resolvedViewer = $viewer instanceof User ? $viewer : null;
        $activeLanguage = $this->activeLanguageResolver->resolvePayload($request);

        $target = $this->versionHistoryService->resolveAuthorizedTarget(
            $resolvedViewer,
            $versionableType,
            $versionableId,
        );

        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));
        $versions = $this->versionHistoryService->paginateVisibleHistory($resolvedViewer, $target, $perPage);

        return VersionHistoryResource::collection($versions)
            ->additional([
                'meta' => [
                    'active_language' => $activeLanguage !== null ? [
                        'code' => $activeLanguage['code'],
                        'direction' => $activeLanguage['direction'],
                        'is_default' => $activeLanguage['is_default'],
                    ] : null,
                ],
            ]);
    }
}
