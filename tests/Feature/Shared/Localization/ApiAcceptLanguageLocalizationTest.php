<?php

declare(strict_types=1);

use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\TextDirection;

describe('API Accept-Language locale resolution and request isolation', function (): void {
    it('resolves active API language and reading direction from Accept-Language including regional and quality-weighted tags', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $french = Language::factory()->create([
            'code' => 'fr',
            'name' => 'Français',
            'direction' => TextDirection::Ltr,
            'is_active' => true,
            'is_default' => false,
        ]);

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال عربي معتمد',
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Approved English Question',
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $french->id,
            'title' => 'Question française approuvée',
        ]);

        $englishResponse = $this->withHeader('Accept-Language', 'en-US,en;q=0.9,ar;q=0.7')
            ->getJson('/api/v1/questions');

        $englishResponse->assertOk()
            ->assertJsonPath('meta.active_language.code', 'en')
            ->assertJsonPath('meta.active_language.direction', 'ltr')
            ->assertJsonPath('data.0.translation.title', 'Approved English Question');

        $weightedFrenchResponse = $this->withHeader('Accept-Language', 'zz-UNKNOWN;q=0.95, fr-CA;q=0.85, en;q=0.6')
            ->getJson('/api/v1/questions');

        $weightedFrenchResponse->assertOk()
            ->assertJsonPath('meta.active_language.code', 'fr')
            ->assertJsonPath('data.0.translation.title', 'Question française approuvée');
    });

    it('enforces deterministic precedence (?lang > X-Locale > Accept-Language) and ignores unsupported or inactive Accept-Language codes', function (): void {
        Language::factory()->arabic()->create();
        Language::factory()->english()->create();
        Language::factory()->inactive()->create([
            'code' => 'eo',
            'name' => 'Esperanto',
        ]);

        $queryOverridesHeader = $this->withHeaders([
            'X-Locale' => 'en',
            'Accept-Language' => 'en-US,en;q=0.9',
        ])->getJson('/api/v1/questions?lang=ar');

        $queryOverridesHeader->assertOk()
            ->assertJsonPath('meta.active_language.code', 'ar');

        $xLocaleOverridesAcceptLanguage = $this->withHeaders([
            'X-Locale' => 'ar',
            'Accept-Language' => 'en-US,en;q=0.9',
        ])->getJson('/api/v1/questions');

        $xLocaleOverridesAcceptLanguage->assertOk()
            ->assertJsonPath('meta.active_language.code', 'ar');

        $unsupportedFallbackResponse = $this->withHeader('Accept-Language', 'eo, xx-INVALID;q=0.8, *;q=0.5')
            ->getJson('/api/v1/questions');

        $unsupportedFallbackResponse->assertOk()
            ->assertJsonPath('meta.active_language.code', 'ar')
            ->assertJsonPath('meta.active_language.direction', 'rtl');
    });

    it('applies API Accept-Language per request without leaking state across sequential requests or localized backend error responses', function (): void {
        Language::factory()->arabic()->create();
        Language::factory()->english()->create();
        $inactiveUser = User::factory()->inactive()->create();

        $firstEnglishRequest = $this->withHeader('Accept-Language', 'en')
            ->getJson('/api/v1/questions');
        $firstEnglishRequest->assertOk()
            ->assertJsonPath('meta.active_language.code', 'en');

        // Subsequent request without headers must cleanly resolve platform default Arabic without leakage.
        $secondDefaultRequest = $this->flushHeaders()->getJson('/api/v1/questions');
        $secondDefaultRequest->assertOk()
            ->assertJsonPath('meta.active_language.code', 'ar');

        // Inactive user API error messages localize per request via Accept-Language while preserving error code.
        $arabicErrorResponse = $this->actingAs($inactiveUser)
            ->withHeader('Accept-Language', 'ar')
            ->getJson('/api/v1/questions');
        $arabicErrorResponse->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE')
            ->assertJsonPath('message', 'حسابك غير نشط حالياً.');

        $englishErrorResponse = $this->actingAs($inactiveUser)
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/v1/questions');
        $englishErrorResponse->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE')
            ->assertJsonPath('message', 'Your account is deactivated.');
    });

    it('reads unencrypted client locale cookies on web routes while keeping browser Accept-Language ignored on web visits', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        Language::factory()->arabic()->create();
        Language::factory()->english()->create();

        $browserDefaultWebVisit = $this->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get('/questions');
        $browserDefaultWebVisit->assertOk();
        expect(app()->getLocale())->toBe('ar');

        $cookieSelectedWebVisit = $this->withUnencryptedCookie('locale', 'en')
            ->get('/questions');
        $cookieSelectedWebVisit->assertOk();
        expect(app()->getLocale())->toBe('en');
    });
});
