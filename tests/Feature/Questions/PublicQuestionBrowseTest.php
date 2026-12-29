<?php

declare(strict_types=1);

use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Public languages, categories, and tags discovery endpoints', function (): void {
    it('lists only active platform languages on GET /api/v1/languages', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        Language::factory()->inactive()->create([
            'code' => 'zz',
            'name' => 'Archived Locale',
        ]);

        $response = $this->getJson('/api/v1/languages');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment([
                'id' => $arabic->id,
                'code' => 'ar',
                'name' => 'العربية',
                'direction' => 'rtl',
                'is_default' => true,
            ])
            ->assertJsonFragment([
                'id' => $english->id,
                'code' => 'en',
                'name' => 'English',
                'direction' => 'ltr',
                'is_default' => false,
            ])
            ->assertJsonMissing(['code' => 'zz']);
    });

    it('returns a hierarchical category tree filtered by type and approved active-language translations on GET /api/v1/categories', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $parentCategory = Category::factory()->forQuestions()->create(['slug' => 'creed-and-faith']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $parentCategory->id,
            'language_id' => $english->id,
            'name' => 'Creed & Faith',
        ]);

        $childCategory = Category::factory()->forQuestions()->create([
            'parent_id' => $parentCategory->id,
            'slug' => 'existence-of-god',
        ]);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $childCategory->id,
            'language_id' => $english->id,
            'name' => 'Existence of God',
        ]);

        $unapprovedQuestionCategory = Category::factory()->forQuestions()->create(['slug' => 'pending-topic']);
        CategoryTranslation::factory()->pending()->create([
            'category_id' => $unapprovedQuestionCategory->id,
            'language_id' => $english->id,
            'name' => 'Pending Topic',
        ]);

        $answerCategory = Category::factory()->forAnswers()->create(['slug' => 'rational-arguments']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $answerCategory->id,
            'language_id' => $english->id,
            'name' => 'Rational Arguments',
        ]);

        $response = $this->getJson('/api/v1/categories?type=1&lang=en');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'creed-and-faith')
            ->assertJsonPath('data.0.name', 'Creed & Faith')
            ->assertJsonPath('data.0.children.0.slug', 'existence-of-god')
            ->assertJsonPath('data.0.children.0.name', 'Existence of God')
            ->assertJsonMissing(['slug' => 'pending-topic'])
            ->assertJsonMissing(['slug' => 'rational-arguments']);

        $this->getJson('/api/v1/categories?type=question&lang=en')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'creed-and-faith');

        $this->getJson('/api/v1/categories?type=invalid&lang=en')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    });

    it('lists paginated tags with approved translations in the active language and optional name filtering on GET /api/v1/tags', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $matchingTag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $matchingTag->id,
            'language_id' => $english->id,
            'name' => 'Causality',
        ]);

        $otherApprovedTag = Tag::factory()->create(['slug' => 'epistemology']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $otherApprovedTag->id,
            'language_id' => $english->id,
            'name' => 'Epistemology',
        ]);

        $pendingTag = Tag::factory()->create(['slug' => 'causal-draft']);
        TagTranslation::factory()->pending()->create([
            'tag_id' => $pendingTag->id,
            'language_id' => $english->id,
            'name' => 'Causal Draft',
        ]);

        $response = $this->getJson('/api/v1/tags?lang=en&q=Caus');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingTag->id)
            ->assertJsonPath('data.0.slug', 'causality')
            ->assertJsonPath('data.0.name', 'Causality')
            ->assertJsonMissing(['slug' => 'epistemology'])
            ->assertJsonMissing(['slug' => 'causal-draft']);
    });
});

