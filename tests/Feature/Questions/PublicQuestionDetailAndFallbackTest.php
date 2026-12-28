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

describe('Question detail payload, dual-tier answers, ordered methodology steps, and related questions', function (): void {
    it('returns full published question details with dual-tier approved answers, ordered 1..7 methodology steps, bidirectional related questions, and active comments', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();
        $questionAuthor = User::factory()->create(['name' => 'Ahmad Inquirer']);
        $scholarAuthor = User::factory()->reviewer()->create(['name' => 'Dr. Reviewer']);
        $commentAuthor = User::factory()->create(['name' => 'Reader One']);

        // Lower-ID canonical related question (stored as [lowerRelated, targetQuestion]).
        $lowerRelatedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $lowerRelatedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Earlier canonical related question',
        ]);

        // Target published question under test.
        $targetQuestion = Question::factory()->approved()->create([
            'user_id' => $questionAuthor->id,
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'ما المنهج العلمي للتحقق من النصوص؟',
            'body' => 'تفصيل السؤال باللغة العربية.',
        ]);
        $englishTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'language_id' => $english->id,
            'title' => 'What is the epistemic methodology for textual verification?',
            'body' => 'Full scholarly inquiry context in English.',
        ]);

        // Higher-ID canonical related question (stored as [targetQuestion, higherRelated]).
        $higherRelatedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $higherRelatedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Later canonical related question',
        ]);

        // Pending and soft-deleted related questions must never leak in public related_questions.
        $pendingRelatedQuestion = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingRelatedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Hidden pending related question',
        ]);

        $deletedRelatedQuestion = Question::factory()->approved()->create([
            'deleted_at' => CarbonImmutable::parse('2026-12-28 07:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $deletedRelatedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Hidden deleted related question',
        ]);

        $lowerRelatedQuestion->relatedQuestions()->attach($targetQuestion->id);
        $targetQuestion->relatedQuestions()->attach([
            $higherRelatedQuestion->id,
            $pendingRelatedQuestion->id,
            $deletedRelatedQuestion->id,
        ]);

        $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $english->id,
            'name' => 'Epistemology',
        ]);
        $targetQuestion->categories()->attach($category->id);

        $tag = Tag::factory()->create(['slug' => 'transmission']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'Chain of Transmission',
        ]);
        $targetQuestion->tags()->attach($tag->id);

        // Approved dual-tier answer with citations (FR-019) and out-of-order inserted steps (3, 1, 2).
        $approvedAnswer = Answer::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'user_id' => $scholarAuthor->id,
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Textual verification combines unbroken transmission with internal critical analysis.',
            'detailed_answer' => 'Primary source verification cross-examines narrator reliability and manuscript witnesses [Ref: Ibn Hajar, Nuzhat al-Nazar, p. 42].',
        ]);

        $stepThree = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Deductive,
            'step_order' => 3,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepThree->id,
            'language_id' => $english->id,
            'name' => 'Deductive Synthesis',
            'description' => 'Deriving necessary conclusions from authenticated premises.',
        ]);

        $stepOne = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Descriptive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepOne->id,
            'language_id' => $english->id,
            'name' => 'Descriptive Survey',
            'description' => 'Cataloging extant manuscript witnesses objectively.',
        ]);

        $stepTwo = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 2,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $stepTwo->id,
            'language_id' => $english->id,
            'name' => 'Analytical Comparison',
            'description' => 'Evaluating corroboration and detecting transmission anomalies.',
        ]);

        // Unapproved step translation on step 4 must not leak publicly.
        $stepFourPending = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Historical,
            'step_order' => 4,
        ]);
        ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $stepFourPending->id,
            'language_id' => $english->id,
            'name' => 'Unapproved Draft Step',
        ]);

        // Pending, rejected, and soft-deleted answers must be hidden from public detail responses.
        $pendingAnswer = Answer::factory()->pending()->create(['question_id' => $targetQuestion->id]);
        AnswerTranslation::factory()->pending()->create([
            'answer_id' => $pendingAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Unapproved community answer draft',
        ]);

        $rejectedAnswer = Answer::factory()->rejected()->create(['question_id' => $targetQuestion->id]);
        AnswerTranslation::factory()->rejected()->create([
            'answer_id' => $rejectedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Rejected answer draft',
        ]);

        $deletedAnswer = Answer::factory()->approved()->create([
            'question_id' => $targetQuestion->id,
            'deleted_at' => CarbonImmutable::parse('2026-12-28 08:00:00', 'UTC'),
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $deletedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Soft-deleted answer',
        ]);

        // Active comment vs soft-deleted comment.
        $activeComment = Comment::factory()->create([
            'question_id' => $targetQuestion->id,
            'user_id' => $commentAuthor->id,
            'language_code' => 'en',
            'body' => 'Helpful distinction between transmission and textual criticism.',
        ]);
        Comment::factory()->create([
            'question_id' => $targetQuestion->id,
            'user_id' => $commentAuthor->id,
            'language_code' => 'en',
            'body' => 'Removed comment text',
            'deleted_at' => CarbonImmutable::parse('2026-12-28 08:15:00', 'UTC'),
        ]);

        $response = $this->getJson("/api/v1/questions/{$targetQuestion->id}?lang=en");

        $response->assertOk()
            ->assertJsonPath('data.id', $targetQuestion->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.author.id', $questionAuthor->id)
            ->assertJsonPath('data.author.name', 'Ahmad Inquirer')
            ->assertJsonPath('data.translation.id', $englishTranslation->id)
            ->assertJsonPath('data.translation.language.code', 'en')
            ->assertJsonPath('data.translation.language.direction', 'ltr')
            ->assertJsonPath('data.translation.title', 'What is the epistemic methodology for textual verification?')
            ->assertJsonPath('data.categories.0.slug', 'epistemology')
            ->assertJsonPath('data.tags.0.slug', 'transmission')
            ->assertJsonCount(1, 'data.answers')
            ->assertJsonPath('data.answers.0.id', $approvedAnswer->id)
            ->assertJsonPath('data.answers.0.author.name', 'Dr. Reviewer')
            ->assertJsonPath('data.answers.0.translation.short_answer', 'Textual verification combines unbroken transmission with internal critical analysis.')
            ->assertJsonCount(3, 'data.answers.0.methodology_steps')
            ->assertJsonPath('data.answers.0.methodology_steps.0.step_order', 1)
            ->assertJsonPath('data.answers.0.methodology_steps.0.methodology_type.value', MethodologyType::Descriptive->value)
            ->assertJsonPath('data.answers.0.methodology_steps.0.methodology_type.key', 'Descriptive')
            ->assertJsonPath('data.answers.0.methodology_steps.0.name', 'Descriptive Survey')
            ->assertJsonPath('data.answers.0.methodology_steps.1.step_order', 2)
            ->assertJsonPath('data.answers.0.methodology_steps.1.methodology_type.value', MethodologyType::Analytical->value)
            ->assertJsonPath('data.answers.0.methodology_steps.1.methodology_type.key', 'Analytical')
            ->assertJsonPath('data.answers.0.methodology_steps.2.step_order', 3)
            ->assertJsonPath('data.answers.0.methodology_steps.2.methodology_type.value', MethodologyType::Deductive->value)
            ->assertJsonPath('data.answers.0.methodology_steps.2.methodology_type.key', 'Deductive')
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.id', $activeComment->id)
            ->assertJsonPath('data.comments.0.language_code', 'en')
            ->assertJsonPath('data.comments.0.author.name', 'Reader One')
            ->assertJsonPath('meta.active_language.code', 'en')
            ->assertJsonPath('meta.fallback_applied', false)
            ->assertJsonPath('meta.requested_language_code', 'en')
            ->assertJsonPath('meta.displayed_language_code', 'en');

        expect($response->json('data.available_languages'))->toEqualCanonicalizing(['ar', 'en'])
            ->and($response->json('data.answers.0.translation.detailed_answer'))->toContain('[Ref: Ibn Hajar, Nuzhat al-Nazar, p. 42]')
            ->and(collect($response->json('data.related_questions'))->pluck('id')->all())
            ->toEqualCanonicalizing([$lowerRelatedQuestion->id, $higherRelatedQuestion->id]);
    });
});

