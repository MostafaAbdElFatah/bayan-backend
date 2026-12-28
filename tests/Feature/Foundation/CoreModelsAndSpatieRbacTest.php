<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Categorizable;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Models\RelatedQuestion;
use App\Features\Tags\Models\QuestionTag;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Middleware\EnsureUserIsActive;
use App\Shared\Middleware\ResolveActiveLanguage;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\TaxonomySeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

describe('Foundational domain models, seeders, and Spatie RBAC', function (): void {
    beforeEach(function (): void {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    });

    it('wires all 18 domain models together using factories and seeders', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(LanguageSeeder::class);
        $this->seed(TaxonomySeeder::class);

        $author = User::factory()->create();
        $reviewer = User::factory()->reviewer()->create();
        $arabic = Language::query()->default()->firstOrFail();

        $questionCategory = Category::query()->where('slug', 'creed-and-faith')->firstOrFail();
        $answerCategory = Category::query()->where('slug', 'rational-arguments')->firstOrFail();
        $tag = Tag::query()->where('slug', 'causality')->firstOrFail();

        $question = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $otherQuestion = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $questionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $question->categories()->attach($questionCategory->id);
        $question->tags()->attach($tag->id);
        $question->relatedQuestions()->attach($otherQuestion->id);

        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $answer->categories()->attach($answerCategory->id);
        $answerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'step_order' => 1,
        ]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'translated_by' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'language_code' => $arabic->code,
        ]);
        $version = Version::factory()->forVersionable($questionTranslation)->approved()->create([
            'submitted_by' => $author->id,
            'reviewed_by' => $reviewer->id,
        ]);
        $versionComment = VersionComment::factory()->general()->create([
            'version_id' => $version->id,
            'user_id' => $reviewer->id,
        ]);

        expect(User::query()->count())->toBeGreaterThanOrEqual(2)
            ->and(Language::query()->count())->toBe(25)
            ->and(Category::query()->count())->toBe(5)
            ->and(CategoryTranslation::query()->count())->toBe(10)
            ->and(Categorizable::query()->count())->toBe(2)
            ->and(Tag::query()->count())->toBe(5)
            ->and(TagTranslation::query()->count())->toBe(10)
            ->and(QuestionTag::query()->count())->toBe(1)
            ->and(RelatedQuestion::query()->count())->toBe(1)
            ->and(Question::query()->count())->toBe(2)
            ->and(QuestionTranslation::query()->whereKey($questionTranslation->id)->exists())->toBeTrue()
            ->and(Answer::query()->count())->toBe(1)
            ->and(AnswerTranslation::query()->whereKey($answerTranslation->id)->exists())->toBeTrue()
            ->and(ResponseMethodologyStep::query()->count())->toBe(1)
            ->and(ResponseMethodologyStepTranslation::query()->whereKey($stepTranslation->id)->exists())->toBeTrue()
            ->and(Comment::query()->whereKey($comment->id)->exists())->toBeTrue()
            ->and(Version::query()->whereKey($version->id)->exists())->toBeTrue()
            ->and(VersionComment::query()->whereKey($versionComment->id)->exists())->toBeTrue();
    });

    it('enforces 5 seeded Spatie roles, 19 permissions, and active super-admin Gate::before bypass', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        expect(Role::query()->count())->toBe(5)
            ->and(Permission::query()->count())->toBe(19);

        Gate::define('foundation.restricted', static fn (User $user): bool => false);

        $superAdmin = User::factory()->superAdmin()->create();
        $inactiveSuperAdmin = User::factory()->superAdmin()->inactive()->create();
        $admin = User::factory()->admin()->create();
        $translator = User::factory()->translator()->create();
        $user = User::factory()->create();
        $user->assignRole(RoleName::User->value);

        expect(Gate::forUser($superAdmin)->allows('foundation.restricted'))->toBeTrue()
            ->and(Gate::forUser($inactiveSuperAdmin)->allows('foundation.restricted'))->toBeFalse()
            ->and(Gate::forUser($admin)->allows('foundation.restricted'))->toBeFalse()
            ->and($admin->hasPermissionTo(PermissionName::UsersManage->value))->toBeTrue()
            ->and($admin->hasPermissionTo(PermissionName::RolesManage->value))->toBeFalse()
            ->and($translator->hasPermissionTo(PermissionName::VersionsReviewTranslations->value))->toBeTrue()
            ->and($translator->hasPermissionTo(PermissionName::VersionsReviewContent->value))->toBeFalse()
            ->and($user->hasPermissionTo(PermissionName::QuestionsSubmit->value))->toBeTrue();
    });
});

