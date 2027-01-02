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
use App\Features\Versioning\Models\VersionComment;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Deterministic /api/v1 JSON response envelopes and revision-diff contracts', function (): void {
    it('preserves public discovery, 4-vector search, and Q3 fallback detail JSON schemas', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $author = User::factory()->reviewer()->create(['name' => 'Dr. Scholar']);

        $rootCategory = Category::factory()->forQuestions()->create(['slug' => 'epistemology']);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $rootCategory->id,
            'language_id' => $arabic->id,
            'name' => 'نظرية المعرفة',
            'description' => 'مدخل معرفي',
        ]);
        $childCategory = Category::factory()->forQuestions()->create([
            'parent_id' => $rootCategory->id,
            'slug' => 'causality',
        ]);
        CategoryTranslation::factory()->approved()->create([
            'category_id' => $childCategory->id,
            'language_id' => $arabic->id,
            'name' => 'مبدأ السببية',
        ]);

        $tag = Tag::factory()->create(['slug' => 'revelation']);
        TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'الوحي',
        ]);

        $question = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'إثبات ضرورة الوحي والسببية',
            'body' => 'تحليل علمي مفصل حول ضرورة الوحي ومبدأ السببية العقلية.',
        ]);
        $question->categories()->attach([$rootCategory->id, $childCategory->id]);
        $question->tags()->attach($tag->id);

        $relatedQuestion = Question::factory()->approved()->create(['user_id' => $author->id]);
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $relatedQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'حدود الاستدلال العقلي',
            'body' => 'تفصيل حدود الاستدلال العقلي المجرد.',
        ]);
        $question->relatedQuestions()->attach($relatedQuestion->id);

        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
        ]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'الخلاصة البرهانية المختصرة.',
            'detailed_answer' => 'البرهان التفصيلي الموثق بالمصادر.',
        ]);

        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'تحليل المقدمات',
            'description' => 'تفكيك المقدمات المنطقية.',
        ]);

        Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
            'body' => 'تعليق علمي منضبط.',
        ]);

        // 1. Languages contract
        $this->getJson('/api/v1/languages')
            ->assertOk()
            ->assertExactJsonStructure([
                'data' => [
                    '*' => ['id', 'code', 'name', 'direction', 'is_default'],
                ],
            ]);

        // 2. Hierarchical Categories contract
        $this->getJson('/api/v1/categories?lang=ar&type=1')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'parent_id',
                        'type',
                        'slug',
                        'name',
                        'description',
                        'children' => [
                            '*' => ['id', 'parent_id', 'type', 'slug', 'name', 'description'],
                        ],
                    ],
                ],
            ]);

        // 3. Paginated Tags contract
        $this->getJson('/api/v1/tags?lang=ar')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'slug', 'name'],
                ],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'per_page', 'total'],
            ]);

        // 4. Paginated Questions browse contract
        $this->getJson('/api/v1/questions?lang=ar')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'status',
                        'author' => ['id', 'name'],
                        'translation' => [
                            'id',
                            'language' => ['code', 'direction'],
                            'title',
                            'body',
                            'reviewed_at',
                        ],
                        'created_at',
                    ],
                ],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => [
                    'current_page',
                    'per_page',
                    'total',
                    'active_language' => ['code', 'direction', 'is_default'],
                ],
            ]);

        // 5. 4-Vector Search contract with matched_vectors badges
        $searchResponse = $this->getJson('/api/v1/search?lang=ar&q='.urlencode('الوحي'))
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'status', 'translation', 'matched_vectors', 'created_at'],
                ],
                'meta' => [
                    'active_language' => ['code', 'direction', 'is_default'],
                ],
            ]);

        expect($searchResponse->json('data.0.matched_vectors'))
            ->toContain('question')
            ->toContain('tag');

        // 6. QuestionDetailResource + Q3 English -> Arabic default fallback contract
        $this->getJson("/api/v1/questions/{$question->id}?lang=en")
            ->assertOk()
            ->assertJsonPath('meta.fallback_applied', true)
            ->assertJsonPath('meta.requested_language_code', 'en')
            ->assertJsonPath('meta.displayed_language_code', 'ar')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'status',
                    'author' => ['id', 'name'],
                    'translation' => [
                        'id',
                        'language' => ['code', 'direction'],
                        'title',
                        'body',
                        'reviewed_at',
                    ],
                    'available_languages',
                    'categories' => ['*' => ['id', 'slug', 'name']],
                    'tags' => ['*' => ['id', 'slug', 'name']],
                    'related_questions' => ['*' => ['id', 'title']],
                    'answers' => [
                        '*' => [
                            'id',
                            'author' => ['id', 'name'],
                            'translation' => [
                                'id',
                                'language' => ['code', 'direction'],
                                'short_answer',
                                'detailed_answer',
                                'reviewed_at',
                            ],
                            'methodology_steps' => [
                                '*' => ['id', 'step_order', 'methodology_type', 'name', 'description'],
                            ],
                        ],
                    ],
                    'comments' => [
                        '*' => ['id', 'body', 'author', 'created_at'],
                    ],
                ],
                'meta' => [
                    'active_language' => ['code', 'direction', 'is_default'],
                    'fallback_applied',
                    'requested_language_code',
                    'displayed_language_code',
                ],
            ]);
    });

    it('preserves deterministic revision history redaction, Editorial Diff Studio comparison payloads, and 409/422 error contracts', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $question = Question::factory()->approved()->create(['user_id' => $reviewer->id]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'النص التأسيسي الأول',
            'body' => 'متن السؤال التأسيسي المعتمد في الإصدار الأول.',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'النص التأسيسي الأول',
                'body' => 'متن السؤال التأسيسي المعتمد في الإصدار الأول.',
            ],
            'submitted_by' => $reviewer->id,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now()->subMinutes(10),
        ]);

        $v2Approved = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'النص المحدَّث المعتمد في الإصدار الثاني',
                'body' => 'متن السؤال التأسيسي المعتمد في الإصدار الأول.',
            ],
            'submitted_by' => $reviewer->id,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now()->subMinutes(5),
        ]);

        $v3StalePending = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'مقترح مساهم متعارض على العنوان',
                'body' => 'متن موسَّع جديد اقترحه المساهم.',
            ],
            'submitted_by' => $contributor->id,
        ]);

        VersionComment::factory()->changeRequest()->create([
            'version_id' => $v3StalePending->id,
            'user_id' => $reviewer->id,
            'body' => 'يرجى مواءمة العنوان مع التحديث الثاني المعتمد.',
        ]);

        // Guest sees ONLY approved versions (V1 & V2) with zero private comments (FR-015).
        $this->getJson("/api/v1/versions/question_translation/{$translation->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Submitter sees own pending V3 + review comments.
        $this->actingAs($contributor)
            ->getJson("/api/v1/versions/question_translation/{$translation->id}")
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // Editorial Diff Studio compare contract (deterministic field_diffs + has_base_conflict).
        $diffResponse = $this->actingAs($reviewer)
            ->getJson("/api/v1/admin/moderation/versions/{$v3StalePending->id}/compare")
            ->assertOk()
            ->assertJsonPath('data.version_id', $v3StalePending->id)
            ->assertJsonPath('data.base_version_id', $v1->id)
            ->assertJsonPath('data.latest_approved_version_id', $v2Approved->id)
            ->assertJsonPath('data.has_base_conflict', true)
            ->assertJsonPath('data.is_target_deleted', false)
            ->assertJsonStructure([
                'data' => [
                    'version_id',
                    'versionable_type',
                    'versionable_id',
                    'version_number',
                    'status',
                    'base_version_id',
                    'base_version_number',
                    'latest_approved_version_id',
                    'latest_approved_version_number',
                    'has_base_conflict',
                    'is_target_deleted',
                    'base_snapshot',
                    'proposed_snapshot',
                    'latest_approved_snapshot',
                    'field_diffs' => [
                        '*' => ['field', 'before', 'after', 'current_live', 'changed', 'conflicted'],
                    ],
                    'answer_publishability',
                    'submitted_by',
                    'submitter',
                    'reviewed_by',
                    'reviewer',
                    'reviewed_at',
                    'created_at',
                    'comments' => [
                        '*' => ['id', 'comment_type', 'body', 'author', 'created_at'],
                    ],
                ],
            ]);

        $diffsByField = collect($diffResponse->json('data.field_diffs'))->keyBy('field');
        expect($diffsByField->get('title'))->toMatchArray([
            'changed' => true,
            'conflicted' => true,
        ])->and($diffsByField->get('body'))->toMatchArray([
            'changed' => true,
            'conflicted' => false,
        ]);

        // Deterministic 409 DomainHttpException `{code, message}` & 422 `{message, errors}` contracts.
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3StalePending->id}/approve")
            ->assertConflict()
            ->assertExactJsonStructure(['code', 'message'])
            ->assertJsonPath('code', 'STALE_BASE_VERSION');

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v3StalePending->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors' => ['comment_type', 'body']]);

        $systemAdminRole = Role::findByName(RoleName::Admin->value, 'web');
        $this->actingAs($superAdmin)
            ->deleteJson("/api/v1/admin/roles/{$systemAdminRole->id}")
            ->assertConflict()
            ->assertExactJsonStructure(['code', 'message'])
            ->assertJsonPath('code', 'SYSTEM_ROLE_PROTECTED');
    });
});
