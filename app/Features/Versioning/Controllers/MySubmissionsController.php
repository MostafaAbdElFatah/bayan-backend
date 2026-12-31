<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Users\Models\User;
use App\Features\Versioning\Services\ContributorSubmissionsService;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MySubmissionsController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly ContributorSubmissionsService $submissionsService,
    ) {}

    /**
     * List the authenticated contributor's own questions, answers, and version proposals with reviewer feedback.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        return response()->json([
            'data' => $this->submissionsService->forUser($actor, $activeLanguageId),
        ]);
    }
}
