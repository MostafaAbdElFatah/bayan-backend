<?php

declare(strict_types=1);

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Auth\Controllers\SecurityController;
use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Languages\Exceptions\DefaultLanguageProtectedException;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Users\Controllers\ProfileController;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\StaleBaseVersionConflictException;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\VersionStatus;
use App\Shared\Localization\TranslationService;
use App\Shared\Middleware\EnsureUserIsActive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

it('resolves existing English and Arabic translation keys via container dependency resolution', function (): void {
    $translator = app(TranslationService::class);

    app()->setLocale('en');
    $englishInactive = $translator->translate('auth.account_inactive');
    $englishSaved = $translator->translate('common.saved');

    app()->setLocale('ar');
    $arabicInactive = $translator->translate('auth.account_inactive');
    $arabicSaved = $translator->translate('common.saved');

    expect($englishInactive)->toBe('Your account is deactivated.');
    expect($englishSaved)->toBe('Changes saved successfully.');
    expect($arabicInactive)->toBe('حسابك غير نشط حالياً.');
    expect($arabicSaved)->toBe('تم حفظ التغييرات بنجاح.');
});

it('interpolates replacement parameters across active locales', function (): void {
    $translator = app(TranslationService::class);
    $parameters = [
        'type' => 'question',
        'id' => '42',
        'version' => '3',
    ];

    app()->setLocale('en');
    $englishSubject = $translator->translate('common.notifications.queued_subject', $parameters);
    $englishThrottle = $translator->translate('auth.throttle', ['seconds' => 45]);

    app()->setLocale('ar');
    $arabicSubject = $translator->translate('common.notifications.queued_subject', $parameters);
    $arabicThrottle = $translator->translate('auth.throttle', ['seconds' => 45]);

    expect($englishSubject)->toBe('Pending review: question #42 (v3)');
    expect($englishThrottle)->toBe('Too many login attempts. Please try again in 45 seconds.');
    expect($arabicSubject)->toBe('بانتظار المراجعة: question #42 (الإصدار 3)');
    expect($arabicThrottle)->toBe('عدد كبير جداً من محاولات تسجيل الدخول. يرجى المحاولة مرة أخرى بعد 45 ثانية.');
});

it('preserves Laravel fallback locale and missing key behavior', function (): void {
    config()->set('app.fallback_locale', 'en');
    app('translator')->setFallback('en');
    app('translator')->addLines(['common.english_only_test_line' => 'English fallback value.'], 'en');
    $translator = app(TranslationService::class);

    app()->setLocale('fr');
    $fallbackFromMissingLocale = $translator->translate('auth.account_inactive');

    app()->setLocale('ar');
    $fallbackFromMissingArabicKey = $translator->translate('common.english_only_test_line');
    $completelyMissingKey = $translator->translate('nonexistent.domain.missing_key');

    expect($fallbackFromMissingLocale)->toBe('Your account is deactivated.');
    expect($fallbackFromMissingArabicKey)->toBe('English fallback value.');
    expect($completelyMissingKey)->toBe('nonexistent.domain.missing_key');
});

it('always returns the original key as a string when a key points to a nested translation array', function (): void {
    app()->setLocale('en');
    $translator = app(TranslationService::class);

    $notificationsGroupResult = $translator->translate('common.notifications');
    $validationAttributesResult = $translator->translate('validation.attributes');

    expect($notificationsGroupResult)->toBe('common.notifications');
    expect($validationAttributesResult)->toBe('validation.attributes');
});

it('injects TranslationService from the service container into EnsureUserIsActive middleware', function (): void {
    Route::middleware(['api', 'auth'])->get(
        '/api/v1/_test-translation-service-middleware',
        static fn () => response()->json(['ok' => true]),
    );
    Language::factory()->english()->create();
    $inactiveUser = User::factory()->inactive()->create();
    $customTranslator = new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[custom:{$key}]";
        }
    };
    app()->instance(TranslationService::class, $customTranslator);

    $response = $this->actingAs($inactiveUser)
        ->getJson('/api/v1/_test-translation-service-middleware');

    $response->assertForbidden()
        ->assertExactJson([
            'message' => '[custom:auth.account_inactive]',
            'code' => 'ACCOUNT_INACTIVE',
        ]);
});

