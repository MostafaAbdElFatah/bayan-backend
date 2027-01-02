<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Categorizable;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Comments\Models\Comment;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\QuestionTag;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Actions\MergeResolveVersionConflict;
use App\Features\Versioning\Actions\ProposeVersionEdit;
use App\Features\Versioning\Actions\RejectVersion;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\TargetDeletedConflictException;
use App\Features\Versioning\Exceptions\VersionAlreadyReviewedConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use App\Features\Versioning\Policies\VersionPolicy;
use App\Features\Versioning\Services\VersionDiffService;
use App\Features\Versioning\Services\VersionModerationQueueService;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('ModerationStudioController web flows, queue scoping, diff previews, history labels, and contributor submissions', function (): void {
    it('executes web ModerationStudioController approve, reject, merge-resolve, comment, and populated queue flows', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        // Pending initial question & pending initial answer so VersionModerationQueueService::listPendingQuestions/Answers execute fully.
        $pendingInitQ = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingInitQ->id,
            'language_id' => $english->id,
            'title' => 'Initial Pending English Question',
            'body' => 'Detailed pending question body awaiting moderation.',
        ]);

        $publishedQ = Question::factory()->approved()->create(['user_id' => $reviewer->id]);
        $publishedQTrans = QuestionTranslation::factory()->approved()->create([
            'question_id' => $publishedQ->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال منشور للاستوديو',
            'body' => 'متن السؤال المنشور للاستوديو التحريري.',
        ]);

        $pendingInitAnswer = Answer::factory()->pending()->create([
            'question_id' => $publishedQ->id,
            'user_id' => $contributor->id,
        ]);
        AnswerTranslation::factory()->pending()->create([
            'answer_id' => $pendingInitAnswer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'جواب تأسيسي قيد المراجعة',
            'detailed_answer' => 'تفصيل الجواب التأسيسي قيد المراجعة.',
        ]);

        $v1 = Version::factory()->forVersionable($publishedQTrans)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $publishedQTrans->title,
                'body' => $publishedQTrans->body,
            ],
        ]);

        $v2ToApprove = Version::factory()->forVersionable($publishedQTrans)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان معتمد من الويب',
                'body' => $publishedQTrans->body,
            ],
            'submitted_by' => $contributor->id,
        ]);

        $v3StaleToMerge = Version::factory()->forVersionable($publishedQTrans)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان متعارض من المساهم',
                'body' => 'متن موسع مدمج من المساهم.',
            ],
            'submitted_by' => $contributor->id,
        ]);

        // Pending initial translation Version #1 to reject (exercising markInitialPendingTranslationRejectedIfApplicable).
        $pendingNewEnTrans = QuestionTranslation::factory()->pending()->create([
            'question_id' => $publishedQ->id,
            'language_id' => $english->id,
            'title' => 'Draft English Translation',
            'body' => 'Draft English body awaiting translation review.',
            'translated_by' => $contributor->id,
        ]);
        $newTransV1 = Version::factory()->forVersionable($pendingNewEnTrans)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Draft English Translation',
                'body' => 'Draft English body awaiting translation review.',
            ],
            'submitted_by' => $contributor->id,
        ]);

        // 1. Render populated Inertia `/admin/moderation` queue + test queue service branches for unprivileged actor.
        $queueService = app(VersionModerationQueueService::class);
        expect($queueService->paginateScopedVersions($contributor, 15)->total())->toBe(0)
            ->and($queueService->listPendingQuestions($contributor, $arabic->id))->toBe([])
            ->and($queueService->listPendingAnswers($contributor, $arabic->id))->toBe([]);

        $this->actingAs($reviewer)
            ->get('/admin/moderation?versionable_type=question_translation&status=pending')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/moderation/index')
                ->has('pendingQuestions', 1)
                ->has('pendingAnswers', 1),
            );

        // 2. Web storeComment, approve, reject (initial translation V1), and mergeResolve routes.
        $this->actingAs($reviewer)
            ->post("/admin/moderation/versions/{$v2ToApprove->id}/comments", [
                'comment_type' => 'general',
                'body' => 'Editorial verification completed via Studio web action.',
            ])
            ->assertRedirect("/admin/moderation/versions/{$v2ToApprove->id}");

        $this->actingAs($reviewer)
            ->post("/admin/moderation/versions/{$v2ToApprove->id}/approve")
            ->assertRedirect("/admin/moderation/versions/{$v2ToApprove->id}");

        expect($v2ToApprove->fresh()?->status)->toBe(VersionStatus::Approved);

        // Re-approving or rejecting an already-approved Version throws 409 VERSION_NOT_PENDING.
        $alreadyReviewedEx = new VersionAlreadyReviewedConflictException($v2ToApprove->id, 'approved');
        expect($alreadyReviewedEx->errorCode())->toBe('VERSION_NOT_PENDING')
            ->and($alreadyReviewedEx->context())->toMatchArray([
                'error_code' => 'VERSION_NOT_PENDING',
                'version_id' => $v2ToApprove->id,
                'current_status' => 'approved',
            ]);

        $targetDeletedEx = new TargetDeletedConflictException($v2ToApprove->id, 'question_translation', $publishedQTrans->id);
        expect($targetDeletedEx->context())->toMatchArray([
            'error_code' => 'TARGET_DELETED',
            'version_id' => $v2ToApprove->id,
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v2ToApprove->id}/approve")
            ->assertConflict()
            ->assertJsonPath('code', 'VERSION_NOT_PENDING');

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v2ToApprove->id}/reject", [
                'comment_type' => 'rejection',
                'body' => 'Attempting to reject an already-approved version.',
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'VERSION_NOT_PENDING');

        // Reject initial pending translation Version #1 via web route -> marks QuestionTranslation Rejected!
        $this->actingAs($reviewer)
            ->post("/admin/moderation/versions/{$newTransV1->id}/reject", [
                'comment_type' => 'rejection',
                'body' => 'Terminology needs complete re-translation before publication.',
            ])
            ->assertRedirect("/admin/moderation/versions/{$newTransV1->id}");

        expect($pendingNewEnTrans->fresh()?->status)->toBe(ContentStatus::Rejected);

        // Merge-resolve stale V3 via web route -> redirects to newly created V4!
        $this->actingAs($reviewer)
            ->post("/admin/moderation/versions/{$v3StaleToMerge->id}/merge-resolve", [
                'snapshot' => [
                    'language_id' => $arabic->id,
                    'title' => 'عنوان معتمد من الويب',
                    'body' => 'متن موسع مدمج من المساهم.',
                ],
                'comment_type' => 'change_request',
                'body' => 'Merged your expanded body into the latest approved title.',
            ])
            ->assertRedirect();

        expect($v3StaleToMerge->fresh()?->status)->toBe(VersionStatus::Rejected)
            ->and($publishedQTrans->fresh()?->body)->toBe('متن موسع مدمج من المساهم.');
    });

    it('covers VersionDiffService answer-graph previews, VersionHistoryService labels, ContributorSubmissionsService feedback, and web contributor routes', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $admin = User::factory()->admin()->create();

        // Web contributor immediate-approved question creation by admin + web contributor answer & delete routes.
        $this->actingAs($admin)
            ->post('/questions', [
                'language_id' => $arabic->id,
                'title' => 'سؤال رسمي منشور عبر الويب',
                'body' => 'متن سؤال رسمي منشور مباشرة عبر متحكم الويب.',
                'publish_immediately' => true,
            ])
            ->assertRedirect();

        $publishedQ = Question::query()->latest('id')->firstOrFail();

        $this->actingAs($contributor)
            ->post("/questions/{$publishedQ->id}/answers", [
                'language_id' => $arabic->id,
                'short_answer' => 'إجابة مساهم عبر الويب',
                'detailed_answer' => 'تفصيل إجابة المساهم عبر مسار الويب.',
            ])
            ->assertRedirect("/questions/{$publishedQ->id}");

        $contributorAnswer = Answer::query()->where('user_id', $contributor->id)->firstOrFail();

        // Seed Version #1 + reviewer VersionComment on contributor's question and answer to exercise ContributorSubmissionsService feedback mapping!
        $contribQuestion = Question::factory()->rejected()->create([
            'user_id' => $contributor->id,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);
        QuestionTranslation::factory()->rejected()->create([
            'question_id' => $contribQuestion->id,
            'language_id' => $arabic->id,
            'title' => 'سؤال مرفوض مع ملاحظة',
        ]);
        $contribQV1 = Version::factory()->forVersionable($contribQuestion)->rejected()->create([
            'version_number' => 1,
            'submitted_by' => $contributor->id,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ]);
        VersionComment::factory()->rejection()->create([
            'version_id' => $contribQV1->id,
            'user_id' => $admin->id,
            'body' => 'السؤال مكرر في الموسوعة.',
        ]);

        $contribAV1 = Version::query()
            ->where('versionable_type', 'answer')
            ->where('versionable_id', $contributorAnswer->id)
            ->firstOrFail();
        VersionComment::factory()->changeRequest()->create([
            'version_id' => $contribAV1->id,
            'user_id' => $admin->id,
            'body' => 'يرجى إضافة خطوة منهجية موثقة.',
        ]);

        $submissionsJson = $this->actingAs($contributor)
            ->getJson('/api/v1/me/submissions')
            ->assertOk();

        expect($submissionsJson->json('data.questions.0.feedback.0.body'))->toBe('السؤال مكرر في الموسوعة.')
            ->and($submissionsJson->json('data.answers.0.feedback.0.body'))->toBe('يرجى إضافة خطوة منهجية موثقة.');

        // Delete contributor's pending answer & unanswered question over web routes.
        $this->actingAs($contributor)
            ->delete("/answers/{$contributorAnswer->id}")
            ->assertRedirect();

        $unansweredQ = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        $this->actingAs($contributor)
            ->delete("/questions/{$unansweredQ->id}")
            ->assertRedirect('/questions');

        // Exercise VersionDiffService across answer, answer_translation, methodology_step, and methodology_step_translation.
        $approvedAnswer = Answer::factory()->approved()->create(['question_id' => $publishedQ->id, 'user_id' => $admin->id]);
        $approvedAnswerTrans = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $approvedAnswer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'خلاصة معتمدة',
            'detailed_answer' => 'تفصيل معتمد',
            'translated_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $approvedAnswer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 1,
        ]);
        $stepTransAr = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'خطوة تحليلية',
            'description' => 'وصف الخطوة التحليلية.',
            'translated_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);
        $stepTransEn = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $english->id,
            'name' => 'Analytical Step',
            'description' => 'Analytical step description.',
            'translated_by' => $contributor->id,
        ]);

        $diffService = app(VersionDiffService::class);

        $answerVersion = Version::factory()->forVersionable($approvedAnswer)->pending()->create([
            'version_number' => 2,
            'snapshot' => ['category_ids' => []],
        ]);
        $stepVersion = Version::factory()->forVersionable($step)->pending()->create([
            'version_number' => 2,
            'snapshot' => ['methodology_type' => 4, 'step_order' => 1],
        ]);
        $stepTransArVersion = Version::factory()->forVersionable($stepTransAr)->pending()->create([
            'version_number' => 2,
            'snapshot' => ['language_id' => $arabic->id, 'name' => 'خطوة محدثة', 'description' => 'وصف محدث'],
        ]);
        $stepTransEnVersion = Version::factory()->forVersionable($stepTransEn)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => ['language_id' => $english->id, 'name' => 'Analytical Step', 'description' => 'Analytical step description.'],
        ]);

        expect($diffService->compare($answerVersion)->answerMissingRequirements)->toBe([])
            ->and($diffService->compare($stepVersion)->answerMissingRequirements)->toBe([])
            ->and($diffService->compare($stepTransArVersion)->answerMissingRequirements)->toBe([])
            ->and($diffService->compare($stepTransEnVersion)->answerMissingRequirements)->toBe([]);

        // Exercise VersionHistoryService (/versions/{type}/{id}) across answer_translation, methodology_step, methodology_step_translation, category_translation, tag_translation, and >120-char comment.
        $category = Category::factory()->forQuestions()->create();
        $catTrans = CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'name' => 'تصنيف معرفي',
            'translated_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);
        $tag = Tag::factory()->create();
        $tagTrans = TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'name' => 'وسم معرفي',
            'translated_by' => $admin->id,
            'reviewed_by' => $admin->id,
        ]);
        $longComment = Comment::factory()->create([
            'question_id' => $publishedQ->id,
            'user_id' => $contributor->id,
            'body' => str_repeat('تعليق مطول لاختبار الاقتطاع في سجل المراجعات ', 5),
        ]);

        foreach ([
            ['answer_translation', $approvedAnswerTrans->id],
            ['methodology_step', $step->id],
            ['methodology_step_translation', $stepTransAr->id],
            ['category_translation', $catTrans->id],
            ['tag_translation', $tagTrans->id],
            ['comment', $longComment->id],
        ] as [$morphAlias, $targetId]) {
            $this->actingAs($admin)
                ->get("/versions/{$morphAlias}/{$targetId}")
                ->assertOk();
        }

        // Exercise model relation methods & Version::normalizeSnapshotAttributes / fillVersionable + policy guard branches.
        expect($approvedAnswerTrans->answer())->toBeInstanceOf(BelongsTo::class)
            ->and($approvedAnswerTrans->translator())->toBeInstanceOf(BelongsTo::class)
            ->and($approvedAnswerTrans->reviewer())->toBeInstanceOf(BelongsTo::class)
            ->and($stepTransAr->step())->toBeInstanceOf(BelongsTo::class)
            ->and($stepTransAr->translator())->toBeInstanceOf(BelongsTo::class)
            ->and($stepTransAr->reviewer())->toBeInstanceOf(BelongsTo::class)
            ->and($catTrans->category())->toBeInstanceOf(BelongsTo::class)
            ->and($catTrans->language())->toBeInstanceOf(BelongsTo::class)
            ->and($catTrans->translator())->toBeInstanceOf(BelongsTo::class)
            ->and($catTrans->reviewer())->toBeInstanceOf(BelongsTo::class)
            ->and($tagTrans->tag())->toBeInstanceOf(BelongsTo::class)
            ->and($tagTrans->translator())->toBeInstanceOf(BelongsTo::class)
            ->and($tagTrans->reviewer())->toBeInstanceOf(BelongsTo::class)
            ->and((new Categorizable)->category())->toBeInstanceOf(BelongsTo::class)
            ->and((new QuestionTag)->question())->toBeInstanceOf(BelongsTo::class)
            ->and((new QuestionTag)->tag())->toBeInstanceOf(BelongsTo::class);

        $normalized = Version::normalizeSnapshotAttributes([
            'status' => 'approved',
            'direction' => 'rtl',
            'methodology_type' => 'analytical',
            'comment_type' => 'rejection',
            'type' => 'question',
        ], 'category');

        expect($normalized)->toMatchArray([
            'status' => ContentStatus::Approved->value,
            'direction' => TextDirection::Rtl->value,
            'methodology_type' => MethodologyType::Analytical->value,
            'comment_type' => VersionCommentType::Rejection->value,
            'type' => CategoryType::Question->value,
        ]);

        $filledTarget = $stepVersion->fillVersionable(new ResponseMethodologyStep);
        expect($filledTarget->step_order)->toBe(1);

        // Policy & Action guard edge checks
        $policy = new VersionPolicy;
        expect($policy->viewHistory($contributor, $stepVersion))->toBeTrue()
            ->and($policy->propose($contributor, null, true))->toBeTrue()
            ->and($policy->propose($contributor, null, false))->toBeTrue()
            ->and($policy->propose($contributor, 'question', true))->toBeFalse()
            ->and($policy->review($contributor, null))->toBeFalse();

        expect(fn () => app(RejectVersion::class)->handle($admin, $stepVersion, VersionCommentType::General, 'Valid length comment'))
            ->toThrow(ValidationException::class);

        expect(fn () => app(RejectVersion::class)->handle($admin, $stepVersion, VersionCommentType::Rejection, 'short'))
            ->toThrow(ValidationException::class);

        expect(fn () => app(ProposeVersionEdit::class)->handle(
            $contributor,
            VersionSnapshotSchema::normalize('question', ['category_ids' => [], 'tag_ids' => []]),
        ))->toThrow(InvalidArgumentException::class);

        expect(fn () => app(MergeResolveVersionConflict::class)->handle(
            $admin,
            $stepVersion,
            VersionSnapshotSchema::normalize('question', ['category_ids' => [], 'tag_ids' => []]),
            'Mismatched schema type test note.',
        ))->toThrow(InvalidArgumentException::class);
    });
});
