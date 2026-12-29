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
use App\Features\Questions\DTOs\SearchFilterData;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Questions\Services\PublishedQuestionDetailService;
use App\Features\Questions\Services\SearchKnowledgeBaseService;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use App\Shared\Localization\AvailableLanguageProvider;
use App\Shared\Middleware\HandleInertiaRequests;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Support\Header;

afterEach(function (): void {
    DB::disableQueryLog();
});

it('serves subsequent question category tree and tag filter reads from cache with zero database queries', function (): void {
    $english = Language::factory()->english()->default()->create();

    $parentCategory = Category::factory()->forQuestions()->create(['slug' => 'aqeedah']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $parentCategory->id,
        'language_id' => $english->id,
        'name' => 'Aqeedah',
        'description' => 'Foundational creed inquiries.',
    ]);

    $childCategory = Category::factory()->forQuestions()->create([
        'parent_id' => $parentCategory->id,
        'slug' => 'divine-attributes',
    ]);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $childCategory->id,
        'language_id' => $english->id,
        'name' => 'Divine Attributes',
        'description' => 'Names and attributes.',
    ]);

    $unapprovedParent = Category::factory()->forQuestions()->create(['slug' => 'draft-parent']);
    CategoryTranslation::factory()->pending()->create([
        'category_id' => $unapprovedParent->id,
        'language_id' => $english->id,
        'name' => 'Draft Parent',
    ]);

    $orphanChildUnderDraftParent = Category::factory()->forQuestions()->create([
        'parent_id' => $unapprovedParent->id,
        'slug' => 'orphan-child',
    ]);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $orphanChildUnderDraftParent->id,
        'language_id' => $english->id,
        'name' => 'Orphan Child',
    ]);

    $answerCategory = Category::factory()->forAnswers()->create(['slug' => 'answer-only']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $answerCategory->id,
        'language_id' => $english->id,
        'name' => 'Answer Only',
    ]);

    $approvedTag = Tag::factory()->create(['slug' => 'causality']);
    TagTranslation::factory()->approved()->create([
        'tag_id' => $approvedTag->id,
        'language_id' => $english->id,
        'name' => 'Causality',
    ]);

    $pendingTag = Tag::factory()->create(['slug' => 'pending-tag']);
    TagTranslation::factory()->pending()->create([
        'tag_id' => $pendingTag->id,
        'language_id' => $english->id,
        'name' => 'Pending Tag',
    ]);

    $service = app(PublishedQuestionDetailService::class);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $firstCategoryTree = $service->getQuestionCategoryTree($english->id);
    $initialCategoryQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    $firstTags = $service->getTagFilterOptions($english->id);
    $initialTagQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    $cachedCategoryTree = $service->getQuestionCategoryTree($english->id);
    $cachedTags = $service->getTagFilterOptions($english->id);
    $cachedReadQueries = DB::getQueryLog();

    expect($initialCategoryQueries)->toBe(1)
        ->and($initialTagQueries)->toBe(1)
        ->and($cachedReadQueries)->toBe([])
        ->and($firstCategoryTree)->toBe([
            [
                'id' => $parentCategory->id,
                'slug' => 'aqeedah',
                'name' => 'Aqeedah',
                'description' => 'Foundational creed inquiries.',
                'children' => [
                    [
                        'id' => $childCategory->id,
                        'slug' => 'divine-attributes',
                        'name' => 'Divine Attributes',
                        'description' => 'Names and attributes.',
                    ],
                ],
            ],
        ])
        ->and($cachedCategoryTree)->toBe($firstCategoryTree)
        ->and($firstTags)->toBe([
            [
                'id' => $approvedTag->id,
                'slug' => 'causality',
                'name' => 'Causality',
            ],
        ])
        ->and($cachedTags)->toBe($firstTags);
});

it('caches empty taxonomy filter results without querying the database on subsequent reads', function (): void {
    $english = Language::factory()->english()->default()->create();
    $service = app(PublishedQuestionDetailService::class);

    $firstCategories = $service->getQuestionCategoryTree($english->id);
    $firstTags = $service->getTagFilterOptions($english->id);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $secondCategories = $service->getQuestionCategoryTree($english->id);
    $secondTags = $service->getTagFilterOptions($english->id);
    $nullLanguageCategories = $service->getQuestionCategoryTree(null);
    $nullLanguageTags = $service->getTagFilterOptions(null);

    expect($firstCategories)->toBe([])
        ->and($firstTags)->toBe([])
        ->and($secondCategories)->toBe([])
        ->and($secondTags)->toBe([])
        ->and($nullLanguageCategories)->toBe([])
        ->and($nullLanguageTags)->toBe([])
        ->and(DB::getQueryLog())->toBe([]);
});

