<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('BAYAN Headless Browser Critical End-to-End Flows', function (): void {
    it('renders RTL/LTR directionality, filters via live Inertia search, and switches dual-tier React answer tabs with zero JS errors', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        Language::factory()->english()->create();

        $scholar = User::factory()->reviewer()->create([
            'name' => 'Dr. Bayan Browser Scholar',
        ]);

        $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'name' => 'نظرية المعرفة',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        $targetQuestion = Question::factory()->approved()->create([
            'user_id' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'ما حقيقة البرهان العقلي على وجود الخالق؟',
            'body' => 'تحرير منهجي لقانون السببية وامتناع الترجيح بلا مرجح.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        $targetQuestion->categories()->attach($category->id);

        $otherQuestion = Question::factory()->approved()->create([
            'user_id' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $otherQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'ما ضابط التواتر في النقل التاريخي؟',
            'body' => 'دراسة في شروط الخبر المتواتر المفيد للعلم اليقيني.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        $answer = Answer::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'user_id' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'البرهان العقلي الموجز القطعي.',
            'detailed_answer' => 'التفصيل الاستدلالي الكامل المؤسس على بطلان التسلسل.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Deductive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'المقدمة الاستنباطية الأولى',
            'description' => 'كل حادث لا بد له من محدث بالضرورة العقلية.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        $page = $this->visit('/questions?lang=ar');

        $page->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.lang', 'ar')
            ->assertScript('document.documentElement.dir', 'rtl')
            ->assertSee('ما حقيقة البرهان العقلي على وجود الخالق؟')
            ->assertSee('ما ضابط التواتر في النقل التاريخي؟')
            ->fill('[data-test="questions-search-input"]', 'البرهان')
            ->submit()
            ->assertSee('ما حقيقة البرهان العقلي على وجود الخالق؟')
            ->assertDontSee('ما ضابط التواتر في النقل التاريخي؟')
            ->assertVisible('[data-test="clear-filters-link"]')
            ->click('ما حقيقة البرهان العقلي على وجود الخالق؟')
            ->assertSee('البرهان العقلي الموجز القطعي.')
            ->assertDontSee('التفصيل الاستدلالي الكامل المؤسس على بطلان التسلسل.')
            ->click("[data-test=\"answer-{$answer->id}-detailed-tab\"]")
            ->assertSee('التفصيل الاستدلالي الكامل المؤسس على بطلان التسلسل.')
            ->assertSee('المقدمة الاستنباطية الأولى')
            ->assertNoJavaScriptErrors();

        $englishFallbackPage = $this->visit("/questions/{$targetQuestion->id}?lang=en");

        $englishFallbackPage->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.lang', 'en')
            ->assertScript('document.documentElement.dir', 'ltr')
            ->assertSee('ما حقيقة البرهان العقلي على وجود الخالق؟')
            ->assertNoJavaScriptErrors();
    });

    it('allows an authenticated super-admin to create a custom role interactively in the 19-Permission Matrix UI', function (): void {
        Language::factory()->arabic()->default()->create();
        Language::factory()->english()->create();

        $superAdmin = User::factory()->superAdmin()->create([
            'email' => 'browser-root@bayan.test',
        ]);

        $this->actingAs($superAdmin);

        $page = $this->visit('/admin/roles?lang=en');

        $page->assertNoJavaScriptErrors()
            ->assertScript('document.documentElement.dir', 'ltr')
            ->assertVisible('[data-test="role-matrix-card-super-admin"]')
            ->assertVisible('[data-test="system-role-badge-super-admin"]')
            ->fill('#custom-role-name', 'senior-epistemology-editor')
            ->click('[data-test="create-custom-role-form"] button[type="submit"]')
            ->assertVisible('[data-test="role-matrix-card-senior-epistemology-editor"]')
            ->assertVisible('[data-test="custom-role-badge-senior-epistemology-editor"]')
            ->assertNoJavaScriptErrors();

        expect(Role::query()->where('name', 'senior-epistemology-editor')->exists())->toBeTrue();
    });
});