describe('Clarification Q3 missing-translation fallback and 404 visibility guards', function (): void {
    it('falls back to the default language approved translation with fallback metadata and never leaks pending or rejected requested-language drafts', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $question = Question::factory()->approved()->create();
        $arabicTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'كيف يُبنى الاستدلال البرهاني؟',
            'body' => 'النص العربي المعتمد للسؤال.',
        ]);

        // Unapproved English draft must be completely ignored in favor of default-language approved fallback.
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Unreviewed English Draft Title',
            'body' => 'Unreviewed English Draft Body',
        ]);

        $approvedAnswer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'ملخص الإجابة المعتمدة بالعربية.',
            'detailed_answer' => 'التفصيل البرهاني المعتمد بالعربية.',
        ]);
        AnswerTranslation::factory()->rejected()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Rejected English Answer Draft',
            'detailed_answer' => 'Rejected English Detailed Draft',
        ]);

        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Inductive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'الاستقراء التام',
            'description' => 'تتبع الجزئيات للوصول إلى الحكم الكلي.',
        ]);

        $response = $this->getJson("/api/v1/questions/{$question->id}?lang=en");

        $response->assertOk()
            ->assertJsonPath('data.id', $question->id)
            ->assertJsonPath('data.translation.id', $arabicTranslation->id)
            ->assertJsonPath('data.translation.language.code', 'ar')
            ->assertJsonPath('data.translation.language.direction', 'rtl')
            ->assertJsonPath('data.translation.title', 'كيف يُبنى الاستدلال البرهاني؟')
            ->assertJsonPath('data.available_languages', ['ar'])
            ->assertJsonPath('data.answers.0.translation.language.code', 'ar')
            ->assertJsonPath('data.answers.0.translation.short_answer', 'ملخص الإجابة المعتمدة بالعربية.')
            ->assertJsonPath('data.answers.0.methodology_steps.0.methodology_type.value', MethodologyType::Inductive->value)
            ->assertJsonPath('data.answers.0.methodology_steps.0.name', 'الاستقراء التام')
            ->assertJsonPath('meta.active_language.code', 'en')
            ->assertJsonPath('meta.active_language.direction', 'ltr')
            ->assertJsonPath('meta.fallback_applied', true)
            ->assertJsonPath('meta.requested_language_code', 'en')
            ->assertJsonPath('meta.displayed_language_code', 'ar')
            ->assertJsonMissing(['title' => 'Unreviewed English Draft Title'])
            ->assertJsonMissing(['short_answer' => 'Rejected English Answer Draft']);
    });

    it('returns 404 when a guest requests a pending, rejected, soft-deleted, or completely unapproved-translation question while serving approved questions', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $approvedControlQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $approvedControlQuestion->id,
            'language_id' => $arabic->id,
        ]);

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

        $softDeletedQuestion = Question::factory()->approved()->create([
            'deleted_at' => CarbonImmutable::parse('2026-12-28 09:30:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $softDeletedQuestion->id,
            'language_id' => $arabic->id,
        ]);

        $noApprovedTranslationQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $noApprovedTranslationQuestion->id,
            'language_id' => $arabic->id,
        ]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $noApprovedTranslationQuestion->id,
            'language_id' => $english->id,
        ]);

        $this->getJson("/api/v1/questions/{$approvedControlQuestion->id}")->assertOk();
        $this->getJson("/api/v1/questions/{$pendingQuestion->id}")->assertNotFound();
        $this->getJson("/api/v1/questions/{$rejectedQuestion->id}")->assertNotFound();
        $this->getJson("/api/v1/questions/{$softDeletedQuestion->id}")->assertNotFound();
        $this->getJson("/api/v1/questions/{$noApprovedTranslationQuestion->id}?lang=en")->assertNotFound();
    });
});

describe('Inertia question detail page and deferred secondary panels', function (): void {
    it('renders questions/show with fallbackNotice and deferred relatedQuestions and comments props', function (): void {
        config()->set('inertia.testing.ensure_pages_exist', false);

        $arabic = Language::factory()->arabic()->create();
        Language::factory()->english()->create();

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال باللغة العربية للاختبار التفاعلي',
        ]);

        $relatedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $relatedQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال مرتبط معتمد',
        ]);
        $question->relatedQuestions()->attach($relatedQuestion->id);

        Comment::factory()->create([
            'question_id' => $question->id,
            'language_code' => 'ar',
            'body' => 'تعليق علمي منشور.',
        ]);

        $response = $this->get("/questions/{$question->id}?lang=en");

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('questions/pages/show')
                ->where('question.id', $question->id)
                ->where('fallbackNotice.applied', true)
                ->where('fallbackNotice.requestedCode', 'en')
                ->where('fallbackNotice.displayedCode', 'ar')
                ->has('answers')
                ->missing('relatedQuestions')
                ->missing('comments')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('relatedQuestions', 1)
                    ->where('relatedQuestions.0.id', $relatedQuestion->id)
                    ->has('comments', 1),
                ),
            );
    });
});
