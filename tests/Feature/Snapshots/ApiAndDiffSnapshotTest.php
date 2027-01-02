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
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-26T18:00:00Z'));
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

describe('Normalized API v1 & Editorial Diff Studio Snapshot Regression Suite', function (): void {
    it('matches deterministic snapshots for public taxonomy, Q3 fallback question detail, stale-base version diff, and 19-permission catalog', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $scholar = User::factory()->reviewer()->create(['name' => 'Dr. Snapshot Scholar']);
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Root Governor']);

        $parentCategory = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $parentCategory->id,
            'language_id' => $arabic->id,
            'name' => 'نظرية المعرفة',
            'description' => 'مدخل نظري للمعرفة',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        $tag = Tag::factory()->create(['slug' => 'causality']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'السببية',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        $question = Question::factory()->approved()->create([
            'user_id' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        $qTrans = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'تحرير مبدأ السببية العقلية',
            'body' => 'تحليل برهاني مؤصل لمبدأ السببية وامتناع الترجيح بلا مرجح.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        $question->categories()->attach($parentCategory->id);
        $question->tags()->attach($tag->id);

        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'كل حادث لا بد له من محدث بالضرورة العقلية.',
            'detailed_answer' => 'البرهان التفصيلي المؤسس على استحالة التسلسل والدور.',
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
            'name' => 'الاستدلال الاستنباطي',
            'description' => 'ترتيب المقدمات الكلية للوصول إلى النتيجة القطعية.',
            'translated_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);

        // Snapshot 1: Public active languages catalog
        $languagesPayload = $this->getJson('/api/v1/languages')->assertOk()->json();
        expect(json_encode($languagesPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))->toMatchSnapshot();

        // Snapshot 2: Q3 English -> Arabic fallback QuestionDetailResource envelope
        $detailPayload = $this->getJson("/api/v1/questions/{$question->id}?lang=en")->assertOk()->json();
        expect(json_encode($detailPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))->toMatchSnapshot();

        // Snapshot 3: Editorial Diff Studio stale-base conflict payload
        $v1 = Version::factory()->forVersionable($qTrans)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'تحرير مبدأ السببية العقلية',
                'body' => 'تحليل برهاني مؤصل لمبدأ السببية وامتناع الترجيح بلا مرجح.',
            ],
            'submitted_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        Version::factory()->forVersionable($qTrans)->approved()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'تحرير مبدأ السببية والضرورة العقلية',
                'body' => 'تحليل برهاني مؤصل لمبدأ السببية وامتناع الترجيح بلا مرجح.',
            ],
            'submitted_by' => $scholar->id,
            'reviewed_by' => $scholar->id,
            'reviewed_at' => now(),
        ]);
        $v3Conflict = Version::factory()->forVersionable($qTrans)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'صياغة بديلة لعنوان السببية',
                'body' => 'إضافة تفصيل استدلالي جديد على المتن الأصلي.',
            ],
            'submitted_by' => $scholar->id,
        ]);

        $diffPayload = $this->actingAs($scholar)
            ->getJson("/api/v1/admin/moderation/versions/{$v3Conflict->id}/compare")
            ->assertOk()
            ->json();
        expect(json_encode($diffPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))->toMatchSnapshot();

        // Snapshot 4: Read-only 19-Permission catalog
        $permissionsPayload = $this->actingAs($superAdmin)
            ->getJson('/api/v1/admin/permissions')
            ->assertOk()
            ->json();
        expect(json_encode($permissionsPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE))->toMatchSnapshot();
    });
});
