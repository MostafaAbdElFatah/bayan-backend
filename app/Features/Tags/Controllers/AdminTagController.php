<?php

declare(strict_types=1);

namespace App\Features\Tags\Controllers;

use App\Features\Tags\Actions\CreateTag;
use App\Features\Tags\Actions\DeleteTag;
use App\Features\Tags\Actions\UpdateTag;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Requests\StoreTagRequest;
use App\Features\Tags\Requests\UpdateTagRequest;
use App\Features\Tags\Resources\AdminTagResource;
use App\Features\Users\Models\User;
use App\Shared\Services\ActiveLanguageResolver;
use App\Shared\Services\PaginationResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdminTagController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly PaginationResolver $paginationResolver,
    ) {}

    /**
     * List paginated tags with all translations (`GET /api/v1/admin/tags`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('manage', Tag::class);

        $activeLanguageId = $this->activeLanguageResolver->resolve($request);
        $perPage = $this->paginationResolver->resolvePerPage($request->query('per_page'));

        $tags = Tag::query()
            ->with('translations')
            ->orderBy('slug')
            ->paginate($perPage);

        return AdminTagResource::collectionForLanguage($tags, $activeLanguageId, true);
    }

    /**
     * Create a new tag and record translation `Version #1` (`POST /api/v1/admin/tags`).
     */
    public function store(
        StoreTagRequest $request,
        CreateTag $createTag,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{slug: string, translations: array<int, array{language_id: int|string, name: string}>} $validated */
        $validated = $request->validated();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        $tag = $createTag->handle($actor, $validated);

        return (new AdminTagResource($tag))
            ->withActiveLanguage($activeLanguageId)
            ->withDefaultLanguageFallback(true)
            ->response($request)
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Update an existing tag (`PATCH /api/v1/admin/tags/{tag}`).
     */
    public function update(
        UpdateTagRequest $request,
        Tag $tag,
        UpdateTag $updateTag,
    ): AdminTagResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{slug?: string, translations?: array<int, array{language_id: int|string, name: string}>} $validated */
        $validated = $request->validated();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        $updated = $updateTag->handle($actor, $tag, $validated);

        return (new AdminTagResource($updated))
            ->withActiveLanguage($activeLanguageId)
            ->withDefaultLanguageFallback(true);
    }

    /**
     * Delete a tag (`DELETE /api/v1/admin/tags/{tag}`).
     */
    public function destroy(
        Request $request,
        Tag $tag,
        DeleteTag $deleteTag,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $deleteTag->handle($actor, $tag);

        return response()->noContent();
    }
}
