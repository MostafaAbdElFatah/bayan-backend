<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Users\Models\User;
use App\Features\Versioning\Actions\ProposeVersionEdit;
use App\Features\Versioning\Requests\StoreVersionProposalRequest;
use App\Features\Versioning\Resources\VersionHistoryResource;
use App\Features\Versioning\Services\VersionHistoryService;
use App\Shared\Localization\TranslationService;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VersionHistoryController
{
    public function __construct(
        private readonly PaginationResolver $paginationResolver,
        private readonly VersionHistoryService $versionHistoryService,
        private readonly TranslationService $translator,
    ) {}

    /**
     * Render the role- and ownership-scoped Inertia revision lineage timeline page (`GET /versions/{type}/{id}`).
     */
    public function show(
        Request $request,
        string $versionableType,
        int $versionableId,
    ): Response {
        $viewer = $request->user();
        $resolvedViewer = $viewer instanceof User ? $viewer : null;

        $target = $this->versionHistoryService->resolveAuthorizedTarget(
            $resolvedViewer,
            $versionableType,
            $versionableId,
        );

        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));
        $versions = $this->versionHistoryService->paginateVisibleHistory($resolvedViewer, $target, $perPage);

        return Inertia::render('versions/history', [
            'target' => $this->versionHistoryService->describeTarget($target),
            'versions' => VersionHistoryResource::collection($versions),
        ]);
    }

    /**
     * Submit a non-destructive edit proposal or new-language translation proposal over web/Inertia (`POST /versions`).
     */
    public function store(
        StoreVersionProposalRequest $request,
        ProposeVersionEdit $proposeVersionEdit,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $proposeVersionEdit->handle(
            actor: $actor,
            schema: $request->snapshotSchema(),
            versionableId: $request->versionableId(),
            baseVersionId: $request->baseVersionId(),
            parentId: $request->parentId(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $this->translator->translate('common.version_proposed'),
        ]);

        return back(fallback: route('submissions.index'));
    }
}
