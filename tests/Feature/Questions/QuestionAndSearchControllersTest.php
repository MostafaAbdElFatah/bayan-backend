<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Controllers\QuestionController;
use App\Features\Questions\Controllers\SearchController;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Shared\Middleware\ResolveActiveLanguage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

/**
 * Build a Request carrying a resolved active language attribute payload.
 *
 * @param  array<string, mixed>  $query
 */
function makeLocalizedApiRequest(Language $language, string $uri = '/api/v1/questions', array $query = []): Request
{
    $request = Request::create($uri, 'GET', $query);
    $request->attributes->set(ResolveActiveLanguage::ACTIVE_LANGUAGE_ATTRIBUTE, [
        'id' => $language->id,
        'code' => $language->code,
        'name' => $language->name,
        'direction' => $language->direction->value,
        'is_default' => $language->is_default,
    ]);

    return $request;
}

describe('QuestionController::index', function (): void {
    it('lists paginated approved questions in the active language with taxonomy filters, sort order, and active_language meta while ignoring q', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $author = User::factory()->create(['name' => 'Ahmad Al-Bayan']);

        $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $english->id,
            'name' => 'Epistemology',
        ]);

        $tag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Causality',
        ]);

        $olderEnglishQuestion = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'created_at' => CarbonImmutable::parse('2026-12-10 09:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $olderEnglishQuestion->id,
            'language_id' => $english->id,
            'title' => 'First published English question',
        ]);
        $olderEnglishQuestion->categories()->attach($category->id);
        $olderEnglishQuestion->tags()->attach($tag->id);

        $newerEnglishQuestion = Question::factory()->approved()->create([
            'user_id' => $author->id,
            'created_at' => CarbonImmutable::parse('2026-12-20 09:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $newerEnglishQuestion->id,
            'language_id' => $english->id,
            'title' => 'Second published English question',
        ]);
        $newerEnglishQuestion->categories()->attach($category->id);
        $newerEnglishQuestion->tags()->attach($tag->id);

        $arabicOnlyQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $arabicOnlyQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال عربي فقط',
        ]);

        $controller = app(QuestionController::class);
        $request = makeLocalizedApiRequest($english, '/api/v1/questions', [
            'q' => 'non-matching-browse-query',
            'category_slug' => 'epistemology',
            'tag_slug' => 'causality',
            'sort' => 'oldest',
            'per_page' => '200',
        ]);

        $payload = $controller->index($request)->response($request)->getData(true);

        expect($payload['data'])->toHaveCount(2)
            ->and($payload['data'][0]['id'])->toBe($olderEnglishQuestion->id)
            ->and($payload['data'][1]['id'])->toBe($newerEnglishQuestion->id)
            ->and($payload['data'][0])->not->toHaveKey('matched_vectors')
            ->and($payload['meta']['per_page'])->toBe(50)
            ->and($payload['meta']['active_language'])->toBe([
                'code' => 'en',
                'direction' => 'ltr',
                'is_default' => false,
            ]);
    });
});

