<?php

declare(strict_types=1);

namespace App\Features\Languages\Controllers;

use App\Features\Languages\Models\Language;
use App\Features\Languages\Resources\LanguageResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LanguageController
{
    /**
     * List all active platform languages with the default language first.
     */
    public function index(): AnonymousResourceCollection
    {
        $languages = Language::query()
            ->active()
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        return LanguageResource::collection($languages);
    }
}
