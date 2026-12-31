<?php

declare(strict_types=1);

namespace App\Features\Versioning\Controllers;

use App\Features\Users\Models\User;
use App\Features\Versioning\Services\ContributorSubmissionsService;
use App\Shared\Services\ActiveLanguageResolver;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MySubmissionsPageController
{
    public function __construct(
        private readonly ActiveLanguageResolver $activeLanguageResolver,
        private readonly ContributorSubmissionsService $submissionsService,
    ) {}

    /**
     * Render the authenticated contributor's submission tracker page.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $activeLanguageId = $this->activeLanguageResolver->resolve($request);

        return Inertia::render('submissions/index', $this->submissionsService->forUser($actor, $activeLanguageId));
    }
}
