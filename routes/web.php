<?php

declare(strict_types=1);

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
    Route::inertia('dashboard', 'dashboard/pages/index')->name('dashboard');
});

require __DIR__.'/settings.php';