it('injects TranslationService from the service container into ProfileController', function (): void {
    Language::factory()->english()->create();
    $user = User::factory()->create();
    $customTranslator = new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[toast:{$key}]";
        }
    };
    app()->instance(TranslationService::class, $customTranslator);

    $response = $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Updated Researcher',
            'email' => $user->email,
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.message', '[toast:users.profile_updated]');
});

it('injects TranslationService from the service container into SecurityController', function (): void {
    Language::factory()->english()->create();
    $user = User::factory()->create();
    $customTranslator = new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[toast:{$key}]";
        }
    };
    app()->instance(TranslationService::class, $customTranslator);

    $response = $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

    $response->assertRedirect(route('security.edit'))
        ->assertInertiaFlash('toast.message', '[toast:auth.password_updated]');
});

it('supports constructor dependency injection on queued moderation notifications', function (): void {
    $recipient = User::factory()->make();
    $customTranslator = new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            $pairs = [];

            foreach ($replace as $placeholder => $value) {
                $pairs[] = "{$placeholder}={$value}";
            }

            $suffix = $pairs === [] ? '' : '|'.implode(',', $pairs);

            return "[mail:{$key}{$suffix}]";
        }
    };

    $queuedNotification = new SubmissionQueuedForReviewNotification(
        versionableType: 'question_translation',
        versionableId: 10,
        versionNumber: 2,
        submittedByName: 'Reviewer A',
        summary: 'Summary note',
        translator: $customTranslator,
    );
    $reviewedWithTypedComment = new SubmissionReviewedNotification(
        versionableType: 'answer',
        versionableId: 7,
        versionNumber: 4,
        decision: VersionStatus::Approved,
        reviewerName: 'Lead Editor',
        commentType: VersionCommentType::ChangeRequest,
        commentBody: 'Verified references.',
        translator: $customTranslator,
    );
    $reviewedWithUntypedComment = new SubmissionReviewedNotification(
        versionableType: 'answer',
        versionableId: 7,
        versionNumber: 4,
        decision: VersionStatus::Rejected,
        reviewerName: 'Lead Editor',
        commentBody: 'General note.',
        translator: $customTranslator,
    );

    $queuedMail = $queuedNotification->toMail($recipient);
    $typedReviewedMail = $reviewedWithTypedComment->toMail($recipient);
    $untypedReviewedMail = $reviewedWithUntypedComment->toMail($recipient);

    expect($queuedMail->subject)->toBe('[mail:common.notifications.queued_subject|type=question translation,id=10,version=2,author=Reviewer A]');
    expect($queuedMail->introLines)->toBe([
        '[mail:common.notifications.queued_intro|type=question translation,id=10,version=2,author=Reviewer A]',
        'Summary note',
        '[mail:common.notifications.queued_action_prompt]',
    ]);
    expect($typedReviewedMail->subject)->toBe('[mail:common.notifications.reviewed_subject|decision=approved,type=answer,id=7,version=4,reviewer=Lead Editor]');
    expect($typedReviewedMail->introLines)->toBe([
        '[mail:common.notifications.reviewed_intro|decision=approved,type=answer,id=7,version=4,reviewer=Lead Editor]',
        '[mail:common.notifications.reviewer_note_typed|type=change request]',
        'Verified references.',
    ]);
    expect($untypedReviewedMail->introLines)->toContain('[mail:common.notifications.reviewer_note]');
});

