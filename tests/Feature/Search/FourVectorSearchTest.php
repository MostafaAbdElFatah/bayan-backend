<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Four-vector matching in the active language', function (): void {
    it('matches published questions across question text, approved answer tiers, tag names, and category translations on GET /api/v1/search', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        // Vector 1: Match in question_translations (title/body).
        $questionVectorMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $questionVectorMatch->id,
            'language_id' => $english->id,
            'title' => 'Understanding the ontological necessity argument',
            'body' => 'A foundational philosophical inquiry.',
        ]);

        // Vector 2: Match in answer_translations (short_answer/detailed_answer) of an approved answer.
        $answerVectorMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $answerVectorMatch->id,
            'language_id' => $english->id,
            'title' => 'How do classical scholars frame contingency?',
            'body' => 'Examining classical scholastic proofs.',
        ]);
        $approvedAnswer = Answer::factory()->approved()->create([
            'question_id' => $answerVectorMatch->id,
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Contingent beings require a non-contingent cause.',
            'detailed_answer' => 'This ontological grounding rules out infinite regress.',
        ]);

        // Vector 3: Match in tag_translations (name).
        $tagVectorMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $tagVectorMatch->id,
            'language_id' => $english->id,
            'title' => 'First principles of rational theology',
            'body' => 'Exploring foundational axioms.',
        ]);
        $matchedTag = Tag::factory()->create(['slug' => 'ontological-proof']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $matchedTag->id,
            'language_id' => $english->id,
            'name' => 'Ontological Proof',
        ]);
        $tagVectorMatch->tags()->attach($matchedTag->id);

        // Vector 4: Match in category_translations (name/description).
        $categoryVectorMatch = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $categoryVectorMatch->id,
            'language_id' => $english->id,
            'title' => 'Modal logic in contemporary philosophy of religion',
            'body' => 'Analyzing necessity across possible worlds.',
        ]);
        $matchedCategory = Category::factory()->forQuestions()->create(['slug' => 'metaphysics']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $matchedCategory->id,
            'language_id' => $english->id,
            'name' => 'Metaphysics',
            'description' => 'Studies ontological categories of existence and essence.',
        ]);
        $categoryVectorMatch->categories()->attach($matchedCategory->id);

        // Unmatched control question.
        $unrelatedQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $unrelatedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Historical manuscript preservation techniques',
            'body' => 'Codicology and chain-of-transmission verification.',
        ]);

        $response = $this->getJson('/api/v1/search?lang=en&q=ontological');

        $response->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('meta.active_language.code', 'en');

        /** @var array<int, array<string, mixed>> $itemsById */
        $itemsById = collect($response->json('data'))->keyBy('id')->all();

        expect(array_keys($itemsById))->toContain(
            $questionVectorMatch->id,
            $answerVectorMatch->id,
            $tagVectorMatch->id,
            $categoryVectorMatch->id,
        )
            ->and(array_keys($itemsById))->not->toContain($unrelatedQuestion->id)
            ->and($itemsById[$questionVectorMatch->id]['matched_vectors'] ?? [])->toContain('question')
            ->and($itemsById[$answerVectorMatch->id]['matched_vectors'] ?? [])->toContain('answer')
            ->and($itemsById[$tagVectorMatch->id]['matched_vectors'] ?? [])->toContain('tag')
            ->and($itemsById[$categoryVectorMatch->id]['matched_vectors'] ?? [])->toContain('category');

        // Verify relevance ranking orders stronger vector matches (question > answer > tag > category) ahead of newer weaker matches (US1/AC3).
        /** @var list<int> $rankedIds */
        $rankedIds = array_map(
            static fn (array $item): int => (int) $item['id'],
            $response->json('data'),
        );

        expect($rankedIds)->toBe([
            $questionVectorMatch->id,
            $answerVectorMatch->id,
            $tagVectorMatch->id,
            $categoryVectorMatch->id,
        ]);
    });
});

