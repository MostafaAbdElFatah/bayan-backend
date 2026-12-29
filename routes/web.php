<?php

declare(strict_types=1);

use App\Features\Dbml\Controllers\DbmlStudioController;
use App\Features\Questions\Controllers\PublicQuestionController;
use App\Shared\Enums\RateLimiterType;
use Illuminate\Support\Facades\Route;

Route::middleware(RateLimiterType::PUBLIC_READ->middleware())->group(function (): void {
    Route::get('/', [PublicQuestionController::class, 'index'])->name('home');
    Route::get('/questions', [PublicQuestionController::class, 'index'])->name('questions.index');
    Route::get('/questions/{question}', [PublicQuestionController::class, 'show'])
        ->whereNumber('question')
        ->name('questions.show');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::get('/dbml', [DbmlStudioController::class, 'index'])->name('dbml.index');
    Route::post('/dbml/generate', [DbmlStudioController::class, 'generate'])
        ->middleware('throttle:20,1')
        ->name('dbml.generate');
});

require __DIR__.'/settings.php';
