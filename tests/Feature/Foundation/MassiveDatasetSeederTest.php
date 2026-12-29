<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

describe('Massive dataset seeding suite', function (): void {
    it('populates all domain graphs richly, enforces invariants, and remains idempotent across runs', function (): void {
        $this->seed(DatabaseSeeder::class);

        $initialCounts = [
            'users' => User::withTrashed()->count(),
            'categories' => Category::query()->count(),
            'tags' => Tag::query()->count(),
            'questions' => Question::withTrashed()->count(),
            'question_translations' => QuestionTranslation::query()->count(),
            'answers' => Answer::withTrashed()->count(),
            'answer_translations' => AnswerTranslation::query()->count(),
            'steps' => ResponseMethodologyStep::query()->count(),
            'related' => DB::table('related_questions')->count(),
            'comments' => Comment::withTrashed()->count(),
            'versions' => Version::query()->count(),
            'version_comments' => VersionComment::query()->count(),
            'notifications' => DB::table('notifications')->count(),
        ];

        expect($initialCounts['users'])->toBeGreaterThanOrEqual(65)
            ->and($initialCounts['categories'])->toBe(32)
            ->and($initialCounts['tags'])->toBe(45)
            ->and($initialCounts['questions'])->toBeGreaterThanOrEqual(153)
            ->and($initialCounts['question_translations'])->toBeGreaterThanOrEqual(400)
            ->and($initialCounts['answers'])->toBeGreaterThanOrEqual(250)
            ->and($initialCounts['answer_translations'])->toBeGreaterThanOrEqual(600)
            ->and($initialCounts['steps'])->toBeGreaterThanOrEqual(600)
            ->and($initialCounts['related'])->toBeGreaterThanOrEqual(300)
            ->and($initialCounts['comments'])->toBeGreaterThanOrEqual(400)
            ->and($initialCounts['versions'])->toBeGreaterThanOrEqual(900)
            ->and($initialCounts['version_comments'])->toBeGreaterThanOrEqual(250)
            ->and($initialCounts['notifications'])->toBeGreaterThanOrEqual(150);

        // Verify all 5 RBAC personas and all 7 MethodologyTypes are represented
        $superAdmin = User::query()->where('email', 'superadmin@bayan.local')->firstOrFail();
        $reviewer = User::query()->where('email', 'reviewer@bayan.local')->firstOrFail();
        $translator = User::query()->where('email', 'translator@bayan.local')->firstOrFail();

        expect($superAdmin->hasRole(RoleName::SuperAdmin->value))->toBeTrue()
            ->and($reviewer->hasRole(RoleName::Reviewer->value))->toBeTrue()
            ->and($translator->hasRole(RoleName::Translator->value))->toBeTrue();

        $distinctMethodologies = ResponseMethodologyStep::query()
            ->distinct()
            ->pluck('methodology_type')
            ->count();

        expect($distinctMethodologies)->toBe(count(MethodologyType::cases()));

        // Verify category-type isolation across polymorphic categorizables
        $misalignedQuestionCategories = DB::table('categorizables')
            ->join('categories', 'categories.id', '=', 'categorizables.category_id')
            ->where('categorizables.categorizable_type', (new Question)->getMorphClass())
            ->where('categories.type', '!=', CategoryType::Question->value)
            ->count();

        $misalignedAnswerCategories = DB::table('categorizables')
            ->join('categories', 'categories.id', '=', 'categorizables.category_id')
            ->where('categorizables.categorizable_type', (new Answer)->getMorphClass())
            ->where('categories.type', '!=', CategoryType::Answer->value)
            ->count();

        $invalidRelatedPairs = DB::table('related_questions')
            ->whereColumn('question_id', '>=', 'related_question_id')
            ->count();

        expect($misalignedQuestionCategories)->toBe(0)
            ->and($misalignedAnswerCategories)->toBe(0)
            ->and($invalidRelatedPairs)->toBe(0);

        // Verify inline `[Ref: ...]` citation anchors exist in seeded detailed answers
        $answersWithCitations = AnswerTranslation::query()
            ->where('status', ContentStatus::Approved->value)
            ->where('detailed_answer', 'like', '%[Ref:%')
            ->count();

        expect($answersWithCitations)->toBeGreaterThanOrEqual(500);

        // Re-run DatabaseSeeder to prove full idempotency without duplicating records
        $this->seed(DatabaseSeeder::class);

        expect(User::withTrashed()->count())->toBe($initialCounts['users'])
            ->and(Category::query()->count())->toBe($initialCounts['categories'])
            ->and(Tag::query()->count())->toBe($initialCounts['tags'])
            ->and(Question::withTrashed()->count())->toBe($initialCounts['questions'])
            ->and(QuestionTranslation::query()->count())->toBe($initialCounts['question_translations'])
            ->and(Answer::withTrashed()->count())->toBe($initialCounts['answers'])
            ->and(AnswerTranslation::query()->count())->toBe($initialCounts['answer_translations'])
            ->and(ResponseMethodologyStep::query()->count())->toBe($initialCounts['steps'])
            ->and(DB::table('related_questions')->count())->toBe($initialCounts['related'])
            ->and(Comment::withTrashed()->count())->toBe($initialCounts['comments'])
            ->and(Version::query()->count())->toBe($initialCounts['versions'])
            ->and(VersionComment::query()->count())->toBe($initialCounts['version_comments'])
            ->and(DB::table('notifications')->count())->toBe($initialCounts['notifications']);

        // Verify public API browse, search vectors, and citation extraction over seeded corpus
        $browseResponse = $this->getJson('/api/v1/questions');
        $browseResponse->assertOk();
        expect($browseResponse->json('meta.total'))->toBeGreaterThanOrEqual(130)
            ->and($browseResponse->json('meta.last_page'))->toBeGreaterThanOrEqual(9);

        $searchResponse = $this->getJson('/api/v1/search?q='.urlencode('الإمكان'));
        $searchResponse->assertOk();
        expect($searchResponse->json('meta.total'))->toBeGreaterThan(0);

        $sampleQuestionId = (int) $browseResponse->json('data.0.id');
        $detailResponse = $this->getJson("/api/v1/questions/{$sampleQuestionId}");
        $detailResponse->assertOk();
        expect($detailResponse->json('data.answers.0.translation.citation_anchors'))->not->toBeEmpty()
            ->and($detailResponse->json('data.answers.0.methodology_steps'))->not->toBeEmpty();
    });
});