it('invalidates only the modified language taxonomy cache on translation changes and clears all languages on parent changes', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();

    $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $category->id,
        'language_id' => $arabic->id,
        'name' => 'نظرية المعرفة',
        'description' => null,
    ]);
    $englishCategoryTranslation = CategoryTranslation::factory()->approved()->create([
        'category_id' => $category->id,
        'language_id' => $english->id,
        'name' => 'Epistemology',
        'description' => null,
    ]);

    $tag = Tag::factory()->create(['slug' => 'logic']);
    TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $arabic->id,
        'name' => 'المنطق',
    ]);
    $englishTagTranslation = TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $english->id,
        'name' => 'Logic',
    ]);

    $service = app(PublishedQuestionDetailService::class);
    $service->getQuestionCategoryTree($arabic->id);
    $service->getQuestionCategoryTree($english->id);
    $service->getTagFilterOptions($arabic->id);
    $service->getTagFilterOptions($english->id);

    $englishCategoryTranslation->update(['name' => 'Analytic Epistemology']);
    $englishTagTranslation->update(['name' => 'Formal Logic']);

    DB::enableQueryLog();
    DB::flushQueryLog();
    $arabicCategoriesAfterEnglishEdit = $service->getQuestionCategoryTree($arabic->id);
    $arabicTagsAfterEnglishEdit = $service->getTagFilterOptions($arabic->id);
    $arabicQueryLog = DB::getQueryLog();
    DB::disableQueryLog();

    $reloadedEnglishCategories = $service->getQuestionCategoryTree($english->id);
    $reloadedEnglishTags = $service->getTagFilterOptions($english->id);

    expect($arabicQueryLog)->toBe([])
        ->and($arabicCategoriesAfterEnglishEdit[0]['name'])->toBe('نظرية المعرفة')
        ->and($arabicTagsAfterEnglishEdit[0]['name'])->toBe('المنطق')
        ->and($reloadedEnglishCategories[0]['name'])->toBe('Analytic Epistemology')
        ->and($reloadedEnglishTags[0]['name'])->toBe('Formal Logic');

    $category->update(['slug' => 'analytic-epistemology']);
    $tag->update(['slug' => 'formal-logic']);

    expect($service->getQuestionCategoryTree($arabic->id)[0]['slug'])->toBe('analytic-epistemology')
        ->and($service->getQuestionCategoryTree($english->id)[0]['slug'])->toBe('analytic-epistemology')
        ->and($service->getTagFilterOptions($arabic->id)[0]['slug'])->toBe('formal-logic')
        ->and($service->getTagFilterOptions($english->id)[0]['slug'])->toBe('formal-logic');
});

it('preserves cached taxonomy filters without database reload when a transaction rolls back', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $category = Category::factory()->forQuestions()->create(['slug' => 'creed']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $category->id,
        'language_id' => $arabic->id,
        'name' => 'العقيدة',
    ]);
    $tag = Tag::factory()->create(['slug' => 'proofs']);
    TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $arabic->id,
        'name' => 'البراهين',
    ]);

    $service = app(PublishedQuestionDetailService::class);
    $service->getQuestionCategoryTree($arabic->id);
    $service->getTagFilterOptions($arabic->id);

    try {
        DB::transaction(function () use ($arabic): void {
            $rolledBackCategory = Category::factory()->forQuestions()->create(['slug' => 'rolled-back-cat']);
            CategoryTranslation::factory()->approved()->create([
                'category_id' => $rolledBackCategory->id,
                'language_id' => $arabic->id,
                'name' => 'تصنيف ملغى',
            ]);

            $rolledBackTag = Tag::factory()->create(['slug' => 'rolled-back-tag']);
            TagTranslation::factory()->approved()->create([
                'tag_id' => $rolledBackTag->id,
                'language_id' => $arabic->id,
                'name' => 'وسم ملغى',
            ]);

            throw new RuntimeException('Simulated transaction rollback.');
        });
    } catch (RuntimeException) {
        // Expected rollback path under test.
    }

    DB::enableQueryLog();
    DB::flushQueryLog();
    $cachedCategories = $service->getQuestionCategoryTree($arabic->id);
    $cachedTags = $service->getTagFilterOptions($arabic->id);

    expect(array_column($cachedCategories, 'slug'))->toBe(['creed'])
        ->and(array_column($cachedTags, 'slug'))->toBe(['proofs'])
        ->and(DB::getQueryLog())->toBe([]);
});

