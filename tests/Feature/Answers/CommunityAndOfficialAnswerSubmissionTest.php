<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

describe('Community pending answer submission and isolation', function (): void {
    it('returns 401 when an unauthenticated guest posts to POST /api/v1/questions/{question}/answers', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $response = $this->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $arabic->id,
            'short_answer' => 'ملخص إجابة تجريبية من زائر غير مسجل.',
            'detailed_answer' => 'تفصيل إجابة تجريبية للتحقق من رفض طلبات الضيوف غير المصادق عليهم.',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('answers', 0);
    });

    it('returns 403 when an authenticated user lacks answers.submit and answers.publish permissions', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        $unprivilegedUser = User::factory()->create();

        $response = $this->actingAs($unprivilegedUser)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $arabic->id,
            'short_answer' => 'محاولة إرسال إجابة بدون صلاحية.',
            'detailed_answer' => 'تفصيل إجابة علمية كاملة من حساب يفتقر إلى صلاحية إرسال الإجابات.',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('answers', 0);
    });

    it('returns 404 when attempting to submit an answer to a soft-deleted or third-party unapproved question', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $pendingThirdPartyQuestion = Question::factory()->pending()->create();

        $payload = [
            'language_id' => $arabic->id,
            'short_answer' => 'ملخص إجابة على سؤال غير متاح.',
            'detailed_answer' => 'تفصيل إجابة علمية للتحقق من عدم تسريب وجود الأسئلة غير المنشورة.',
        ];

        $this->actingAs($contributor)
            ->postJson("/api/v1/questions/{$deletedQuestion->id}/answers", $payload)
            ->assertNotFound();

        $this->actingAs($contributor)
            ->postJson("/api/v1/questions/{$pendingThirdPartyQuestion->id}/answers", $payload)
            ->assertNotFound();

        $this->assertDatabaseCount('answers', 0);
    });

    it('records a pending community answer with optional methodology steps, Version #1 snapshots, and reviewer notifications while isolating it from public discovery', function (): void {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $arabic = Language::factory()->arabic()->default()->create();
        $answerCategory = Category::factory()->forAnswers()->create(['slug' => 'textual-criticism']);
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'كيف يوثق الباحث نسبة المخطوط إلى مؤلفه؟',
            'body' => 'نرجو بيان المنهج العلمي في التحقق من صحة نسبة المخطوطات التاريخية.',
        ]);

        $contributor = User::factory()->create(['name' => 'Bilal Researcher']);
        $contributor->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        $response = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $arabic->id,
            'short_answer' => 'تثبت نسبة المخطوط بتضافر السماعات المتصلة ومقابلة النسخ المعتمدة.',
            'detailed_answer' => 'يعتمد التحقيق على فحص قيود السماع والإجازة ومطابقة أسلوب المؤلف [Ref: قواعد تحقيق التراث ص48] مع مصنفاته الأخرى.',
            'category_ids' => [$answerCategory->id],
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Historical->value,
                    'name' => 'فحص السماعات والنسخ الخطية',
                    'description' => 'جمع النسخ الخطية المبكرة وتوثيق تملكاتها وسماعاتها التاريخية.',
                ],
                [
                    'step_order' => 2,
                    'methodology_type' => MethodologyType::Analytical->value,
                    'name' => 'تحليل الإحالات الداخلية',
                    'description' => 'مقارنة الإحالات الداخلية بمؤلفات المصنف الثابتة عنه.',
                ],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Pending->wireValue())
            ->assertJsonPath('data.author.id', $contributor->id);

        $answer = Answer::query()->firstOrFail();

        expect($answer->question_id)->toBe($question->id);
        expect($answer->user_id)->toBe($contributor->id);
        expect($answer->status)->toBe(ContentStatus::Pending);
        expect($answer->reviewed_by)->toBeNull();
        expect($answer->reviewed_at)->toBeNull();

        $translation = AnswerTranslation::query()
            ->where('answer_id', $answer->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($translation->status)->toBe(ContentStatus::Pending);
        expect($translation->translated_by)->toBe($contributor->id);
        expect($translation->reviewed_by)->toBeNull();

        $steps = ResponseMethodologyStep::query()
            ->where('answer_id', $answer->id)
            ->orderBy('step_order')
            ->get();

        expect($steps)->toHaveCount(2);
        expect($steps[0]->methodology_type)->toBe(MethodologyType::Historical);
        expect($steps[1]->methodology_type)->toBe(MethodologyType::Analytical);

        $firstStepTranslation = ResponseMethodologyStepTranslation::query()
            ->where('step_id', $steps[0]->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($firstStepTranslation->status)->toBe(ContentStatus::Pending);
        expect($firstStepTranslation->translated_by)->toBe($contributor->id);

        $this->assertDatabaseHas('categorizables', [
            'category_id' => $answerCategory->id,
            'categorizable_type' => 'answer',
            'categorizable_id' => $answer->id,
        ]);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'answer',
            'versionable_id' => $answer->id,
            'version_number' => 1,
            'base_version_id' => null,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
        ]);
        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'answer_translation',
            'versionable_id' => $translation->id,
            'version_number' => 1,
            'base_version_id' => null,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
        ]);

        Notification::assertSentTo(
            [$reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $answer->id
                && $notification->versionNumber === 1,
        );
        Notification::assertNotSentTo(
            [$contributor, $translator, $peerContributor, $inactiveReviewer],
            SubmissionQueuedForReviewNotification::class,
        );

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertJsonCount(0, 'data.answers');

        $this->getJson('/api/v1/search?q=السماعات&lang=ar')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    });

    it('allows contributors to submit an initial pending answer with zero methodology steps per Clarification Q5', function (): void {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $english = Language::factory()->english()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
        ]);

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $response = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $english->id,
            'short_answer' => 'Concise community summary submitted without steps for editorial refinement.',
            'detailed_answer' => 'Detailed community explanation referencing [Ref: Primary Manuscript f.12r] awaiting reviewer step decomposition.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Pending->wireValue());

        $answer = Answer::query()->firstOrFail();

        expect($answer->status)->toBe(ContentStatus::Pending);
        expect($answer->methodologySteps()->count())->toBe(0);
    });
});