describe('Public question listing, draft isolation, and taxonomy filtering', function (): void {
    it('returns only approved non-deleted questions with an approved translation in the active language on GET /api/v1/questions', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $author = User::factory()->create(['name' => 'Ahmad Al-Bayan']);

        $publishedEnglishQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $publishedEnglishQuestion->id,
            'language_id' => $english->id,
            'title' => 'How does causality prove a Necessary Being?',
        ]);

        // Approved in default Arabic only (no English translation): omitted from English listings per Clarification Q3.
        $arabicOnlyQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $arabicOnlyQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'كيف يثبت مبدأ السببية واجب الوجود؟',
        ]);

        // Approved question whose English translation is still pending review.
        $pendingTranslationQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $pendingTranslationQuestion->id,
            'language_id' => $arabic->id,
        ]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingTranslationQuestion->id,
            'language_id' => $english->id,
            'title' => 'Pending English Translation Draft',
        ]);

        // Approved question whose English translation was rejected.
        $rejectedTranslationQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->rejected()->create([
            'question_id' => $rejectedTranslationQuestion->id,
            'language_id' => $english->id,
            'title' => 'Rejected English Translation Draft',
        ]);

        // Pending and rejected parent questions, even if translation row is approved.
        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $english->id,
            'title' => 'Unmoderated Pending Question',
        ]);

        $rejectedQuestion = Question::factory()->rejected()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $rejectedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Rejected Parent Question',
        ]);

        // Soft-deleted approved question.
        $softDeletedQuestion = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'deleted_at' => CarbonImmutable::parse('2026-12-28 08:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $softDeletedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Soft Deleted Question',
        ]);

        $response = $this->getJson('/api/v1/questions?lang=en');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publishedEnglishQuestion->id)
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.author.id', $author->id)
            ->assertJsonPath('data.0.author.name', 'Ahmad Al-Bayan')
            ->assertJsonPath('data.0.translation.title', 'How does causality prove a Necessary Being?')
            ->assertJsonPath('data.0.translation.language.code', 'en')
            ->assertJsonPath('data.0.translation.language.direction', 'ltr')
            ->assertJsonPath('meta.active_language.code', 'en')
            ->assertJsonPath('meta.active_language.direction', 'ltr')
            ->assertJsonPath('meta.active_language.is_default', false);
    });

    it('filters published questions by category_slug and tag_slug and orders by latest or oldest', function (): void {
        $arabic = Language::factory()->arabic()->create();

        $aqeedahCategory = Category::factory()->forQuestions()->create(['slug' => 'aqeedah']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $aqeedahCategory->id,
            'language_id' => $arabic->id,
            'name' => 'العقيدة',
        ]);

        $historyCategory = Category::factory()->forQuestions()->create(['slug' => 'history']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $historyCategory->id,
            'language_id' => $arabic->id,
            'name' => 'التاريخ',
        ]);

        $revelationTag = Tag::factory()->create(['slug' => 'revelation']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $revelationTag->id,
            'language_id' => $arabic->id,
            'name' => 'الوحي',
        ]);

        $manuscriptsTag = Tag::factory()->create(['slug' => 'manuscripts']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $manuscriptsTag->id,
            'language_id' => $arabic->id,
            'name' => 'المخطوطات',
        ]);

        $olderAqeedahQuestion = Question::factory()->approved()->create([
            'created_at' => CarbonImmutable::parse('2026-12-01 10:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $olderAqeedahQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال العقيدة الأقدم',
        ]);
        $olderAqeedahQuestion->categories()->attach($aqeedahCategory->id);
        $olderAqeedahQuestion->tags()->attach($revelationTag->id);

        $newerAqeedahQuestion = Question::factory()->approved()->create([
            'created_at' => CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $newerAqeedahQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال العقيدة الأحدث',
        ]);
        $newerAqeedahQuestion->categories()->attach($aqeedahCategory->id);
        $newerAqeedahQuestion->tags()->attach($manuscriptsTag->id);

        $historyQuestion = Question::factory()->approved()->create([
            'created_at' => CarbonImmutable::parse('2026-12-20 10:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $historyQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال التاريخ',
        ]);
        $historyQuestion->categories()->attach($historyCategory->id);
        $historyQuestion->tags()->attach($manuscriptsTag->id);

        $latestByCategoryResponse = $this->getJson('/api/v1/questions?category_slug=aqeedah&sort=latest');

        $latestByCategoryResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newerAqeedahQuestion->id)
            ->assertJsonPath('data.1.id', $olderAqeedahQuestion->id);

        $oldestByCategoryResponse = $this->getJson('/api/v1/questions?category_slug=aqeedah&sort=oldest');

        $oldestByCategoryResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $olderAqeedahQuestion->id)
            ->assertJsonPath('data.1.id', $newerAqeedahQuestion->id);

        $combinedFilterResponse = $this->getJson('/api/v1/questions?category_slug=aqeedah&tag_slug=revelation');

        $combinedFilterResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $olderAqeedahQuestion->id);
    });

    it('paginates public questions and enforces the 50-item maximum per_page bound', function (): void {
        $arabic = Language::factory()->arabic()->create();

        foreach (range(1, 3) as $index) {
            $question = Question::factory()->approved()->create();
            QuestionTranslation::factory()->approved()->create([
                'question_id' => $question->id,
                'language_id' => $arabic->id,
                'title' => "سؤال منشور رقم {$index}",
            ]);
        }

        $paginatedResponse = $this->getJson('/api/v1/questions?per_page=2');

        $paginatedResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonStructure([
                'data',
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'per_page', 'total', 'active_language'],
            ]);

        expect($paginatedResponse->json('links.next'))->not->toBeNull();

        $clampedResponse = $this->getJson('/api/v1/questions?per_page=200');

        $clampedResponse->assertOk();
        expect($clampedResponse->json('meta.per_page'))->toBeLessThanOrEqual(50);
    });
});

