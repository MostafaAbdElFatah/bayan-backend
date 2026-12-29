<?php

declare(strict_types=1);

use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Auth\Exceptions\LastSuperAdminProtectedException;
use App\Features\Auth\Exceptions\SystemRoleProtectedException;
use App\Features\Languages\Exceptions\DefaultLanguageProtectedException;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Exceptions\QuestionHasAnswersDeletionException;
use App\Features\Users\Models\User;
use App\Features\Versioning\Exceptions\StaleBaseVersionConflictException;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

it('configures English as both the default and fallback application locale', function (): void {
    expect(config('app.locale'))->toBe('en')
        ->and(config('app.fallback_locale'))->toBe('en');
});

it('maintains identical domain files, translation keys, and placeholder tokens across English and Arabic', function (): void {
    $expectedFiles = [
        'answers.php',
        'auth.php',
        'comments.php',
        'common.php',
        'enums.php',
        'questions.php',
        'users.php',
        'validation.php',
    ];

    $enPath = lang_path('en');
    $arPath = lang_path('ar');

    $enFiles = array_values(array_filter(
        scandir($enPath) ?: [],
        static fn (string $file): bool => str_ends_with($file, '.php'),
    ));
    $arFiles = array_values(array_filter(
        scandir($arPath) ?: [],
        static fn (string $file): bool => str_ends_with($file, '.php'),
    ));

    sort($enFiles);
    sort($arFiles);

    expect($enFiles)->toBe($expectedFiles);
    expect($arFiles)->toBe($expectedFiles);

    foreach ($expectedFiles as $file) {
        /** @var array<string, mixed> $enTranslations */
        $enTranslations = require "{$enPath}/{$file}";
        /** @var array<string, mixed> $arTranslations */
        $arTranslations = require "{$arPath}/{$file}";

        $enDot = Arr::dot($enTranslations);
        $arDot = Arr::dot($arTranslations);

        $enKeys = array_keys($enDot);
        $arKeys = array_keys($arDot);

        sort($enKeys);
        sort($arKeys);

        expect($arKeys)->toBe($enKeys);

        foreach ($enDot as $key => $enValue) {
            if (! is_string($enValue)) {
                continue;
            }

            $arValue = $arDot[$key] ?? null;
            expect($arValue)->toBeString()->not->toBe('');

            preg_match_all('/(?<!:):([a-zA-Z_]+)/', $enValue, $enMatches);
            preg_match_all('/(?<!:):([a-zA-Z_]+)/', (string) $arValue, $arMatches);

            $enPlaceholders = $enMatches[1];
            $arPlaceholders = $arMatches[1];

            sort($enPlaceholders);
            sort($arPlaceholders);

            expect($arPlaceholders)->toBe($enPlaceholders);
        }
    }
});

it('resolves English translations across all domain language files', function (): void {
    app()->setLocale('en');

    expect(__('auth.account_inactive'))->toBe('Your account is deactivated.')
        ->and(__('auth.throttle', ['seconds' => 45]))->toBe('Too many login attempts. Please try again in 45 seconds.')
        ->and(__('users.profile_updated'))->toBe('Profile updated.')
        ->and(__('questions.created'))->toBe('Question submitted successfully.')
        ->and(__('answers.unpublishable'))->toBe('This answer does not meet publication completeness requirements.')
        ->and(__('comments.created'))->toBe('Comment added successfully.')
        ->and(__('common.saved'))->toBe('Changes saved successfully.')
        ->and(__('enums.methodology_type.descriptive'))->toBe('Descriptive')
        ->and(__('validation.required', ['attribute' => 'email']))->toBe('The email field is required.');
});

it('resolves Arabic translations across all domain language files', function (): void {
    app()->setLocale('ar');

    expect(__('auth.account_inactive'))->toBe('حسابك غير نشط حالياً.')
        ->and(__('auth.throttle', ['seconds' => 45]))->toBe('عدد كبير جداً من محاولات تسجيل الدخول. يرجى المحاولة مرة أخرى بعد 45 ثانية.')
        ->and(__('users.profile_updated'))->toBe('تم تحديث الملف الشخصي.')
        ->and(__('questions.created'))->toBe('تم إرسال السؤال بنجاح.')
        ->and(__('answers.unpublishable'))->toBe('هذه الإجابة لا تستوفي متطلبات الاكتمال اللازمة للنشر.')
        ->and(__('comments.created'))->toBe('تمت إضافة التعليق بنجاح.')
        ->and(__('common.saved'))->toBe('تم حفظ التغييرات بنجاح.')
        ->and(__('enums.methodology_type.descriptive'))->toBe('المنهج الوصفي')
        ->and(__('validation.required', ['attribute' => __('validation.attributes.email')]))->toBe('حقل البريد الإلكتروني مطلوب.');
});