describe('Direct official answer publication, validation rules, soft-deletion, and submission tracking', function (): void {
    it('ignores publish_immediately for regular contributors while allowing answers.publish actors to publish complete official answers directly', function (): void {
        Notification::fake();
        $this->seed(RoleAndPermissionSeeder::class);

        $english = Language::factory()->english()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'What distinguishes inductive from deductive proof?',
            'body' => 'Clarify the epistemological distinction between inductive generalization and deductive entailment.',
        ]);

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $admin = User::factory()->admin()->create();

        $stepsPayload = [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Comparative->value,
                'name' => 'Contrast inferential structure',
                'description' => 'Compare necessary truth preservation in deduction with probabilistic support in induction.',
            ],
        ];

        $contributorResponse = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $english->id,
            'short_answer' => 'Contributor summary attempting direct publication without answers.publish.',
            'detailed_answer' => 'Detailed contributor explanation attempting to bypass moderation.',
            'publish_immediately' => true,
            'steps' => $stepsPayload,
        ]);

        $contributorResponse->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Pending->wireValue());

        $contributorAnswer = Answer::query()->where('user_id', $contributor->id)->firstOrFail();
        expect($contributorAnswer->status)->toBe(ContentStatus::Pending);
        expect($contributorAnswer->reviewed_by)->toBeNull();

        Notification::fake();

        $adminResponse = $this->actingAs($admin)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $english->id,
            'short_answer' => 'Deduction preserves truth necessarily; induction generalizes from observed instances.',
            'detailed_answer' => 'In deductive inference the conclusion follows necessarily from premises [Ref: Organon I.1], whereas inductive reasoning projects patterns across sampled evidence.',
            'publish_immediately' => true,
            'steps' => $stepsPayload,
        ]);

        $adminResponse->assertCreated()
            ->assertJsonPath('data.status', ContentStatus::Approved->wireValue());

        $officialAnswer = Answer::query()->where('user_id', $admin->id)->firstOrFail();
        $officialTranslation = AnswerTranslation::query()->where('answer_id', $officialAnswer->id)->firstOrFail();

        expect($officialAnswer->status)->toBe(ContentStatus::Approved);
        expect($officialAnswer->reviewed_by)->toBe($admin->id);
        expect($officialAnswer->reviewed_at)->not->toBeNull();
        expect($officialTranslation->status)->toBe(ContentStatus::Approved);
        expect($officialTranslation->reviewed_by)->toBe($admin->id);

        $this->assertDatabaseHas('versions', [
            'versionable_type' => 'answer_translation',
            'versionable_id' => $officialTranslation->id,
            'version_number' => 1,
            'status' => VersionStatus::Approved->value,
            'reviewed_by' => $admin->id,
        ]);

        Notification::assertNothingSent();

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/questions/{$question->id}?lang=en")
            ->assertOk()
            ->assertJsonCount(1, 'data.answers')
            ->assertJsonPath('data.answers.0.id', $officialAnswer->id);
    });

    it('returns 422 on invalid answer fields, question-typed categories, duplicate step_order, out-of-range methodology_type, or privilege injection', function (): void {
        $this->seed(RoleAndPermissionSeeder::class);

        $activeLanguage = Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $questionCategory = Category::factory()->forQuestions()->create(['slug' => 'question-only-cat']);
        $question = Question::factory()->approved()->create();
        $otherUser = User::factory()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);

        $invalidResponse = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $inactiveLanguage->id,
            'short_answer' => '',
            'detailed_answer' => '',
            'category_ids' => [$questionCategory->id],
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => 99,
                    'name' => 'Invalid type step',
                    'description' => 'Step with methodology_type outside 1..7.',
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Descriptive->value,
                    'name' => 'Duplicate order step',
                    'description' => 'Step duplicating step_order 1.',
                ],
            ],
        ]);

        $invalidResponse->assertUnprocessable()
            ->assertJsonValidationErrors([
                'language_id',
                'short_answer',
                'detailed_answer',
                'category_ids.0',
            ]);

        $prohibitedResponse = $this->actingAs($contributor)->postJson("/api/v1/questions/{$question->id}/answers", [
            'language_id' => $activeLanguage->id,
            'short_answer' => 'Valid short answer summary.',
            'detailed_answer' => 'Valid detailed scholarly explanation attempting privilege injection.',
            'user_id' => $otherUser->id,
            'status' => ContentStatus::Approved->wireValue(),
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::AnswersPublish->value],
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
        ]);

        $prohibitedResponse->assertUnprocessable()
            ->assertJsonValidationErrors([
                'user_id',
                'status',
                'role',
                'roles',
                'permissions',
                'reviewed_by',
                'reviewed_at',
            ]);

        $this->assertDatabaseCount('answers', 0);
    });

    it('enforces unapproved-owner and answers.moderate rules on DELETE /api/v1/answers/{answer} and exposes contributor submissions on API and Inertia routes', function (): void {
        Notification::fake();
        config()->set('inertia.testing.ensure_pages_exist', false);

        $this->seed(RoleAndPermissionSeeder::class);
        $arabic = Language::factory()->arabic()->default()->create();
        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);

        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $intruder = User::factory()->create();
        $intruder->assignRole(RoleName::User->value);

        $moderator = User::factory()->reviewer()->create();

        $pendingAnswer = Answer::factory()->pending()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
        ]);
        $pendingVersion = Version::factory()->forVersionable($pendingAnswer)->pending()->create([
            'submitted_by' => $author->id,
        ]);

        $approvedAnswer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $author->id,
        ]);

        $this->actingAs($intruder)
            ->deleteJson("/api/v1/answers/{$pendingAnswer->id}")
            ->assertForbidden();

        $this->actingAs($author)
            ->deleteJson("/api/v1/answers/{$pendingAnswer->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('answers', ['id' => $pendingAnswer->id]);
        $this->assertModelExists($pendingVersion);

        $this->actingAs($author)
            ->deleteJson("/api/v1/answers/{$approvedAnswer->id}")
            ->assertForbidden();

        $this->actingAs($moderator)
            ->deleteJson("/api/v1/answers/{$approvedAnswer->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('answers', ['id' => $approvedAnswer->id]);

        $this->actingAs($author)
            ->post("/questions/{$question->id}/answers", [
                'language_id' => $arabic->id,
                'short_answer' => 'إجابة مرسلة عبر واجهة الويب.',
                'detailed_answer' => 'تفصيل إجابة مرسلة عبر مسار الويب للتحقق من متتبع المساهمات.',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->actingAs($author)
            ->getJson('/api/v1/me/submissions')
            ->assertOk()
            ->assertJsonStructure(['data' => ['questions', 'answers', 'versions']]);

        $this->actingAs($author)
            ->get('/my/submissions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('submissions/index')
                ->has('questions')
                ->has('answers')
                ->has('versions'),
            );
    });
});
