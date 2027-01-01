<?php

declare(strict_types=1);

use App\Features\Answers\Controllers\ContributorAnswerController;
use App\Features\Auth\Controllers\RoleManagementController;
use App\Features\Categories\Controllers\TaxonomyManagementController;
use App\Features\Comments\Controllers\ContributorCommentController;
use App\Features\Dbml\Controllers\DbmlStudioController;
use App\Features\Dbml\Middleware\EnsureLocalDbmlEnvironment;
use App\Features\Questions\Controllers\ContributorQuestionController;
use App\Features\Questions\Controllers\PublicQuestionController;
use App\Features\Users\Controllers\UserManagementController;
use App\Features\Versioning\Controllers\ModerationStudioController;
use App\Features\Versioning\Controllers\MySubmissionsPageController;
use App\Features\Versioning\Controllers\VersionHistoryController;
use App\Shared\Enums\RateLimiterType;
use Illuminate\Support\Facades\Route;

Route::middleware(RateLimiterType::PUBLIC_READ->middleware())->group(function (): void {
    Route::get('/', [PublicQuestionController::class, 'index'])->name('home');
    Route::get('/questions', [PublicQuestionController::class, 'index'])->name('questions.index');
    Route::get('/questions/{question}', [PublicQuestionController::class, 'show'])
        ->whereNumber('question')
        ->name('questions.show');
    Route::get('/versions/{versionableType}/{versionableId}', [VersionHistoryController::class, 'show'])
        ->whereNumber('versionableId')
        ->name('versions.history');
});

Route::middleware([EnsureLocalDbmlEnvironment::class, 'auth', 'verified'])->group(function (): void {
    Route::get('/dbml', [DbmlStudioController::class, 'index'])->name('dbml.index');
    Route::post('/dbml/generate', [DbmlStudioController::class, 'generate'])
        ->middleware('throttle:20,1')
        ->name('dbml.generate');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::get('/my/submissions', [MySubmissionsPageController::class, 'index'])
        ->name('submissions.index');

    Route::prefix('/admin/moderation')
        ->name('admin.moderation.')
        ->group(function (): void {
            Route::get('/', [ModerationStudioController::class, 'index'])
                ->middleware('permission:versions.review.content|versions.review.translations|questions.moderate|answers.moderate')
                ->name('index');
            Route::get('/versions/{version}', [ModerationStudioController::class, 'show'])
                ->whereNumber('version')
                ->middleware('permission:versions.review.content|versions.review.translations')
                ->name('show');
        });

    Route::get('/admin/taxonomy', [TaxonomyManagementController::class, 'index'])
        ->middleware('permission:languages.manage|categories.manage|tags.manage|related-questions.manage')
        ->name('admin.taxonomy.index');
    Route::get('/admin/users', [UserManagementController::class, 'index'])
        ->middleware('permission:users.manage')
        ->name('admin.users.index');
    Route::get('/admin/roles', [RoleManagementController::class, 'index'])
        ->middleware('permission:roles.manage')
        ->name('admin.roles.index');

    Route::middleware(RateLimiterType::AUTHENTICATED_WRITE->middleware())->group(function (): void {
        Route::get('/questions/create', [ContributorQuestionController::class, 'create'])
            ->middleware('permission:questions.submit|questions.publish')
            ->name('questions.create');
        Route::post('/questions', [ContributorQuestionController::class, 'store'])
            ->middleware('permission:questions.submit|questions.publish')
            ->name('questions.store');
        Route::delete('/questions/{question}', [ContributorQuestionController::class, 'destroy'])
            ->whereNumber('question')
            ->middleware('permission:questions.submit|questions.moderate')
            ->name('questions.destroy');

        Route::post('/questions/{question}/answers', [ContributorAnswerController::class, 'store'])
            ->whereNumber('question')
            ->middleware('permission:answers.submit|answers.publish')
            ->name('questions.answers.store');
        Route::delete('/answers/{answer}', [ContributorAnswerController::class, 'destroy'])
            ->whereNumber('answer')
            ->middleware('permission:answers.submit|answers.moderate')
            ->name('answers.destroy');

        Route::post('/questions/{question}/comments', [ContributorCommentController::class, 'store'])
            ->whereNumber('question')
            ->middleware('permission:comments.create')
            ->name('questions.comments.store');
        Route::patch('/comments/{comment}', [ContributorCommentController::class, 'update'])
            ->whereNumber('comment')
            ->middleware('permission:comments.create|comments.moderate')
            ->name('comments.update');
        Route::delete('/comments/{comment}', [ContributorCommentController::class, 'destroy'])
            ->whereNumber('comment')
            ->middleware('permission:comments.create|comments.moderate')
            ->name('comments.destroy');

        Route::post('/versions', [VersionHistoryController::class, 'store'])
            ->middleware('permission:versions.propose|translations.submit')
            ->name('versions.store');

        Route::prefix('/admin/moderation/versions/{version}')
            ->whereNumber('version')
            ->name('admin.moderation.versions.')
            ->middleware('permission:versions.review.content|versions.review.translations')
            ->group(function (): void {
                Route::post('/approve', [ModerationStudioController::class, 'approve'])
                    ->name('approve');
                Route::post('/reject', [ModerationStudioController::class, 'reject'])
                    ->name('reject');
                Route::post('/merge-resolve', [ModerationStudioController::class, 'mergeResolve'])
                    ->name('merge-resolve');
                Route::post('/comments', [ModerationStudioController::class, 'storeComment'])
                    ->name('comments.store');
            });
    });
});

require __DIR__.'/settings.php';