it('supports constructor dependency injection and explicit message overrides on domain exceptions', function (
    Closure $factoryWithTranslator,
    Closure $factoryWithExplicitMessage,
    string $expectedTranslatedKey,
): void {
    $customTranslator = new class extends TranslationService
    {
        public int $calls = 0;

        public function translate(string $key, array $replace = []): string
        {
            $this->calls++;

            return "[exception:{$key}]";
        }
    };

    /** @var RuntimeException $translatedException */
    $translatedException = $factoryWithTranslator($customTranslator);
    /** @var RuntimeException $overriddenException */
    $overriddenException = $factoryWithExplicitMessage($customTranslator);

    expect($translatedException->getMessage())->toBe("[exception:{$expectedTranslatedKey}]");
    expect($overriddenException->getMessage())->toBe('Custom override message');
    expect($customTranslator->calls)->toBe(1);
})->with([
    'UnpublishableAnswerException' => [
        static fn (TranslationService $translator): RuntimeException => new UnpublishableAnswerException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new UnpublishableAnswerException(message: 'Custom override message', translator: $translator),
        UnpublishableAnswerException::TRANSLATION_KEY,
    ],
    'LastSuperAdminProtectedException' => [
        static fn (TranslationService $translator): RuntimeException => new LastSuperAdminProtectedException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new LastSuperAdminProtectedException(message: 'Custom override message', translator: $translator),
        LastSuperAdminProtectedException::TRANSLATION_KEY,
    ],
    'SystemRoleProtectedException' => [
        static fn (TranslationService $translator): RuntimeException => new SystemRoleProtectedException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new SystemRoleProtectedException(message: 'Custom override message', translator: $translator),
        SystemRoleProtectedException::TRANSLATION_KEY,
    ],
    'DefaultLanguageProtectedException' => [
        static fn (TranslationService $translator): RuntimeException => new DefaultLanguageProtectedException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new DefaultLanguageProtectedException(message: 'Custom override message', translator: $translator),
        DefaultLanguageProtectedException::TRANSLATION_KEY,
    ],
    'QuestionHasAnswersDeletionException' => [
        static fn (TranslationService $translator): RuntimeException => new QuestionHasAnswersDeletionException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new QuestionHasAnswersDeletionException(message: 'Custom override message', translator: $translator),
        QuestionHasAnswersDeletionException::TRANSLATION_KEY,
    ],
    'StaleBaseVersionConflictException' => [
        static fn (TranslationService $translator): RuntimeException => new StaleBaseVersionConflictException(translator: $translator),
        static fn (TranslationService $translator): RuntimeException => new StaleBaseVersionConflictException(message: 'Custom override message', translator: $translator),
        StaleBaseVersionConflictException::TRANSLATION_KEY,
    ],
]);

it('resolves EnsureUserIsActive, ProfileController, and SecurityController via both direct new injection and container resolution', function (): void {
    Language::factory()->english()->create();
    $inactiveUser = User::factory()->inactive()->create();

    $directMiddleware = new EnsureUserIsActive(new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[direct-new:{$key}]";
        }
    });
    $directProfileController = new ProfileController(new TranslationService);
    $directSecurityController = new SecurityController(new TranslationService);

    $directRequest = Request::create('/api/v1/check', 'GET');
    $directRequest->setUserResolver(static fn (): User => $inactiveUser);
    $directResponse = $directMiddleware->handle($directRequest, static fn () => response()->json(['ok' => true]));

    app()->bind(TranslationService::class, static fn (): TranslationService => new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[container-bound:{$key}]";
        }
    });

    $containerMiddleware = app()->make(EnsureUserIsActive::class);
    $containerProfileController = app()->make(ProfileController::class);
    $containerSecurityController = app()->make(SecurityController::class);
    $containerRequest = Request::create('/api/v1/check', 'GET');
    $containerRequest->setUserResolver(static fn (): User => $inactiveUser);
    $containerResponse = $containerMiddleware->handle($containerRequest, static fn () => response()->json(['ok' => true]));

    expect($directProfileController)->toBeInstanceOf(ProfileController::class);
    expect($directSecurityController)->toBeInstanceOf(SecurityController::class);
    expect($directResponse->getStatusCode())->toBe(Response::HTTP_FORBIDDEN);
    expect(json_decode((string) $directResponse->getContent(), true))->toBe([
        'message' => '[direct-new:auth.account_inactive]',
        'code' => 'ACCOUNT_INACTIVE',
    ]);
    expect($containerProfileController)->toBeInstanceOf(ProfileController::class);
    expect($containerSecurityController)->toBeInstanceOf(SecurityController::class);
    expect($containerResponse->getStatusCode())->toBe(Response::HTTP_FORBIDDEN);
    expect(json_decode((string) $containerResponse->getContent(), true))->toBe([
        'message' => '[container-bound:auth.account_inactive]',
        'code' => 'ACCOUNT_INACTIVE',
    ]);
});

