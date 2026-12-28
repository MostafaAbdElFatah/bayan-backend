<?php

declare(strict_types=1);

use App\Features\Categories\Controllers\CategoryController;
use App\Features\Languages\Controllers\LanguageController;
use App\Features\Questions\Controllers\QuestionController;
use App\Features\Questions\Controllers\SearchController;
use App\Features\Tags\Controllers\TagController;
use App\Shared\Enums\RateLimiterType;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 Routes
|--------------------------------------------------------------------------
|
| Mounted under the `/api/v1` prefix with the `api` middleware group via
| `bootstrap/app.php`. Domain endpoints are registered per approved phase.
|
*/

Route::middleware(RateLimiterType::PUBLIC_READ->middleware())
    ->name('api.v1.')
    ->group(function (): void {
        Route::get('/languages', [LanguageController::class, 'index'])->name('languages.index');
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/tags', [TagController::class, 'index'])->name('tags.index');
        Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
        Route::get('/questions/{question}', [QuestionController::class, 'show'])
            ->whereNumber('question')
            ->name('questions.show');
        Route::get('/search', [SearchController::class, 'index'])->name('search.index');
    });