describe('Active-language and moderation-status isolation in search', function (): void {
    it('never leaks cross-language matches, unapproved or soft-deleted answers/taxonomy, or unapproved/soft-deleted questions', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        // 1. Arabic-only approved question containing keyword in Arabic record while searching in English.
        $arabicOnlyQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $arabicOnlyQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'تحليل مصطلح epistemic في الفلسفة',
        ]);

        // 2. Approved English question whose matching answer is pending.
        $pendingAnswerHost = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $pendingAnswerHost->id,
            'language_id' => $english->id,
            'title' => 'Host question with pending answer',
            'body' => 'Neutral question body.',
        ]);
        $pendingAnswer = Answer::factory()->pending()->create(['question_id' => $pendingAnswerHost->id]);
        AnswerTranslation::factory()->pending()->create([
            'answer_id' => $pendingAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Draft epistemic short answer',
        ]);

        // 3. Approved English question whose matching answer was rejected.
        $rejectedAnswerHost = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $rejectedAnswerHost->id,
            'language_id' => $english->id,
            'title' => 'Host question with rejected answer',
            'body' => 'Neutral question body.',
        ]);
        $rejectedAnswer = Answer::factory()->rejected()->create(['question_id' => $rejectedAnswerHost->id]);
        AnswerTranslation::factory()->rejected()->create([
            'answer_id' => $rejectedAnswer->id,
            'language_id' => $english->id,
            'detailed_answer' => 'Rejected epistemic detailed answer',
        ]);

        // 4. Approved English question whose matching approved answer was soft-deleted.
        $deletedAnswerHost = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $deletedAnswerHost->id,
            'language_id' => $english->id,
            'title' => 'Host question with deleted answer',
            'body' => 'Neutral question body.',
        ]);
        $deletedAnswer = Answer::factory()->approved()->create([
            'question_id' => $deletedAnswerHost->id,
            'deleted_at' => CarbonImmutable::parse('2026-12-28 08:30:00', 'UTC'),
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $deletedAnswer->id,
            'language_id' => $english->id,
            'short_answer' => 'Deleted epistemic answer text',
        ]);

        // 5. Approved English question with a pending tag translation and rejected category translation.
        $unapprovedTaxonomyHost = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $unapprovedTaxonomyHost->id,
            'language_id' => $english->id,
            'title' => 'Host question with unapproved taxonomy translations',
            'body' => 'Neutral question body.',
        ]);
        $pendingTag = Tag::factory()->create(['slug' => 'pending-epistemic-tag']);
        TagTranslation::factory()->pending()->create([
            'tag_id' => $pendingTag->id,
            'language_id' => $english->id,
            'name' => 'epistemic',
        ]);
        $unapprovedTaxonomyHost->tags()->attach($pendingTag->id);

        $rejectedCategory = Category::factory()->forQuestions()->create(['slug' => 'rejected-epistemic-cat']);
        CategoryTranslation::factory()->rejected()->create([
            'category_id' => $rejectedCategory->id,
            'language_id' => $english->id,
            'name' => 'epistemic framework',
        ]);
        $unapprovedTaxonomyHost->categories()->attach($rejectedCategory->id);

        // 6. Pending and soft-deleted parent questions containing the keyword.
        $pendingQuestion = Question::factory()->pending()->create();
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $english->id,
            'title' => 'Pending epistemic question',
        ]);

        $softDeletedQuestion = Question::factory()->approved()->create([
            'deleted_at' => CarbonImmutable::parse('2026-12-28 09:00:00', 'UTC'),
        ]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $softDeletedQuestion->id,
            'language_id' => $english->id,
            'title' => 'Soft-deleted epistemic question',
        ]);

        $response = $this->getJson('/api/v1/search?lang=en&q=epistemic');

        $response->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    });
});