it('falls back to English when the active locale lacks a translation file or key', function (): void {
    config()->set('app.fallback_locale', 'en');
    app('translator')->setFallback('en');
    app('translator')->addLines(['common.only_in_english_fallback' => 'Fallback message in English.'], 'en');

    app()->setLocale('fr');
    $untranslatedLocaleResult = __('auth.account_inactive');

    app()->setLocale('ar');
    $missingKeyInArabicResult = __('common.only_in_english_fallback');

    expect($untranslatedLocaleResult)->toBe('Your account is deactivated.');
    expect($missingKeyInArabicResult)->toBe('Fallback message in English.');
});

it('localizes domain exception messages in Arabic while keeping machine-readable error codes invariant', function (
    Closure $factory,
    string $expectedCode,
    string $expectedArabicMessage,
): void {
    app()->setLocale('ar');
    $apiRequest = Request::create('/api/v1/resource', 'POST');

    /** @var RuntimeException $exception */
    $exception = $factory();
    /** @var JsonResponse $response */
    $response = $exception->render($apiRequest);
    /** @var array{code: string, message: string} $payload */
    $payload = $response->getData(true);

    expect($payload['code'])->toBe($expectedCode);
    expect($payload['message'])->toBe($expectedArabicMessage);
})->with([
    'LastSuperAdminProtectedException' => [
        static fn (): RuntimeException => new LastSuperAdminProtectedException(userId: 1),
        'LAST_SUPER_ADMIN_PROTECTED',
        'لا يمكن تعطيل آخر مدير أعلى نشط أو إخفاء هويته أو سحب دور المدير الأعلى منه.',
    ],
    'SystemRoleProtectedException' => [
        static fn (): RuntimeException => new SystemRoleProtectedException(roleName: 'super-admin'),
        'SYSTEM_ROLE_PROTECTED',
        'لا يمكن إعادة تسمية أدوار النظام الأساسية أو حذفها.',
    ],
    'QuestionHasAnswersDeletionException' => [
        static fn (): RuntimeException => new QuestionHasAnswersDeletionException(questionId: 10),
        'QUESTION_HAS_ANSWERS',
        'لا يمكن لكاتب السؤال حذفه لوجود إجابات مرتبطة به.',
    ],
    'UnpublishableAnswerException' => [
        static fn (): RuntimeException => new UnpublishableAnswerException(missingRequirements: ['short_answer'], answerId: 3),
        'UNPUBLISHABLE_ANSWER',
        'هذه الإجابة لا تستوفي متطلبات الاكتمال اللازمة للنشر.',
    ],
    'DefaultLanguageProtectedException' => [
        static fn (): RuntimeException => new DefaultLanguageProtectedException(languageId: 1, languageCode: 'ar'),
        'DEFAULT_LANGUAGE_PROTECTED',
        'لا يمكن تعطيل اللغة الافتراضية للمنصة أو حذفها.',
    ],
    'StaleBaseVersionConflictException' => [
        static fn (): RuntimeException => new StaleBaseVersionConflictException(versionId: 5, baseVersionId: 1, latestApprovedVersionId: 2),
        'STALE_BASE_VERSION',
        'الإصدار المقترح مبني على نسخة معتمدة قديمة.',
    ],
]);

it('flashes a localized Arabic message when updating a user profile', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withHeaders(['X-Locale' => 'ar'])
        ->patch(route('profile.update'), [
            'name' => 'أحمد الباحث',
            'email' => $user->email,
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.message', 'تم تحديث الملف الشخصي.');
});

it('flashes a localized Arabic message when updating a user password', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withHeaders(['X-Locale' => 'ar'])
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-secure-password',
            'password_confirmation' => 'new-secure-password',
        ]);

    $response->assertRedirect(route('security.edit'))
        ->assertInertiaFlash('toast.message', 'تم تحديث كلمة المرور.');
});

it('returns localized Arabic validation messages and attribute labels on invalid profile input', function (): void {
    Language::factory()->arabic()->create();
    Language::factory()->english()->create();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->withHeaders(['X-Locale' => 'ar'])
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'name' => '',
            'email' => 'not-an-email',
        ]);

    $response->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors([
            'name' => 'حقل الاسم مطلوب.',
            'email' => 'يجب أن يكون حقل البريد الإلكتروني عنوان بريد إلكتروني صالحاً.',
        ]);
});

it('renders localized Arabic moderation notification emails when the active locale is Arabic', function (): void {
    app()->setLocale('ar');
    $recipient = User::factory()->make();
    $notification = new SubmissionQueuedForReviewNotification(
        versionableType: 'question',
        versionableId: 15,
        versionNumber: 2,
        submittedByName: 'الباحث محمد',
    );

    $mail = $notification->toMail($recipient);

    expect($mail->subject)->toBe('بانتظار المراجعة: question #15 (الإصدار 2)');
    expect($mail->introLines)->toContain(
        'مساهمة جديدة من نوع question (الإصدار 2) مقدمة من الباحث محمد بانتظار المراجعة.',
        'يرجى فتح قائمة المراجعة لفحص هذه المساهمة ومراجعتها.',
    );
});
