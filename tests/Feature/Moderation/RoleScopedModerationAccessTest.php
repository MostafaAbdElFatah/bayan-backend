<?php

declare(strict_types=1);

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Categories\Models\Category;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Translator (versions.review.translations) vs Reviewer (versions.review.content) moderation scope boundaries', function (): void {
    it('scopes moderation queue listings, diff comparisons, comments, approvals, rejections, and Inertia studio pages strictly by permission tier', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $questionCategory = Category::factory()->forQuestions()->create();
        $question = Question::factory()->approved()->create();
        $questionV1 = Version::factory()->forVersionable($question)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);
        $pendingQuestionContentVersion = Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $questionV1->id,
            'snapshot' => ['category_ids' => [$questionCategory->id], 'tag_ids' => []],
            'submitted_by' => $contributor->id,
        ]);

        $questionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'عنوان السؤال المعتمد',
            'body' => 'نص السؤال المعتمد.',
        ]);
        $transV1 = Version::factory()->forVersionable($questionTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان السؤال المعتمد',
                'body' => 'نص السؤال المعتمد.',
            ],
        ]);
        $pendingTranslationVersion = Version::factory()->forVersionable($questionTranslation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $transV1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان السؤال المقترح للمراجعة اللغوية',
                'body' => 'نص السؤال المقترح للمراجعة اللغوية.',
            ],
            'submitted_by' => $contributor->id,
        ]);

        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create(['answer_id' => $answer->id]);
        $stepV1 = Version::factory()->forVersionable($step)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['methodology_type' => 1, 'step_order' => 1],
        ]);
        $pendingStepContentVersion = Version::factory()->forVersionable($step)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $stepV1->id,
            'snapshot' => ['methodology_type' => 3, 'step_order' => 1],
            'submitted_by' => $contributor->id,
        ]);

        // Unauthenticated Guest -> 401; regular contributor -> 403.
        $this->getJson('/api/v1/admin/moderation/versions')->assertUnauthorized();
        $this->actingAs($contributor)->getJson('/api/v1/admin/moderation/versions')->assertForbidden();

        // Translator sees ONLY *_translation pending versions in queue (count = 1).
        $translatorQueue = $this->actingAs($translator)
            ->getJson('/api/v1/admin/moderation/versions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pendingTranslationVersion->id);

        expect($translatorQueue->json('data.0.versionable_type'))->toBe('question_translation');

        // Translator attempting to force ?versionable_type=question receives 0 items.
        $this->actingAs($translator)
            ->getJson('/api/v1/admin/moderation/versions?versionable_type=question')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Reviewer, Admin, and SuperAdmin see ALL 3 pending versions (content + translations).
        foreach ([$reviewer, $admin, $superAdmin] as $fullModerator) {
            $this->actingAs($fullModerator)
                ->getJson('/api/v1/admin/moderation/versions')
                ->assertOk()
                ->assertJsonCount(3, 'data');
        }

        // Translator gets 403 on compare, comment, approve, reject, and Inertia studio show for non-translation versions.
        $this->actingAs($translator)
            ->getJson("/api/v1/admin/moderation/versions/{$pendingQuestionContentVersion->id}/compare")
            ->assertForbidden();

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingQuestionContentVersion->id}/comments", [
                'comment_type' => 'general',
                'body' => 'Translator attempting comment on core question metadata.',
            ])
            ->assertForbidden();

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingStepContentVersion->id}/approve")
            ->assertForbidden();

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingQuestionContentVersion->id}/reject", [
                'comment_type' => 'rejection',
                'body' => 'Translator attempting to reject core question metadata.',
            ])
            ->assertForbidden();

        $this->actingAs($translator)
            ->get("/admin/moderation/versions/{$pendingQuestionContentVersion->id}")
            ->assertForbidden();

        // Translator CAN compare, comment on, open Inertia studio, and approve *_translation versions!
        $this->actingAs($translator)
            ->getJson("/api/v1/admin/moderation/versions/{$pendingTranslationVersion->id}/compare")
            ->assertOk()
            ->assertJsonPath('data.version_id', $pendingTranslationVersion->id);

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingTranslationVersion->id}/comments", [
                'comment_type' => 'general',
                'body' => 'Linguistic terminology verified against primary Arabic lexicon.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.comment_type', 'general');

        $this->actingAs($translator)
            ->get('/admin/moderation')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/moderation/index')
                ->has('versions.data', 1)
                ->where('scope.canReviewTranslations', true)
                ->where('scope.canReviewContent', false),
            );

        $this->actingAs($translator)
            ->get("/admin/moderation/versions/{$pendingTranslationVersion->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/moderation/show')
                ->where('diff.version_id', $pendingTranslationVersion->id),
            );

        $this->actingAs($translator)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingTranslationVersion->id}/approve")
            ->assertOk();

        // Reviewer can approve the remaining non-translation versions.
        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$pendingQuestionContentVersion->id}/approve")
            ->assertOk();
    });

    it('filters moderation queue items by versionable_type, language (code or ID), and status across API and Inertia endpoints (US5/AC1)', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create();
        $arTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال عربي للمراجعة',
        ]);
        $enTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'English Question For Review',
        ]);

        $arBase = Version::factory()->forVersionable($arTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $arTranslation->title,
                'body' => $arTranslation->body,
            ],
        ]);
        $arPending = Version::factory()->forVersionable($arTranslation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $arBase->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'تعديل عربي مقترح',
                'body' => $arTranslation->body,
            ],
            'submitted_by' => $contributor->id,
        ]);

        $enBase = Version::factory()->forVersionable($enTranslation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => $enTranslation->title,
                'body' => $enTranslation->body,
            ],
        ]);
        $enPending = Version::factory()->forVersionable($enTranslation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $enBase->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Proposed English Update',
                'body' => $enTranslation->body,
            ],
            'submitted_by' => $contributor->id,
        ]);

        $this->actingAs($reviewer)
            ->getJson('/api/v1/admin/moderation/versions?status=pending&versionable_type=question_translation&language=ar')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $arPending->id);

        $this->actingAs($reviewer)
            ->getJson("/api/v1/admin/moderation/versions?status=pending&versionable_type=question_translation&language_id={$english->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $enPending->id);

        $this->actingAs($reviewer)
            ->getJson('/api/v1/admin/moderation/versions?status=approved&language=en')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $enBase->id);

        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $contributor->id,
            'body' => 'Comment on bilingual question.',
        ]);
        $commentBase = Version::factory()->forVersionable($comment)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['body' => $comment->body],
        ]);
        $commentPending = Version::factory()->forVersionable($comment)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $commentBase->id,
            'snapshot' => ['body' => 'Refined comment on bilingual question.'],
            'submitted_by' => $contributor->id,
        ]);

        $this->actingAs($reviewer)
            ->getJson('/api/v1/admin/moderation/versions?status=pending&versionable_type=comment&language=ar')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $commentPending->id);

        $this->actingAs($reviewer)
            ->getJson('/api/v1/admin/moderation/versions?language=unknown')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($reviewer)
            ->get('/admin/moderation?status=pending&versionable_type=question_translation&language=en')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/moderation/index')
                ->has('versions.data', 1)
                ->where('versions.data.0.id', $enPending->id)
                ->where('filters.status', 'pending')
                ->where('filters.versionable_type', 'question_translation')
                ->where('filters.language', 'en')
                ->has('availableTypes', 9),
            );
    });
});