describe('QuestionController::show', function (): void {
    it('returns full published question detail with ordered approved methodology steps, bidirectional related questions, active comments, and zero N+1 queries', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $questionAuthor = User::factory()->create(['name' => 'Ahmad Inquirer']);
        $answerAuthor = User::factory()->create(['name' => 'Dr. Reviewer']);

        $lowerRelated = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $lowerRelated->id,
            'language_id' => $english->id,
            'title' => 'Earlier related question',
        ]);

        $question = Question::factory()->approved()->create(['user_id' => $questionAuthor->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال بالعربية',
        ]);
        $englishTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Published English Inquiry',
            'body' => 'Detailed inquiry body.',
        ]);

        $higherRelated = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $higherRelated->id,
            'language_id' => $english->id,
            'title' => 'Later related question',
        ]);

        $pendingRelated = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingRelated->id,
            'language_id' => $english->id,
        ]);

        $lowerRelated->relatedQuestions()->attach($question->id);
        $question->relatedQuestions()->attach([$higherRelated->id, $pendingRelated->id]);

        $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $english->id,
            'name' => 'Epistemology',
        ]);
        $question->categories()->attach($category->id);

        $tag = Tag::factory()->create(['slug' => 'transmission']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Transmission',
        ]);
        $question->tags()->attach($tag->id);

        $approvedAnswer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $answerAuthor->id,
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Verified short summary.',
            'detailed_answer' => 'Detailed proof [Ref: Source A, p. 12].',
        ]);

        $stepTwo = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 2,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepTwo->id,
            'language_id' => $english->id,
            'name' => 'Analytical Step',
            'description' => 'Step 2 analysis.',
        ]);

        $stepOne = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Descriptive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepOne->id,
            'language_id' => $english->id,
            'name' => 'Descriptive Step',
            'description' => 'Step 1 survey.',
        ]);

        $unapprovedStep = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Historical,
            'step_order' => 3,
        ]);
        ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $unapprovedStep->id,
            'language_id' => $english->id,
            'name' => 'Draft Step',
        ]);

        $pendingAnswer = Answer::factory()->pending()->create(['question_id' => $question->id]);
        AnswerTranslation::factory()->pending()->create([
            'answer_id' => $pendingAnswer->id,
            'language_id' => $english->id,
        ]);

        $activeComment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $questionAuthor->id,
            'language_code' => 'en',
            'body' => 'Active reader comment.',
        ]);
        Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $questionAuthor->id,
            'language_code' => 'en',
            'body' => 'Deleted reader comment.',
            'deleted_at' => CarbonImmutable::parse('2026-12-28 08:00:00', 'UTC'),
        ]);

        $controller = app(QuestionController::class);
        $freshQuestion = Question::query()->findOrFail($question->id);
        $request = makeLocalizedApiRequest($english, "/api/v1/questions/{$question->id}");

        DB::flushQueryLog();
        DB::enableQueryLog();
        $payload = $controller->show($request, $freshQuestion)->response($request)->getData(true);
        $baselineQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Add a second approved answer with steps, category, tag, and comment to verify constant query count (zero N+1).
        $secondCategory = Category::factory()->forQuestions()->create(['slug' => 'logic']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $secondCategory->id,
            'language_id' => $english->id,
            'name' => 'Logic',
        ]);
        $question->categories()->attach($secondCategory->id);

        $secondTag = Tag::factory()->create(['slug' => 'verification']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $secondTag->id,
            'language_id' => $english->id,
            'name' => 'Verification',
        ]);
        $question->tags()->attach($secondTag->id);

        $secondAnswer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $answerAuthor->id,
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $secondAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Second verified summary.',
            'detailed_answer' => 'Second detailed proof.',
        ]);
        $secondAnswerStep = ResponseMethodologyStep::factory()->create([
            'answer_id' => $secondAnswer->id,
            'methodology_type' => MethodologyType::Deductive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $secondAnswerStep->id,
            'language_id' => $english->id,
            'name' => 'Deductive Step',
            'description' => 'Deductive synthesis.',
        ]);

        Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $answerAuthor->id,
            'language_code' => 'en',
            'body' => 'Second active comment.',
        ]);

        $expandedFreshQuestion = Question::query()->findOrFail($question->id);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $expandedPayload = $controller->show($request, $expandedFreshQuestion)->response($request)->getData(true);
        $expandedQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($expandedQueryCount)->toBe($baselineQueryCount)
            ->and($expandedPayload['data']['answers'])->toHaveCount(2)
            ->and($payload['data']['id'])->toBe($question->id)
            ->and($payload['data']['translation']['id'])->toBe($englishTranslation->id)
            ->and($payload['data']['available_languages'])->toBe(['ar', 'en'])
            ->and($payload['data']['categories'][0]['slug'])->toBe('epistemology')
            ->and($payload['data']['tags'][0]['slug'])->toBe('transmission')
            ->and(collect($payload['data']['related_questions'])->pluck('id')->all())
            ->toEqualCanonicalizing([$lowerRelated->id, $higherRelated->id])
            ->and($payload['data']['answers'])->toHaveCount(1)
            ->and($payload['data']['answers'][0]['methodology_steps'])->toHaveCount(2)
            ->and($payload['data']['answers'][0]['methodology_steps'][0]['step_order'])->toBe(1)
            ->and($payload['data']['answers'][0]['methodology_steps'][1]['step_order'])->toBe(2)
            ->and($payload['data']['comments'])->toHaveCount(1)
            ->and($payload['data']['comments'][0]['id'])->toBe($activeComment->id)
            ->and($payload['meta'])->toBe([
                'active_language' => [
                    'code' => 'en',
                    'direction' => 'ltr',
                    'is_default' => false,
                ],
                'fallback_applied' => false,
                'requested_language_code' => 'en',
                'displayed_language_code' => 'en',
            ]);
    });

    it('applies Clarification Q3 default-language fallback and aborts with 404 for pending, rejected, soft-deleted, or untranslated questions', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $fallbackQuestion = Question::factory()->approved()->create();
        $arabicTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $fallbackQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'عنوان عربي معتمد',
        ]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $fallbackQuestion->id,
            'language_id' => $english->id,
            'title' => 'Pending English Draft',
        ]);

        $controller = app(QuestionController::class);
        $request = makeLocalizedApiRequest($english, "/api/v1/questions/{$fallbackQuestion->id}");
        $fallbackPayload = $controller->show($request, Question::query()->findOrFail($fallbackQuestion->id))
            ->response($request)
            ->getData(true);

        expect($fallbackPayload['data']['translation']['id'])->toBe($arabicTranslation->id)
            ->and($fallbackPayload['meta']['fallback_applied'])->toBeTrue()
            ->and($fallbackPayload['meta']['requested_language_code'])->toBe('en')
            ->and($fallbackPayload['meta']['displayed_language_code'])->toBe('ar');

        $pendingQuestion = Question::factory()->pending()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $arabic->id,
        ]);

        $rejectedQuestion = Question::factory()->rejected()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $rejectedQuestion->id,
            'language_id' => $arabic->id,
        ]);

        $trashedQuestion = Question::factory()->approved()->create([
            'deleted_at' => CarbonImmutable::parse('2026-12-28 09:00:00', 'UTC'),
        ]);

        $unapprovedTranslationsQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $unapprovedTranslationsQuestion->id,
            'language_id' => $arabic->id,
        ]);

        expect(fn () => $controller->show($request, $pendingQuestion))->toThrow(NotFoundHttpException::class)
            ->and(fn () => $controller->show($request, $rejectedQuestion))->toThrow(NotFoundHttpException::class)
            ->and(fn () => $controller->show($request, $trashedQuestion))->toThrow(NotFoundHttpException::class)
            ->and(fn () => $controller->show($request, $unapprovedTranslationsQuestion))->toThrow(NotFoundHttpException::class);
    });
});

