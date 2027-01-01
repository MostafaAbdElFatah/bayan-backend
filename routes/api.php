<?php

declare(strict_types=1);

use App\Features\Answers\Controllers\AnswerController;
use App\Features\Auth\Controllers\AdminPermissionController;
use App\Features\Auth\Controllers\AdminRoleController;
use App\Features\Categories\Controllers\AdminCategoryController;
use App\Features\Categories\Controllers\CategoryController;
use App\Features\Comments\Controllers\CommentController;
use App\Features\Languages\Controllers\AdminLanguageController;
use App\Features\Languages\Controllers\LanguageController;
use App\Features\Questions\Controllers\AdminRelatedQuestionController;
use App\Features\Questions\Controllers\QuestionController;
use App\Features\Questions\Controllers\SearchController;
use App\Features\Tags\Controllers\AdminTagController;
use App\Features\Tags\Controllers\TagController;
use App\Features\Users\Controllers\AdminUserController;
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

        Route::prefix('/admin')
            ->name('admin.')
            ->group(function (): void {
                Route::get('/languages', [AdminLanguageController::class, 'index'])
                    ->middleware('permission:languages.manage')
                    ->name('languages.index');
                Route::get('/categories', [AdminCategoryController::class, 'index'])
                    ->middleware('permission:categories.manage')
                    ->name('categories.index');
                Route::get('/tags', [AdminTagController::class, 'index'])
                    ->middleware('permission:tags.manage')
                    ->name('tags.index');
                Route::get('/users', [AdminUserController::class, 'index'])
                    ->middleware('permission:users.manage')
                    ->name('users.index');
                Route::get('/permissions', [AdminPermissionController::class, 'index'])
                    ->middleware('permission:roles.manage')
                    ->name('permissions.index');
                Route::get('/roles', [AdminRoleController::class, 'index'])
                    ->middleware('permission:roles.manage')
                    ->name('roles.index');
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

        Route::prefix('/admin')
            ->name('admin.')
            ->group(function (): void {
                Route::middleware('permission:languages.manage')->group(function (): void {
                    Route::post('/languages', [AdminLanguageController::class, 'store'])
                        ->name('languages.store');
                    Route::patch('/languages/{language}', [AdminLanguageController::class, 'update'])
                        ->whereNumber('language')
                        ->name('languages.update');
                    Route::post('/languages/{language}/default', [AdminLanguageController::class, 'setDefault'])
                        ->whereNumber('language')
                        ->name('languages.default');
                    Route::delete('/languages/{language}', [AdminLanguageController::class, 'destroy'])
                        ->whereNumber('language')
                        ->name('languages.destroy');
                });

                Route::middleware('permission:categories.manage')->group(function (): void {
                    Route::post('/categories', [AdminCategoryController::class, 'store'])
                        ->name('categories.store');
                    Route::patch('/categories/{category}', [AdminCategoryController::class, 'update'])
                        ->whereNumber('category')
                        ->name('categories.update');
                    Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy'])
                        ->whereNumber('category')
                        ->name('categories.destroy');
                });

                Route::middleware('permission:tags.manage')->group(function (): void {
                    Route::post('/tags', [AdminTagController::class, 'store'])
                        ->name('tags.store');
                    Route::patch('/tags/{tag}', [AdminTagController::class, 'update'])
                        ->whereNumber('tag')
                        ->name('tags.update');
                    Route::delete('/tags/{tag}', [AdminTagController::class, 'destroy'])
                        ->whereNumber('tag')
                        ->name('tags.destroy');
                });

                Route::middleware('permission:related-questions.manage')->group(function (): void {
                    Route::post('/questions/{question}/related', [AdminRelatedQuestionController::class, 'store'])
                        ->whereNumber('question')
                        ->name('questions.related.store-body');
                    Route::post('/questions/{question}/related/{relatedQuestion}', [AdminRelatedQuestionController::class, 'store'])
                        ->whereNumber(['question', 'relatedQuestion'])
                        ->name('questions.related.store');
                    Route::delete('/questions/{question}/related/{relatedQuestion}', [AdminRelatedQuestionController::class, 'destroy'])
                        ->whereNumber(['question', 'relatedQuestion'])
                        ->name('questions.related.destroy');
                });

                Route::patch('/users/{user}', [AdminUserController::class, 'update'])
                    ->whereNumber('user')
                    ->middleware('permission:users.manage')
                    ->name('users.update');
                Route::put('/users/{user}/authorization', [AdminUserController::class, 'syncAuthorization'])
                    ->whereNumber('user')
                    ->middleware('permission:users.manage|roles.manage')
                    ->name('users.authorization.sync');

                Route::middleware('permission:roles.manage')->group(function (): void {
                    Route::post('/roles', [AdminRoleController::class, 'store'])
                        ->name('roles.store');
                    Route::patch('/roles/{role}', [AdminRoleController::class, 'update'])
                        ->whereNumber('role')
                        ->name('roles.update');
                    Route::delete('/roles/{role}', [AdminRoleController::class, 'destroy'])
                        ->whereNumber('role')
                        ->name('roles.destroy');
                });
            });
    });