it('eliminates duplicate language table queries when loading fallback question details and search results', function (): void {
    $arabic = Language::factory()->arabic()->create();
    $english = Language::factory()->english()->create();

    $category = Category::factory()->forQuestions()->create(['slug' => 'creed']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $category->id,
        'language_id' => $arabic->id,
        'name' => 'العقيدة',
    ]);

    $tag = Tag::factory()->create(['slug' => 'necessity']);
    TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $arabic->id,
        'name' => 'واجب الوجود',
    ]);

    $question = Question::factory()->approved()->create();
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $question->id,
        'language_id' => $arabic->id,
        'title' => 'برهان الإمكان والوجوب',
        'body' => 'تفصيل البرهان.',
    ]);
    $question->categories()->attach($category->id);
    $question->tags()->attach($tag->id);

    $related = Question::factory()->approved()->create();
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $related->id,
        'language_id' => $arabic->id,
        'title' => 'سؤال مرتبط',
    ]);
    $question->relatedQuestions()->attach($related->id);

    $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
    AnswerTranslation::factory()->approved()->create([
        'answer_id' => $answer->id,
        'language_id' => $arabic->id,
        'short_answer' => 'ملخص.',
        'detailed_answer' => 'تفصيل.',
    ]);
    $step = ResponseMethodologyStep::factory()->create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Deductive,
        'step_order' => 1,
    ]);
    ResponseMethodologyStepTranslation::factory()->approved()->create([
        'step_id' => $step->id,
        'language_id' => $arabic->id,
        'name' => 'الاستنباط',
        'description' => 'خطوة الاستنباط.',
    ]);

    app(AvailableLanguageProvider::class)->getAvailableLanguages();
    $detailService = app(PublishedQuestionDetailService::class);
    $searchService = app(SearchKnowledgeBaseService::class);
    $freshQuestion = Question::query()->findOrFail($question->id);

    DB::enableQueryLog();
    DB::flushQueryLog();

    $displayed = $detailService->resolveDisplayableTranslation($freshQuestion, $english->id);

    if ($displayed !== null) {
        $detailService->loadCoreDetailRelations($freshQuestion, $displayed);
        $detailService->loadRelatedQuestions($freshQuestion, $displayed);
        $detailService->loadComments($freshQuestion);
    }

    $languageOptions = $detailService->getActiveLanguageOptions();
    $searchResults = $searchService->search(new SearchFilterData(
        q: 'الإمكان',
        languageId: $arabic->id,
        categorySlug: 'creed',
        tagSlug: 'necessity',
        sort: SearchFilterData::SORT_LATEST,
        perPage: 15,
    ));

    $executedSql = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    foreach ($executedSql as $sql) {
        expect($sql)->not->toContain('"languages"');
    }

    expect($displayed)->not->toBeNull()
        ->and($displayed?->language->code)->toBe('ar');

    expect($languageOptions)->toHaveCount(2);

    expect($searchResults->total())->toBe(1)
        ->and($searchResults->items()[0]->translations->first()?->language->code)->toBe('ar')
        ->and($searchResults->items()[0]->getAttribute('matched_vectors'))->toBe(['question']);
});