describe('Language switching across API and Inertia discovery surfaces', function (): void {
    it('switches active listing language and reading direction via default locale, ?lang query, and X-Locale header', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $bilingualQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $bilingualQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'ما حقيقة الوحي؟',
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $bilingualQuestion->id,
            'language_id' => $english->id,
            'title' => 'What is the nature of revelation?',
        ]);

        $arabicOnlyQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $arabicOnlyQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال باللغة العربية فقط',
        ]);

        $defaultArabicResponse = $this->getJson('/api/v1/questions');

        $defaultArabicResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.active_language.code', 'ar')
            ->assertJsonPath('meta.active_language.direction', 'rtl')
            ->assertJsonPath('meta.active_language.is_default', true);

        $headerEnglishResponse = $this->withHeader('X-Locale', 'en')
            ->getJson('/api/v1/questions');

        $headerEnglishResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $bilingualQuestion->id)
            ->assertJsonPath('data.0.translation.title', 'What is the nature of revelation?')
            ->assertJsonPath('meta.active_language.code', 'en')
            ->assertJsonPath('meta.active_language.direction', 'ltr')
            ->assertJsonPath('meta.active_language.is_default', false);
    });

    it('renders public Inertia discovery on / and /questions with active locale and approved items only', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $approvedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال منشور للقراء',
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Published Question for Readers',
        ]);

        $pendingQuestion = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $english->id,
            'title' => 'Hidden Pending Draft',
        ]);

        $homeResponse = $this->get('/?lang=ar');

        $homeResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/index')
                ->where('locale.active.code', 'ar')
                ->where('locale.active.direction', 'rtl')
                ->has('questions.data', 1)
                ->where('questions.data.0.id', $approvedQuestion->id)
                ->has('categories')
                ->has('tags')
                ->has('filters'),
            );

        $englishQuestionsResponse = $this->get('/questions?lang=en');

        $englishQuestionsResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/index')
                ->where('locale.active.code', 'en')
                ->where('locale.active.direction', 'ltr')
                ->has('questions.data', 1)
                ->where('questions.data.0.id', $approvedQuestion->id)
                ->where('questions.data.0.translation.title', 'Published Question for Readers'),
            );
    });
});
