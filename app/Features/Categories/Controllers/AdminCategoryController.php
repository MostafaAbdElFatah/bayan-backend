<?php

declare(strict_types=1);

namespace App\Features\Categories\Controllers;

use App\Features\Categories\Actions\CreateCategory;
use App\Features\Categories\Actions\DeleteCategory;
use App\Features\Categories\Actions\UpdateCategory;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Requests\StoreCategoryRequest;
use App\Features\Categories\Requests\UpdateCategoryRequest;
use App\Features\Categories\Resources\AdminCategoryResource;
use App\Features\Users\Models\User;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdminCategoryController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
    ) {}

    /**
     * List hierarchical categories with all translations (`GET /api/v1/admin/categories`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('manage', Category::class);

        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        $categories = Category::query()
            ->whereNull('parent_id')
            ->with(['translations', 'children.translations', 'children.children.translations'])
            ->orderBy('type')
            ->orderBy('slug')
            ->get();

        return AdminCategoryResource::collectionForLanguage($categories, $activeLanguageId, true);
    }

    /**
     * Create a new category and record translation `Version #1` (`POST /api/v1/admin/categories`).
     */
    public function store(
        StoreCategoryRequest $request,
        CreateCategory $createCategory,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{slug: string, type: int|string, parent_id?: int|null, translations: array<int, array{language_id: int|string, name: string, description?: string|null}>} $validated */
        $validated = $request->validated();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        $category = $createCategory->handle($actor, $validated);

        return (new AdminCategoryResource($category))
            ->withActiveLanguage($activeLanguageId)
            ->withDefaultLanguageFallback(true)
            ->response($request)
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Update an existing category (`PATCH /api/v1/admin/categories/{category}`).
     */
    public function update(
        UpdateCategoryRequest $request,
        Category $category,
        UpdateCategory $updateCategory,
    ): AdminCategoryResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{slug?: string, type?: int|string, parent_id?: int|null, translations?: array<int, array{language_id: int|string, name: string, description?: string|null}>} $validated */
        $validated = $request->validated();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        $updated = $updateCategory->handle($actor, $category, $validated);

        return (new AdminCategoryResource($updated))
            ->withActiveLanguage($activeLanguageId)
            ->withDefaultLanguageFallback(true);
    }

    /**
     * Delete a leaf category (`DELETE /api/v1/admin/categories/{category}`).
     */
    public function destroy(
        Request $request,
        Category $category,
        DeleteCategory $deleteCategory,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $deleteCategory->handle($actor, $category);

        return response()->noContent();
    }
}
