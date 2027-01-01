<?php

declare(strict_types=1);

use App\Features\Answers\Controllers\AnswerController;
use App\Features\Categories\Controllers\CategoryController;
use App\Features\Comments\Controllers\CommentController;
use App\Features\Languages\Controllers\LanguageController;
use App\Features\Questions\Controllers\QuestionController;
use App\Features\Questions\Controllers\SearchController;
use App\Features\Tags\Controllers\TagController;
use App\Features\Versioning\Controllers\InitialSubmissionModerationController;
use App\Features\Versioning\Controllers\MySubmissionsController;
use App\Features\Versioning\Controllers\VersionController;
use App\Features\Versioning\Controllers\VersionModerationController;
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
        Route::get('/versions/{versionableType}/{versionableId}', [VersionController::class, 'history'])
            ->whereNumber('versionableId')
            ->name('versions.history');
    });

Route::middleware(['auth:sanctum', 'verified', RateLimiterType::PUBLIC_READ->middleware()])
    ->name('api.v1.')
    ->group(function (): void {
        Route::get('/me/submissions', [MySubmissionsController::class, 'index'])
            ->name('me.submissions.index');

        Route::prefix('/admin/moderation')
            ->name('admin.moderation.')
            ->middleware('permission:versions.review.content|versions.review.translations')
            ->group(function (): void {
                Route::get('/versions', [VersionModerationController::class, 'index'])
                    ->name('versions.index');
                Route::get('/versions/{version}/compare', [VersionModerationController::class, 'compare'])
                    ->whereNumber('version')
                    ->name('versions.compare');
            });
    });

Route::middleware(['auth:sanctum', 'verified', RateLimiterType::AUTHENTICATED_WRITE->middleware()])
    ->name('api.v1.')
    ->group(function (): void {
        Route::post('/questions', [QuestionController::class, 'store'])
            ->middleware('permission:questions.submit|questions.publish')
            ->name('questions.store');
        Route::delete('/questions/{question}', [QuestionController::class, 'destroy'])
            ->whereNumber('question')
            ->middleware('permission:questions.submit|questions.moderate')
            ->name('questions.destroy');

        Route::post('/questions/{question}/answers', [AnswerController::class, 'store'])
            ->whereNumber('question')
            ->middleware('permission:answers.submit|answers.publish')
            ->name('questions.answers.store');
        Route::delete('/answers/{answer}', [AnswerController::class, 'destroy'])
            ->whereNumber('answer')
            ->middleware('permission:answers.submit|answers.moderate')
            ->name('answers.destroy');

        Route::post('/questions/{question}/comments', [CommentController::class, 'store'])
            ->whereNumber('question')
            ->middleware('permission:comments.create')
            ->name('questions.comments.store');
        Route::patch('/comments/{comment}', [CommentController::class, 'update'])
            ->whereNumber('comment')
            ->middleware('permission:comments.create|comments.moderate')
            ->name('comments.update');
        Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])
            ->whereNumber('comment')
            ->middleware('permission:comments.create|comments.moderate')
            ->name('comments.destroy');

        Route::post('/versions', [VersionController::class, 'store'])
            ->middleware('permission:versions.propose|translations.submit')
            ->name('versions.store');

        Route::prefix('/admin/moderation')
            ->name('admin.moderation.')
            ->group(function (): void {
                Route::post('/questions/{question}/approve', [InitialSubmissionModerationController::class, 'approveQuestion'])
                    ->whereNumber('question')
                    ->middleware('permission:questions.moderate')
                    ->name('questions.approve');
                Route::post('/questions/{question}/reject', [InitialSubmissionModerationController::class, 'rejectQuestion'])
                    ->whereNumber('question')
                    ->middleware('permission:questions.moderate')
                    ->name('questions.reject');
                Route::post('/answers/{answer}/approve', [InitialSubmissionModerationController::class, 'approveAnswer'])
                    ->whereNumber('answer')
                    ->middleware('permission:answers.moderate')
                    ->name('answers.approve');
                Route::post('/answers/{answer}/reject', [InitialSubmissionModerationController::class, 'rejectAnswer'])
                    ->whereNumber('answer')
                    ->middleware('permission:answers.moderate')
                    ->name('answers.reject');

                Route::middleware('permission:versions.review.content|versions.review.translations')
                    ->group(function (): void {
                        Route::post('/versions/{version}/approve', [VersionModerationController::class, 'approve'])
                            ->whereNumber('version')
                            ->name('versions.approve');
                        Route::post('/versions/{version}/reject', [VersionModerationController::class, 'reject'])
                            ->whereNumber('version')
                            ->name('versions.reject');
                        Route::post('/versions/{version}/merge-resolve', [VersionModerationController::class, 'mergeResolve'])
                            ->whereNumber('version')
                            ->name('versions.merge-resolve');
                        Route::post('/versions/{version}/comments', [VersionModerationController::class, 'storeComment'])
                            ->whereNumber('version')
                            ->name('versions.comments.store');
                    });
            });
    });