it('hydrates only the referenced language model once across detail relation loaders even when many active languages exist', function (): void {
    $arabic = Language::factory()->arabic()->create();
    Language::factory()->english()->create();

    foreach (['fr', 'de', 'es', 'tr', 'ur', 'id', 'ru', 'ja'] as $code) {
        Language::factory()->create([
            'code' => $code,
            'name' => strtoupper($code),
            'is_active' => true,
            'is_default' => false,
        ]);
    }

    $question = Question::factory()->approved()->create();
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $question->id,
        'language_id' => $arabic->id,
        'title' => 'سؤال عربي وحيد اللغة',
    ]);

    $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
    AnswerTranslation::factory()->approved()->create([
        'answer_id' => $answer->id,
        'language_id' => $arabic->id,
    ]);

    $related = Question::factory()->approved()->create();
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $related->id,
        'language_id' => $arabic->id,
    ]);
    $question->relatedQuestions()->attach($related->id);

    app(AvailableLanguageProvider::class)->getAvailableLanguages();
    $service = app(PublishedQuestionDetailService::class);
    $freshQuestion = Question::query()->findOrFail($question->id);

    $retrievedLanguageModels = 0;
    Event::listen('eloquent.retrieved: '.Language::class, static function () use (&$retrievedLanguageModels): void {
        $retrievedLanguageModels++;
    });

    $displayed = $service->resolveDisplayableTranslation($freshQuestion, $arabic->id);

    if ($displayed !== null) {
        $service->loadCoreDetailRelations($freshQuestion, $displayed);
        $service->loadRelatedQuestions($freshQuestion, $displayed);
    }

    expect($retrievedLanguageModels)->toBe(1);
    expect($displayed?->language->code)->toBe('ar');
});

it('skips core answer, taxonomy, and shared auth notification queries during Inertia deferred partial reloads on GET /questions/{question}', function (): void {
    config()->set('inertia.testing.ensure_pages_exist', false);
    $this->seed(RoleAndPermissionSeeder::class);

    $arabic = Language::factory()->arabic()->create();
    $viewer = User::factory()->create();
    $viewer->assignRole(RoleName::User->value);

    $category = Category::factory()->forQuestions()->create(['slug' => 'creed']);
    CategoryTranslation::factory()->approved()->create([
        'category_id' => $category->id,
        'language_id' => $arabic->id,
        'name' => 'العقيدة',
    ]);

    $tag = Tag::factory()->create(['slug' => 'causality']);
    TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $arabic->id,
        'name' => 'السببية',
    ]);

    $question = Question::factory()->approved()->create(['user_id' => $viewer->id]);
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $question->id,
        'language_id' => $arabic->id,
        'title' => 'سؤال منشور لاختبار التحميل المؤجل',
    ]);
    $question->categories()->attach($category->id);
    $question->tags()->attach($tag->id);

    $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
    AnswerTranslation::factory()->approved()->create([
        'answer_id' => $answer->id,
        'language_id' => $arabic->id,
    ]);
    $step = ResponseMethodologyStep::factory()->create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Analytical,
        'step_order' => 1,
    ]);
    ResponseMethodologyStepTranslation::factory()->approved()->create([
        'step_id' => $step->id,
        'language_id' => $arabic->id,
    ]);

    $related = Question::factory()->approved()->create();
    QuestionTranslation::factory()->approved()->create([
        'question_id' => $related->id,
        'language_id' => $arabic->id,
        'title' => 'سؤال مرتبط',
    ]);
    $question->relatedQuestions()->attach($related->id);

    app(AvailableLanguageProvider::class)->getAvailableLanguages();

    $inertiaVersion = (string) app(HandleInertiaRequests::class)->version(
        Request::create("/questions/{$question->id}", 'GET'),
    );

    DB::enableQueryLog();
    DB::flushQueryLog();

    $response = $this->actingAs($viewer)
        ->withHeaders([
            Header::INERTIA => 'true',
            Header::VERSION => $inertiaVersion,
            Header::PARTIAL_COMPONENT => 'questions/show',
            Header::PARTIAL_ONLY => 'relatedQuestions,comments',
        ])
        ->get("/questions/{$question->id}?lang=ar");

    $executedSql = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    $response->assertOk()
        ->assertJsonPath('props.relatedQuestions.0.id', $related->id)
        ->assertJsonPath('props.comments', [])
        ->assertJsonMissingPath('props.question')
        ->assertJsonMissingPath('props.answers')
        ->assertJsonMissingPath('props.fallbackNotice')
        ->assertJsonMissingPath('props.auth');

    foreach ($executedSql as $sql) {
        expect($sql)->not->toContain('"categories"')
            ->and($sql)->not->toContain('"category_translations"')
            ->and($sql)->not->toContain('"tags"')
            ->and($sql)->not->toContain('"tag_translations"')
            ->and($sql)->not->toContain('"answers"')
            ->and($sql)->not->toContain('"answer_translations"')
            ->and($sql)->not->toContain('"response_methodology_steps"')
            ->and($sql)->not->toContain('"notifications"');
    }
});