describe('ResolveActiveLanguage middleware', function (): void {
    it('falls back gracefully when no active languages exist', function (): void {
        $middleware = app(ResolveActiveLanguage::class);
        $request = Request::create('/test-locale', 'GET');

        $response = $middleware->handle($request, static function (Request $req): Response {
            /** @var array{code: string, direction: string, is_default: bool} $active */
            $active = $req->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE);

            return response()->json([
                'active' => $active,
                'available' => $req->attributes->get(ResolveActiveLanguage::AVAILABLE_LANGUAGES_ATTRIBUTE),
                'app_locale' => app()->getLocale(),
            ]);
        });

        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        expect($payload['active']['code'])->toBe(strtolower((string) config('app.locale', 'en')))
            ->and($payload['available'])->toBe([])
            ->and($payload['app_locale'])->toBe($payload['active']['code']);
    });

    it('resolves default language, query switch, header switch, and ignores inactive languages', function (): void {
        $this->seed(LanguageSeeder::class);
        $seededActiveCount = Language::query()->active()->count();
        Language::factory()->inactive()->create(['code' => 'eo', 'name' => 'Esperanto']);

        $middleware = app(ResolveActiveLanguage::class);

        $defaultRequest = Request::create('/test-locale', 'GET');
        $middleware->handle($defaultRequest, static fn (): Response => response('ok'));
        expect($defaultRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['code'])->toBe('ar')
            ->and($defaultRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['direction'])->toBe('rtl')
            ->and($defaultRequest->attributes->get(ResolveActiveLanguage::AVAILABLE_LANGUAGES_ATTRIBUTE))->toHaveCount($seededActiveCount)
            ->and(app()->getLocale())->toBe('ar');

        $queryRequest = Request::create('/test-locale?lang=en', 'GET');
        $middleware->handle($queryRequest, static fn (): Response => response('ok'));
        expect($queryRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['code'])->toBe('en')
            ->and($queryRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['direction'])->toBe('ltr')
            ->and(app()->getLocale())->toBe('en');

        $headerRequest = Request::create('/test-locale', 'GET', server: ['HTTP_X_LOCALE' => 'en']);
        $middleware->handle($headerRequest, static fn (): Response => response('ok'));
        expect($headerRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['code'])->toBe('en');

        $inactiveRequest = Request::create('/test-locale?lang=eo', 'GET');
        $middleware->handle($inactiveRequest, static fn (): Response => response('ok'));
        expect($inactiveRequest->attributes->get(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE)['code'])->toBe('ar');
    });

    it('persists a valid query language switch into the session across web requests', function (): void {
        $this->seed(LanguageSeeder::class);
        $activeCount = Language::query()->active()->count();

        $this->get('/?lang=en')
            ->assertSessionHas(ResolveActiveLanguage::SESSION_KEY, 'en')
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale.active.code', 'en')
                ->where('locale.active.direction', 'ltr')
                ->has('locale.available', $activeCount)
                ->where('auth.user', null),
            );

        $this->get('/')
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale.active.code', 'en'),
            );
    });
});

describe('EnsureUserIsActive middleware and HandleInertiaRequests shared props', function (): void {
    it('blocks inactive users with 403 JSON on API routes and redirects on web routes', function (): void {
        Route::middleware(['api', EnsureUserIsActive::class])->get('/api/v1/_test-active-check', static fn () => response()->json(['ok' => true]));

        $inactive = User::factory()->inactive()->create();

        $this->actingAs($inactive)
            ->getJson('/api/v1/_test-active-check')
            ->assertForbidden()
            ->assertJson([
                'message' => 'Your account is deactivated.',
                'code' => 'ACCOUNT_INACTIVE',
            ]);

        $this->actingAs($inactive)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    });

    it('shares locale, roles, permissions, is_active, and unread notification count via Inertia', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(LanguageSeeder::class);

        $reviewer = User::factory()->reviewer()->create();
        $reviewer->notifyNow(new SubmissionQueuedForReviewNotification(
            versionableType: 'question',
            versionableId: 10,
            versionNumber: 1,
            submittedByName: 'Contributor',
        ), ['database']);

        $this->actingAs($reviewer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale.active.code', 'ar')
                ->where('locale.active.direction', 'rtl')
                ->has('locale.available', Language::query()->active()->count())
                ->where('auth.user.id', $reviewer->id)
                ->where('auth.user.is_active', true)
                ->where('auth.user.roles', [RoleName::Reviewer->value])
                ->where('auth.user.unread_notifications_count', 1)
                ->where('auth.user.permissions', fn ($permissions): bool => collect($permissions)->contains(PermissionName::AnswersModerate->value)
                    && collect($permissions)->contains(PermissionName::VersionsReviewContent->value)
                    && ! collect($permissions)->contains(PermissionName::RolesManage->value)),
            );
    });
});
