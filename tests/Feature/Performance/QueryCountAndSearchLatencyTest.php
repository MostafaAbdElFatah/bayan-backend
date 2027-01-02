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
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('N+1 query ceiling assertions and < 200ms P95 4-vector search latency audit', function (): void {
    it('maintains constant O(1) SQL query counts as public browse and detail graphs scale up', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->reviewer()->create();

        $category = Category::factory()->forQuestions()->create(['slug' => 'creed']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'name' => 'العقيدة',
        ]);

        $tag = Tag::factory()->create(['slug' => 'ontology']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'الوجود',
        ]);

        $seedPublishedQuestion = static function (int $index, int $answersCount = 1, int $commentsCount = 1) use (
            $arabic,
            $author,
            $category,
            $tag,
        ): Question {
            $question = Question::factory()->approved()->create(['user_id' => $author->id]);
            QuestionTranslation::factory()->approved()->create([
                'question_id' => $question->id,
                'language_id' => $arabic->id,
                'title' => "سؤال علمي رقم {$index}",
                'body' => "تفصيل السؤال العلمي رقم {$index} في مباحث المعرفة والوجود.",
            ]);
            $question->categories()->attach($category->id);
            $question->tags()->attach($tag->id);

            for ($a = 1; $a <= $answersCount; $a++) {
                $answer = Answer::factory()->approved()->create([
                    'question_id' => $question->id,
                    'user_id' => $author->id,
                ]);
                AnswerTranslation::factory()->approved()->create([
                    'answer_id' => $answer->id,
                    'language_id' => $arabic->id,
                    'short_answer' => "جواب مختصر {$a}",
                    'detailed_answer' => "جواب تفصيلي {$a}",
                ]);

                for ($s = 1; $s <= 2; $s++) {
                    $step = ResponseMethodologyStep::factory()->create([
                        'answer_id' => $answer->id,
                        'methodology_type' => MethodologyType::Analytical,
                        'step_order' => $s,
                    ]);
                    ResponseMethodologyStepTranslation::factory()->approved()->create([
                        'step_id' => $step->id,
                        'language_id' => $arabic->id,
                        'name' => "خطوة {$s}",
                        'description' => "وصف الخطوة {$s}",
                    ]);
                }
            }

            for ($c = 1; $c <= $commentsCount; $c++) {
                Comment::factory()->create([
                    'question_id' => $question->id,
                    'user_id' => $author->id,
                    'body' => "تعليق {$c}",
                ]);
            }

            return $question;
        };

        $smallQ1 = $seedPublishedQuestion(1, 1, 1);
        $smallQ2 = $seedPublishedQuestion(2, 1, 1);
        $smallQ1->relatedQuestions()->attach($smallQ2->id);

        // Warm caches once (active languages).
        $this->getJson('/api/v1/languages')->assertOk();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/questions?lang=ar')->assertOk()->assertJsonCount(2, 'data');
        $browseTwoCount = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->getJson("/api/v1/questions/{$smallQ1->id}?lang=ar")->assertOk();
        $detailSmallCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Scale up to 14 questions and a rich detail graph (6 answers * 2 steps + 5 related + 8 comments).
        $richQuestion = $seedPublishedQuestion(3, 6, 8);
        for ($i = 4; $i <= 14; $i++) {
            $peer = $seedPublishedQuestion($i, 1, 1);
            if ($i <= 8) {
                [$lo, $hi] = [min($richQuestion->id, $peer->id), max($richQuestion->id, $peer->id)];
                DB::table('related_questions')->insertOrIgnore([
                    'question_id' => $lo,
                    'related_question_id' => $hi,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/v1/questions?lang=ar&per_page=20')->assertOk()->assertJsonCount(14, 'data');
        $browseFourteenCount = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->getJson("/api/v1/questions/{$richQuestion->id}?lang=ar")->assertOk();
        $detailRichCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($browseFourteenCount)->toBe($browseTwoCount)
            ->and($browseFourteenCount)->toBeLessThanOrEqual(8)
            ->and($detailRichCount)->toBe($detailSmallCount)
            ->and($detailRichCount)->toBeLessThanOrEqual(18);
    });

    it('enforces cached Spatie PermissionRegistrar ceilings on moderation and admin governance listings', function (): void {
        Language::factory()->arabic()->default()->create();

        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $question = Question::factory()->approved()->create(['user_id' => $admin->id]);

        for ($i = 1; $i <= 12; $i++) {
            $member = User::factory()->create();
            $member->assignRole(RoleName::User->value);

            Version::factory()->forVersionable($question)->pending()->create([
                'version_number' => $i,
                'snapshot' => ['category_ids' => [], 'tag_ids' => []],
                'submitted_by' => $member->id,
            ]);
        }

        // Warm caches (languages + Spatie PermissionRegistrar).
        $this->actingAs($superAdmin)->getJson('/api/v1/admin/roles')->assertOk();

        DB::enableQueryLog();

        DB::flushQueryLog();
        $this->actingAs($admin)->getJson('/api/v1/admin/moderation/versions')->assertOk()->assertJsonCount(12, 'data');
        $moderationQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($admin)->getJson('/api/v1/admin/users')->assertOk();
        $usersQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $this->actingAs($superAdmin)->getJson('/api/v1/admin/roles')->assertOk();
        $rolesQueries = count(DB::getQueryLog());

        DB::disableQueryLog();

        expect($moderationQueries)->toBeLessThanOrEqual(8)
            ->and($usersQueries)->toBeLessThanOrEqual(8)
            ->and($rolesQueries)->toBeLessThanOrEqual(6);
    });

    it('executes 4-vector search below the 200ms P95 latency target across 40 multilingual knowledge entries (SC-001)', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $author = User::factory()->admin()->create();

        $category = Category::factory()->forQuestions()->create(['slug' => 'epistemology-bench']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'name' => 'المعرفة البرهانية',
            'description' => 'أصول الاستدلال البرهاني',
        ]);

        $tag = Tag::factory()->create(['slug' => 'causality-bench']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'السببية الكونية',
        ]);

        for ($i = 1; $i <= 40; $i++) {
            $question = Question::factory()->approved()->create(['user_id' => $author->id]);
            QuestionTranslation::factory()->approved()->create([
                'question_id' => $question->id,
                'language_id' => $arabic->id,
                'title' => "مبحث المعرفة والسببية رقم {$i}",
                'body' => "تحرير علمي في دلائل السببية والضرورة العقلية للمسألة رقم {$i}.",
            ]);
            QuestionTranslation::factory()->approved()->create([
                'question_id' => $question->id,
                'language_id' => $english->id,
                'title' => "Epistemology and Causality Inquiry #{$i}",
                'body' => "Scholarly analysis of causal necessity for entry #{$i}.",
            ]);

            if ($i % 2 === 0) {
                $question->categories()->attach($category->id);
            }
            if ($i % 3 === 0) {
                $question->tags()->attach($tag->id);
            }

            $answer = Answer::factory()->approved()->create([
                'question_id' => $question->id,
                'user_id' => $author->id,
            ]);
            AnswerTranslation::factory()->approved()->create([
                'answer_id' => $answer->id,
                'language_id' => $arabic->id,
                'short_answer' => "خلاصة برهان المسألة {$i}",
                'detailed_answer' => "تفصيل الدليل الاستقرائي والتحليلي للمسألة {$i}.",
            ]);
        }

        // Warm caches prior to timing window.
        $this->getJson('/api/v1/search?lang=ar&q=السببية')->assertOk();

        $queries = ['السببية', 'البرهانية', 'الاستقرائي', 'الكونية', 'المعرفة'];
        /** @var list<float> $durationsMs */
        $durationsMs = [];

        for ($run = 0; $run < 25; $run++) {
            $term = $queries[$run % count($queries)];
            $startNs = hrtime(true);
            $this->getJson('/api/v1/search?lang=ar&q='.urlencode($term))->assertOk();
            $durationsMs[] = (hrtime(true) - $startNs) / 1_000_000;
        }

        sort($durationsMs);
        $p95Index = (int) ceil(count($durationsMs) * 0.95) - 1;
        $p95Ms = $durationsMs[max(0, $p95Index)];

        expect($p95Ms)->toBeLessThan(200.0);
    });
});