it('instantiates queued notifications via default new, manual constructor DI, and Laravel container makeWith resolution', function (): void {
    app()->setLocale('en');
    $recipient = User::factory()->make();

    $defaultQueued = new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 5,
        versionNumber: 1,
        submittedByName: 'Author',
    );
    $defaultReviewed = new SubmissionReviewedNotification(
        versionableType: 'answer',
        versionableId: 9,
        versionNumber: 2,
        decision: VersionStatus::Approved,
        reviewerName: 'Reviewer',
    );

    app()->bind(TranslationService::class, static fn (): TranslationService => new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[container-notification:{$key}]";
        }
    });

    $containerQueued = app()->makeWith(SubmissionQueuedForReviewNotification::class, [
        'versionableType' => 'question',
        'versionableId' => 5,
        'versionNumber' => 1,
        'submittedByName' => 'Author',
    ]);
    $containerReviewed = app()->makeWith(SubmissionReviewedNotification::class, [
        'versionableType' => 'answer',
        'versionableId' => 9,
        'versionNumber' => 2,
        'decision' => VersionStatus::Approved,
        'reviewerName' => 'Reviewer',
    ]);

    expect($defaultQueued->toMail($recipient)->subject)->toBe('Pending review: question #5 (v1)');
    expect($defaultReviewed->toMail($recipient)->subject)->toBe('Submission approved: answer #9 (v2)');
    expect($containerQueued->toMail($recipient)->subject)->toBe('[container-notification:common.notifications.queued_subject]');
    expect($containerReviewed->toMail($recipient)->subject)->toBe('[container-notification:common.notifications.reviewed_subject]');
});

it('instantiates domain exceptions via default new, manual DI, and container resolution with and without bindings', function (
    string $exceptionClass,
    string $translationKey,
    string $expectedEnglishMessage,
): void {
    app()->setLocale('en');

    /** @var RuntimeException $defaultNewException */
    $defaultNewException = new $exceptionClass;
    /** @var RuntimeException $unboundContainerException */
    $unboundContainerException = app()->make($exceptionClass);

    $manualTranslator = new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[manual-new:{$key}]";
        }
    };
    /** @var RuntimeException $manualNewException */
    $manualNewException = new $exceptionClass(translator: $manualTranslator);

    app()->bind(TranslationService::class, static fn (): TranslationService => new class extends TranslationService
    {
        public function translate(string $key, array $replace = []): string
        {
            return "[bound-container:{$key}]";
        }
    });
    /** @var RuntimeException $boundContainerException */
    $boundContainerException = app()->make($exceptionClass);

    expect($defaultNewException->getMessage())->toBe($expectedEnglishMessage);
    expect($unboundContainerException->getMessage())->toBe($expectedEnglishMessage);
    expect($manualNewException->getMessage())->toBe("[manual-new:{$translationKey}]");
    expect($boundContainerException->getMessage())->toBe("[bound-container:{$translationKey}]");
})->with([
    'UnpublishableAnswerException' => [
        UnpublishableAnswerException::class,
        UnpublishableAnswerException::TRANSLATION_KEY,
        'This answer does not meet publication completeness requirements.',
    ],
    'LastSuperAdminProtectedException' => [
        LastSuperAdminProtectedException::class,
        LastSuperAdminProtectedException::TRANSLATION_KEY,
        'The last active super-admin cannot be deactivated, anonymized, or stripped of the super-admin role.',
    ],
    'SystemRoleProtectedException' => [
        SystemRoleProtectedException::class,
        SystemRoleProtectedException::TRANSLATION_KEY,
        'System roles cannot be renamed or deleted.',
    ],
    'DefaultLanguageProtectedException' => [
        DefaultLanguageProtectedException::class,
        DefaultLanguageProtectedException::TRANSLATION_KEY,
        'The default platform language cannot be deactivated or deleted.',
    ],
    'QuestionHasAnswersDeletionException' => [
        QuestionHasAnswersDeletionException::class,
        QuestionHasAnswersDeletionException::TRANSLATION_KEY,
        'Questions with existing answers cannot be deleted by their author.',
    ],
    'StaleBaseVersionConflictException' => [
        StaleBaseVersionConflictException::class,
        StaleBaseVersionConflictException::TRANSLATION_KEY,
        'The proposed version is based on an outdated approved version.',
    ],
]);
