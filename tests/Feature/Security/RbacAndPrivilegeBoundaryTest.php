<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Holistic 6-tier RBAC & privilege-escalation security boundary matrix (FR-018, FR-021, SC-009)', function (): void {
    it('enforces strict server-side boundaries across Guest, deactivated accounts, user, translator, reviewer, admin, and super-admin', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $deactivatedSuperAdmin = User::factory()->inactive()->superAdmin()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $secondSuperAdmin = User::factory()->superAdmin()->create();

        $publishedQuestion = Question::factory()->approved()->create(['user_id' => $peerContributor->id]);
        $publishedTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $publishedQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال منشور لاختبار مصفوفة الصلاحيات',
            'body' => 'متن سؤال منشور لاختبار حدود الصلاحيات عبر الأدوار الستة.',
        ]);
        $transV1 = Version::factory()->forVersionable($publishedTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $publishedTranslation->title,
                'body' => $publishedTranslation->body,
            ],
        ]);
        $questionV1 = Version::factory()->forVersionable($publishedQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);

        $peerComment = Comment::factory()->create([
            'question_id' => $publishedQuestion->id,
            'user_id' => $peerContributor->id,
            'body' => 'تعليق مستخدم آخر محمي من التعديل.',
        ]);

        // ------------------------------------------------------------------
        // Tier 1: Guest -> 200 on public read, 401 on every write/admin route
        // ------------------------------------------------------------------
        $this->getJson('/api/v1/questions?lang=ar')->assertOk();
        $this->getJson("/api/v1/questions/{$publishedQuestion->id}?lang=ar")->assertOk();

        foreach ([
            ['POST', '/api/v1/questions'],
            ['POST', "/api/v1/questions/{$publishedQuestion->id}/answers"],
            ['POST', "/api/v1/questions/{$publishedQuestion->id}/comments"],
            ['POST', '/api/v1/versions'],
            ['GET', '/api/v1/me/submissions'],
            ['GET', '/api/v1/admin/moderation/versions'],
            ['POST', '/api/v1/admin/languages'],
            ['POST', '/api/v1/admin/categories'],
            ['POST', '/api/v1/admin/tags'],
            ['GET', '/api/v1/admin/users'],
            ['GET', '/api/v1/admin/roles'],
            ['GET', '/api/v1/admin/permissions'],
        ] as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        // ------------------------------------------------------------------
        // Tier 2: Deactivated User (even a deactivated super-admin!) -> 403
        // ------------------------------------------------------------------
        $this->actingAs($deactivatedSuperAdmin)
            ->getJson('/api/v1/admin/roles')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_INACTIVE');

        Auth::forgetGuards();

        $this->actingAs($deactivatedSuperAdmin)
            ->postJson('/api/v1/questions', [
                'language_id' => $arabic->id,
                'title' => 'محاولة حساب معطل',
                'body' => 'محاولة إرسال سؤال من حساب مدير أعلى معطل.',
            ])
            ->assertForbidden();

        Auth::forgetGuards();

        // ------------------------------------------------------------------
        // Tier 3: Standard `user` -> contributor writes held pending; zero self-approval, cross-user mutation, or privilege injection
        // ------------------------------------------------------------------
        // Reject client-injected privileged attributes (FR-018).
        $this->actingAs($contributor)
            ->postJson('/api/v1/questions', [
                'language_id' => $arabic->id,
                'title' => 'محاولة حقن صلاحيات',
                'body' => 'محاولة تمرير حقول محظورة مثل الحالة والمراجع.',
                'user_id' => $superAdmin->id,
                'status' => 'approved',
                'roles' => ['super-admin'],
                'reviewed_by' => $superAdmin->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id', 'status', 'roles', 'reviewed_by']);

        // Standard contributor setting publish_immediately = true is still held PENDING (Q1).
        $submittedQuestionId = (int) $this->actingAs($contributor)
            ->postJson('/api/v1/questions', [
                'language_id' => $arabic->id,
                'title' => 'سؤال مساهم عادي قيد المراجعة',
                'body' => 'نص سؤال مساهم عادي يجب أن يبقى معلقاً حتى موافقة المحرر.',
                'publish_immediately' => true,
            ])
            ->assertCreated()
            ->json('data.id');

        expect(Question::query()->findOrFail($submittedQuestionId)->status)->toBe(ContentStatus::Pending);

        // Contributor cannot self-approve own pending question (403) or mutate peer's comment/question (403).
        $this->actingAs($contributor)
            ->postJson("/api/v1/admin/moderation/questions/{$submittedQuestionId}/approve")
            ->assertForbidden();

        $this->actingAs($contributor)
            ->patchJson("/api/v1/comments/{$peerComment->id}", ['body' => 'تعديل غير مصرح'])
            ->assertForbidden();

        $this->actingAs($contributor)
            ->deleteJson("/api/v1/comments/{$peerComment->id}")
            ->assertForbidden();

        $this->actingAs($contributor)
            ->deleteJson("/api/v1/questions/{$publishedQuestion->id}")
            ->assertForbidden();

        // ------------------------------------------------------------------
        // Tier 4 & Tier 5: `translator` vs `reviewer` moderation & governance boundaries
        // ------------------------------------------------------------------
        $pendingTransProposal = Version::factory()->forVersionable($publishedTranslation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $transV1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان محدَّث لغوياً',
                'body' => $publishedTranslation->body,
            ],
            'submitted_by' => $contributor->id,
        ]);

        $pendingCoreProposal = Version::factory()->forVersionable($publishedQuestion)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $questionV1->id,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
            'submitted_by' => $contributor->id,
        ]);

        // Translator approves translation proposal (200) but is blocked from core content moderation & taxonomy/users/roles (403).
        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingTransProposal->id}/approve")
            ->assertOk();

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingCoreProposal->id}/approve")
            ->assertForbidden();

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/questions/{$submittedQuestionId}/approve")
            ->assertForbidden();

        $this->actingAs($translator)->postJson('/api/v1/admin/tags', [
            'slug' => 'blocked-translator-tag',
            'translations' => [['language_id' => $arabic->id, 'name' => 'ممنوع']],
        ])->assertForbidden();

        // Reviewer approves core content proposal & pending question/answer (200), but is blocked from direct publishing & taxonomy/users/roles (403).
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingCoreProposal->id}/approve")
            ->assertOk();

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/questions/{$submittedQuestionId}/approve")
            ->assertOk();

        $reviewerSubmittedQId = (int) $this->actingAs($reviewer)
            ->postJson('/api/v1/questions', [
                'language_id' => $arabic->id,
                'title' => 'سؤال مراجع بدون صلاحية نشر فوري',
                'body' => 'المراجع لا يملك questions.publish لذا يبقى السؤال معلقاً.',
                'publish_immediately' => true,
            ])
            ->assertCreated()
            ->json('data.id');

        expect(Question::query()->findOrFail($reviewerSubmittedQId)->status)->toBe(ContentStatus::Pending);

        foreach ([
            ['POST', '/api/v1/admin/languages', ['code' => 'fr', 'name' => 'Français', 'direction' => 'ltr']],
            ['POST', '/api/v1/admin/categories', ['slug' => 'rev-cat', 'type' => CategoryType::Question->value, 'translations' => [['language_id' => $arabic->id, 'name' => 'تصنيف']]]],
            ['GET', '/api/v1/admin/users', []],
            ['GET', '/api/v1/admin/roles', []],
        ] as [$method, $uri, $payload]) {
            $this->actingAs($reviewer)->json($method, $uri, $payload)->assertForbidden();
        }

        // ------------------------------------------------------------------
        // Tier 6 & Tier 7: `admin` vs `super-admin` direct publish, user escalation, & role matrix boundaries
        // ------------------------------------------------------------------
        // Admin CAN publish questions immediately (questions.publish) and manage languages/taxonomy/regular users.
        $adminPublishedQId = (int) $this->actingAs($admin)
            ->postJson('/api/v1/questions', [
                'language_id' => $english->id,
                'title' => 'Official Direct-Published Question',
                'body' => 'Published immediately by an admin holding questions.publish capability.',
                'publish_immediately' => true,
            ])
            ->assertCreated()
            ->json('data.id');

        expect(Question::query()->findOrFail($adminPublishedQId)->status)->toBe(ContentStatus::Approved);

        // Admin CANNOT access /api/v1/admin/roles or /permissions, mutate a super-admin, grant super-admin, or mutate direct permissions (403).
        $this->actingAs($admin)->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/admin/permissions')->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/v1/admin/users/{$secondSuperAdmin->id}", ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
            'roles' => [RoleName::SuperAdmin->value],
        ])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
            'roles' => [RoleName::Admin->value],
        ])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$contributor->id}/authorization", [
            'roles' => [RoleName::User->value],
            'permissions' => [PermissionName::RolesManage->value],
        ])->assertForbidden();

        // Super-admin CAN manage custom roles and direct permissions, while still bound by Q5 answer completeness gate!
        $incompleteAnswer = Answer::factory()->pending()->create([
            'question_id' => $publishedQuestion->id,
            'user_id' => $contributor->id,
        ]);
        AnswerTranslation::factory()->pending()->create([
            'answer_id' => $incompleteAnswer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'مختصر بدون خطوات منهجية',
            'detailed_answer' => 'تفصيل بدون خطوات منهجية',
        ]);

        // Even super-admin cannot bypass Q5 Answer Completeness Gate (0 methodology steps -> 422)!
        $this->actingAs($superAdmin)
            ->postJson("/api/v1/admin/moderation/answers/{$incompleteAnswer->id}/approve")
            ->assertUnprocessable();

        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $incompleteAnswer->id,
            'methodology_type' => MethodologyType::Deductive,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'الاستنتاج البرهاني',
            'description' => 'استيفاء الخطوة المنهجية الإلزامية.',
        ]);

        $this->actingAs($superAdmin)
            ->postJson("/api/v1/admin/moderation/answers/{$incompleteAnswer->id}/approve")
            ->assertOk();
    });
});