describe('SearchController::index', function (): void {
    it('executes 4-vector search in the active language and includes matched_vectors and active_language metadata', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $questionMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $questionMatch->id,
            'language_id' => $english->id,
            'title' => 'Ontological necessity inquiry',
            'body' => 'Foundational inquiry.',
        ]);

        $tagMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $tagMatch->id,
            'language_id' => $english->id,
            'title' => 'Rational theology axioms',
            'body' => 'First principles.',
        ]);
        $tag = Tag::factory()->create(['slug' => 'ontological-tag']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Ontological Proof',
        ]);
        $tagMatch->tags()->attach($tag->id);

        $controller = app(SearchController::class);
        $request = makeLocalizedApiRequest($english, '/api/v1/search', ['q' => 'ontological']);

        $payload = $controller->index($request)->response($request)->getData(true);
        $byId = collect($payload['data'])->keyBy('id')->all();

        expect($payload['data'])->toHaveCount(2)
            ->and($byId[$questionMatch->id]['matched_vectors'])->toBe(['question'])
            ->and($byId[$tagMatch->id]['matched_vectors'])->toBe(['tag'])
            ->and($payload['meta']['active_language'])->toBe([
                'code' => 'en',
                'direction' => 'ltr',
                'is_default' => false,
            ]);
    });
});

describe('PublicQuestionController Inertia discovery, taxonomy hierarchy, and deferred query isolation', function (): void {
    it('renders hierarchical question categories, active tags, 4-vector matched_vectors, and normalized filters on GET /questions', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $parentCategory = Category::factory()->forQuestions()->create(['slug' => 'creed']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $parentCategory->id,
            'language_id' => $english->id,
            'name' => 'Creed',
            'description' => 'Foundational creed topics.',
        ]);

        $childCategory = Category::factory()->forQuestions()->create([
            'parent_id' => $parentCategory->id,
            'slug' => 'necessity',
        ]);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $childCategory->id,
            'language_id' => $english->id,
            'name' => 'Necessary Existence',
            'description' => 'Proofs of necessity.',
        ]);

        $tag = Tag::factory()->create(['slug' => 'ontology']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Ontology',
        ]);

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Necessary being and contingency',
        ]);
        $question->categories()->attach($childCategory->id);
        $question->tags()->attach($tag->id);

        $response = $this->get('/questions?lang=en&q=contingency&category_slug=necessity&tag_slug=ontology&sort=oldest');

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/pages/index')
                ->has('questions.data', 1)
                ->where('questions.data.0.id', $question->id)
                ->where('questions.data.0.matched_vectors', ['question'])
                ->where('categories.0.slug', 'creed')
                ->where('categories.0.children.0.slug', 'necessity')
                ->where('tags.0.slug', 'ontology')
                ->where('filters.q', 'contingency')
                ->where('filters.category', 'necessity')
                ->where('filters.tag', 'ontology')
                ->where('filters.sort', 'oldest'),
            );
    });

    it('defers related_questions and comments SQL queries until deferred reload and returns 404 for unapproved questions on GET /questions/{question}', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        $arabic = Language::factory()->arabic()->create();

        $approvedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال منشور',
        ]);

        $pendingQuestion = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $arabic->id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get("/questions/{$approvedQuestion->id}")->assertOk();
        $initialSqlStatements = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        foreach ($initialSqlStatements as $sql) {
            expect($sql)->not->toContain('related_questions')
                ->and($sql)->not->toContain('"comments"');
        }

        $this->get("/questions/{$pendingQuestion->id}")->assertNotFound();
    });
});