describe('Combined taxonomy filtering, blank query edge cases, and N+1 performance bounds', function (): void {
    it('narrows 4-vector search results by category_slug and tag_slug and handles blank or unmatched queries cleanly', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $aqeedahCategory = Category::factory()->forQuestions()->create(['slug' => 'aqeedah']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $aqeedahCategory->id,
            'language_id' => $english->id,
            'name' => 'Aqeedah',
        ]);

        $causalityTag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $causalityTag->id,
            'language_id' => $english->id,
            'name' => 'Causality',
        ]);

        $matchingQuestion = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $matchingQuestion->id,
            'language_id' => $english->id,
            'title' => 'Teleological harmony and order in nature',
        ]);
        $matchingQuestion->categories()->attach($aqeedahCategory->id);
        $matchingQuestion->tags()->attach($causalityTag->id);

        $unfilteredSibling = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $unfilteredSibling->id,
            'language_id' => $english->id,
            'title' => 'Teleological reasoning in ethics',
        ]);

        $filteredResponse = $this->getJson('/api/v1/search?lang=en&q=Teleological&category_slug=aqeedah&tag_slug=causality');

        $filteredResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $matchingQuestion->id);

        $whitespaceResponse = $this->getJson('/api/v1/search?lang=en&q=%20%20%20');

        $whitespaceResponse->assertOk()
            ->assertJsonStructure(['data', 'meta']);

        $unmatchedResponse = $this->getJson('/api/v1/search?lang=en&q=nonexistent-keyword-xyz-999');

        $unmatchedResponse->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    });

    it('executes 4-vector search in under 200ms with a bounded constant query count across result sizes', function (): void {
        Language::factory()->arabic()->create();
        $english = Language::factory()->english()->create();

        $category = Category::factory()->forQuestions()->create(['slug' => 'cosmology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $english->id,
            'name' => 'Cosmology',
        ]);

        $tag = Tag::factory()->create(['slug' => 'contingency']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $english->id,
            'name' => 'First Cause',
        ]);

        $seedPublishedQuestion = static function (int $number) use ($english, $category, $tag): void {
            $question = Question::factory()->approved()->create();
            QuestionTranslation::factory()->approved()->create([
                'question_id' => $question->id,
                'language_id' => $english->id,
                'title' => "Contingency proof inquiry #{$number}",
                'body' => 'Detailed scholarly analysis of contingent existence.',
            ]);
            $question->categories()->attach($category->id);
            $question->tags()->attach($tag->id);

            $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
            AnswerTranslation::factory()->approved()->create([
                'answer_id' => $answer->id,
                'language_id' => $english->id,
                'short_answer' => 'Every contingent composite depends on a Necessary Being.',
                'detailed_answer' => 'Full deductive and analytical demonstration.',
            ]);
        };

        // Measure SQL query count for 1 matching question (after warming cached active languages).
        $seedPublishedQuestion(1);
        $this->getJson('/api/v1/languages');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $singleResponse = $this->getJson('/api/v1/search?lang=en&q=Contingency&per_page=15');
        $singleQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $singleResponse->assertOk()
            ->assertJsonCount(1, 'data');

        // Seed 11 more multi-relation questions (12 total) and verify zero N+1 growth and < 200ms latency.
        foreach (range(2, 12) as $number) {
            $seedPublishedQuestion($number);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $startedAtNanoseconds = hrtime(true);
        $multiResponse = $this->getJson('/api/v1/search?lang=en&q=Contingency&per_page=15');
        $elapsedMilliseconds = (hrtime(true) - $startedAtNanoseconds) / 1_000_000;
        $multiQueryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $multiResponse->assertOk()
            ->assertJsonCount(12, 'data');

        expect($multiQueryCount)->toBe($singleQueryCount)
            ->and($multiQueryCount)->toBeLessThanOrEqual(10)
            ->and($elapsedMilliseconds)->toBeLessThan(200.0);
    });
});
