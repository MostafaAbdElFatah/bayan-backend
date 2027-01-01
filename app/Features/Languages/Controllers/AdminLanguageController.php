<?php

declare(strict_types=1);

namespace App\Features\Languages\Controllers;

use App\Features\Languages\Actions\CreateLanguage;
use App\Features\Languages\Actions\DeleteLanguage;
use App\Features\Languages\Actions\SetDefaultLanguage;
use App\Features\Languages\Actions\UpdateLanguage;
use App\Features\Languages\Models\Language;
use App\Features\Languages\Requests\StoreLanguageRequest;
use App\Features\Languages\Requests\UpdateLanguageRequest;
use App\Features\Languages\Resources\AdminLanguageResource;
use App\Features\Users\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AdminLanguageController
{
    /**
     * List all configured platform languages (active and inactive) (`GET /api/v1/admin/languages`).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $actor */
        $actor = $request->user();
        Gate::forUser($actor)->authorize('manage', Language::class);

        $languages = Language::query()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        return AdminLanguageResource::collection($languages);
    }

    /**
     * Create a new platform language (`POST /api/v1/admin/languages`).
     */
    public function store(
        StoreLanguageRequest $request,
        CreateLanguage $createLanguage,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{code: string, name: string, direction: int|string, is_active?: bool, is_default?: bool} $validated */
        $validated = $request->validated();

        $language = $createLanguage->handle($actor, $validated);

        return (new AdminLanguageResource($language))
            ->response($request)
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Update an existing platform language (`PATCH /api/v1/admin/languages/{language}`).
     */
    public function update(
        UpdateLanguageRequest $request,
        Language $language,
        UpdateLanguage $updateLanguage,
    ): AdminLanguageResource {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{code?: string, name?: string, direction?: int|string, is_active?: bool, is_default?: bool} $validated */
        $validated = $request->validated();

        return new AdminLanguageResource(
            $updateLanguage->handle($actor, $language, $validated),
        );
    }

    /**
     * Designate a language as the sole active default language (`POST /api/v1/admin/languages/{language}/default`).
     */
    public function setDefault(
        Request $request,
        Language $language,
        SetDefaultLanguage $setDefaultLanguage,
    ): AdminLanguageResource {
        /** @var User $actor */
        $actor = $request->user();

        return new AdminLanguageResource(
            $setDefaultLanguage->handle($actor, $language),
        );
    }

    /**
     * Delete an unused non-default language (`DELETE /api/v1/admin/languages/{language}`).
     */
    public function destroy(
        Request $request,
        Language $language,
        DeleteLanguage $deleteLanguage,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $deleteLanguage->handle($actor, $language);

        return response()->noContent();
    }
}
