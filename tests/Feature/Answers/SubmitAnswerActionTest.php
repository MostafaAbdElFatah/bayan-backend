<?php

declare(strict_types=1);

use App\Features\Answers\Actions\SubmitAnswer;
use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Models\Category;
use App\Features\Languages\Models\Language;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('SubmitAnswer pending community workflow', function (): void {
    it('creates a pending answer with translation, sorted unique categories, ordered methodology steps, Version #1 snapshots, hydrated relations, and reviewer notifications', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $firstCategory = Category::factory()->forAnswers()->create();
        $secondCategory = Category::factory()->forAnswers()->create();
        $question = Question::factory()->approved()->create();

        $contributor = User::factory()->create(['name' => 'Salma Contributor']);
        $contributor->assignRole(RoleName::User->value);

        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $translator = User::factory()->translator()->create();
        $peerContributor = User::factory()->create();
        $peerContributor->assignRole(RoleName::User->value);
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        $answer = (new SubmitAnswer)->handle($contributor, $question, [
            'language_id' => $arabic->id,
            'short_answer' => 'تثبت صحة النسبة بتضافر القرائن التاريخية واللغوية.',
            'detailed_answer' => 'يُجمع بين فحص الإسناد والمقابلة النصية مع المصنفات الثابتة للمؤلف.',
            'category_ids' => [$secondCategory->id, $firstCategory->id, $secondCategory->id],
            'steps' => [
                [
                    'step_order' => 2,
                    'methodology_type' => MethodologyType::Analytical,
                    'name' => 'تحليل القرائن الداخلية',
                    'description' => 'مقارنة الأسلوب والاصطلاحات الداخلية بسائر كتب المؤلف.',
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => (string) MethodologyType::Historical->value,
                    'name' => 'جمع النسخ الخطية المبكرة',
                    'description' => 'توثيق السماعات وتملكات النسخ المعتمدة تاريخياً.',
                ],
            ],
        ]);

        expect($answer->question_id)->toBe($question->id);
        expect($answer->user_id)->toBe($contributor->id);
        expect($answer->status)->toBe(ContentStatus::Pending);
        expect($answer->reviewed_by)->toBeNull();
        expect($answer->reviewed_at)->toBeNull();

        expect($answer->relationLoaded('author'))->toBeTrue();
        expect($answer->author->id)->toBe($contributor->id);
        expect($answer->relationLoaded('translations'))->toBeTrue();
        expect($answer->getRelation('translations'))->toBeInstanceOf(EloquentCollection::class);
        expect($answer->getRelation('translations'))->toHaveCount(1);
        expect($answer->relationLoaded('methodologySteps'))->toBeTrue();
        expect($answer->getRelation('methodologySteps'))->toBeInstanceOf(EloquentCollection::class);

        $hydratedSteps = $answer->getRelation('methodologySteps');
        expect($hydratedSteps)->toHaveCount(2);
        expect($hydratedSteps[0]->step_order)->toBe(1);
        expect($hydratedSteps[1]->step_order)->toBe(2);
        expect($hydratedSteps[0]->relationLoaded('translations'))->toBeTrue();
        expect($hydratedSteps[0]->getRelation('translations'))->toBeInstanceOf(EloquentCollection::class);
        expect($hydratedSteps[0]->getRelation('translations'))->toHaveCount(1);

        $translation = AnswerTranslation::query()
            ->where('answer_id', $answer->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($translation->status)->toBe(ContentStatus::Pending);
        expect($translation->translated_by)->toBe($contributor->id);
        expect($translation->reviewed_by)->toBeNull();
        expect($translation->reviewed_at)->toBeNull();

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
        $secondStepTranslation = ResponseMethodologyStepTranslation::query()
            ->where('step_id', $steps[1]->id)
            ->where('language_id', $arabic->id)
            ->firstOrFail();

        expect($firstStepTranslation->status)->toBe(ContentStatus::Pending);
        expect($firstStepTranslation->translated_by)->toBe($contributor->id);
        expect($secondStepTranslation->status)->toBe(ContentStatus::Pending);

        $expectedCategoryIds = [$firstCategory->id, $secondCategory->id];
        sort($expectedCategoryIds);

        foreach ($expectedCategoryIds as $categoryId) {
            $this->assertDatabaseHas('categorizables', [
                'category_id' => $categoryId,
                'categorizable_type' => 'answer',
                'categorizable_id' => $answer->id,
            ]);
        }

        $answerVersion = Version::query()
            ->where('versionable_type', 'answer')
            ->where('versionable_id', $answer->id)
            ->firstOrFail();

        expect($answerVersion->version_number)->toBe(1);
        expect($answerVersion->base_version_id)->toBeNull();
        expect($answerVersion->status)->toBe(VersionStatus::Pending);
        expect($answerVersion->submitted_by)->toBe($contributor->id);
        expect($answerVersion->reviewed_by)->toBeNull();
        expect($answerVersion->reviewed_at)->toBeNull();
        expect($answerVersion->snapshot)->toBe(['category_ids' => $expectedCategoryIds]);

        $translationVersion = Version::query()
            ->where('versionable_type', 'answer_translation')
            ->where('versionable_id', $translation->id)
            ->firstOrFail();

        expect($translationVersion->version_number)->toBe(1);
        expect($translationVersion->base_version_id)->toBeNull();
        expect($translationVersion->status)->toBe(VersionStatus::Pending);
        expect($translationVersion->snapshot)->toBe([
            'language_id' => $arabic->id,
            'short_answer' => 'تثبت صحة النسبة بتضافر القرائن التاريخية واللغوية.',
            'detailed_answer' => 'يُجمع بين فحص الإسناد والمقابلة النصية مع المصنفات الثابتة للمؤلف.',
        ]);

        $firstStepVersion = Version::query()
            ->where('versionable_type', 'methodology_step')
            ->where('versionable_id', $steps[0]->id)
            ->firstOrFail();
        expect($firstStepVersion->status)->toBe(VersionStatus::Pending);
        expect($firstStepVersion->snapshot)->toBe([
            'methodology_type' => MethodologyType::Historical->value,
            'step_order' => 1,
        ]);

        $firstStepTranslationVersion = Version::query()
            ->where('versionable_type', 'methodology_step_translation')
            ->where('versionable_id', $firstStepTranslation->id)
            ->firstOrFail();
        expect($firstStepTranslationVersion->status)->toBe(VersionStatus::Pending);
        expect($firstStepTranslationVersion->snapshot)->toBe([
            'language_id' => $arabic->id,
            'name' => 'جمع النسخ الخطية المبكرة',
            'description' => 'توثيق السماعات وتملكات النسخ المعتمدة تاريخياً.',
        ]);

        $this->assertDatabaseCount('versions', 6);

        Notification::assertSentTo(
            [$reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'answer'
                && $notification->versionableId === $answer->id
                && $notification->versionNumber === 1
                && $notification->versionId === $answerVersion->id
                && $notification->submittedByName === 'Salma Contributor'
                && $notification->summary === 'تثبت صحة النسبة بتضافر القرائن التاريخية واللغوية.',
        );
        Notification::assertNotSentTo(
            [$contributor, $translator, $peerContributor, $inactiveReviewer],
            SubmissionQueuedForReviewNotification::class,
        );
    });

    it('accepts omitted, empty, or null steps and ignores publish_immediately even for admins', function (): void {
        Notification::fake();

        $english = Language::factory()->english()->default()->create();
        $question = Question::factory()->approved()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $admin = User::factory()->admin()->create();
        $reviewer = User::factory()->reviewer()->create();

        foreach ([
            ['steps' => '__OMIT__'],
            ['steps' => []],
            ['steps' => null],
        ] as $variant) {
            $payload = [
                'language_id' => $english->id,
                'short_answer' => 'Pending summary without methodology steps.',
                'detailed_answer' => 'Detailed explanation awaiting reviewer step decomposition.',
            ];

            if ($variant['steps'] !== '__OMIT__') {
                $payload['steps'] = $variant['steps'];
            }

            $answer = (new SubmitAnswer)->handle($contributor, $question, $payload);

            expect($answer->status)->toBe(ContentStatus::Pending);
            expect($answer->methodologySteps()->count())->toBe(0);
        }

        Notification::fake();

        $adminSubmission = (new SubmitAnswer)->handle($admin, $question, [
            'language_id' => $english->id,
            'short_answer' => 'Admin submission routed through SubmitAnswer.',
            'detailed_answer' => 'Direct publication belongs exclusively to PublishOfficialAnswer.',
            'publish_immediately' => true,
        ]);

        expect($adminSubmission->status)->toBe(ContentStatus::Pending);
        expect($adminSubmission->reviewed_by)->toBeNull();
        expect($adminSubmission->reviewed_at)->toBeNull();

        Notification::assertSentTo($reviewer, SubmissionQueuedForReviewNotification::class);
        Notification::assertNotSentTo($admin, SubmissionQueuedForReviewNotification::class);
    });
});

describe('SubmitAnswer authorization guards and transaction atomicity', function (): void {
    it('enforces create permissions and 404/403 target question availability guards before writing or notifying', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $unprivilegedUser = User::factory()->create();
        $inactiveContributor = User::factory()->inactive()->create();
        $inactiveContributor->assignRole(RoleName::User->value);
        $superAdmin = User::factory()->superAdmin()->create();
        $reviewer = User::factory()->reviewer()->create();

        $approvedQuestion = Question::factory()->approved()->create();
        $thirdPartyPendingQuestion = Question::factory()->pending()->create();
        $ownPendingQuestion = Question::factory()->pending()->create(['user_id' => $contributor->id]);
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestion->delete();

        $payload = [
            'language_id' => $arabic->id,
            'short_answer' => 'ملخص تجريبي لاختبار الصلاحيات.',
            'detailed_answer' => 'تفصيل علمي تجريبي لاختبار منع الكتابة عند رفض التفويض.',
        ];

        foreach ([$unprivilegedUser, $inactiveContributor] as $deniedActor) {
            try {
                (new SubmitAnswer)->handle($deniedActor, $approvedQuestion, $payload);
                $this->fail('Expected AuthorizationException for unauthorized actor.');
            } catch (AuthorizationException $exception) {
                expect($exception->response()?->status())->not->toBe(HttpResponse::HTTP_NOT_FOUND);
            }
        }

        foreach ([$contributor, $superAdmin] as $actor) {
            try {
                (new SubmitAnswer)->handle($actor, $deletedQuestion, $payload);
                $this->fail('Expected 404 AuthorizationException for soft-deleted question.');
            } catch (AuthorizationException $exception) {
                expect($exception->response()?->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
            }
        }

        try {
            (new SubmitAnswer)->handle($contributor, $thirdPartyPendingQuestion, $payload);
            $this->fail('Expected 404 AuthorizationException for third-party pending question.');
        } catch (AuthorizationException $exception) {
            expect($exception->response()?->status())->toBe(HttpResponse::HTTP_NOT_FOUND);
        }

        foreach ([$contributor, $reviewer] as $viewerOfPending) {
            $target = $viewerOfPending->is($contributor) ? $ownPendingQuestion : $thirdPartyPendingQuestion;

            try {
                (new SubmitAnswer)->handle($viewerOfPending, $target, $payload);
                $this->fail('Expected non-404 AuthorizationException for viewable pending question.');
            } catch (AuthorizationException $exception) {
                expect($exception->response()?->status())->not->toBe(HttpResponse::HTTP_NOT_FOUND);
            }
        }

        $this->assertDatabaseCount('answers', 0);
        $this->assertDatabaseCount('versions', 0);
        Notification::assertNothingSent();
    });

    it('rolls back all answer, translation, pivot, step, and version writes and sends zero notifications on constraint failure', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->create();
        $category = Category::factory()->forAnswers()->create();
        $question = Question::factory()->approved()->create();
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        User::factory()->reviewer()->create();

        expect(fn () => (new SubmitAnswer)->handle($contributor, $question, [
            'language_id' => $arabic->id,
            'short_answer' => 'ملخص إجابة لاختبار التراجع الذري.',
            'detailed_answer' => 'تفصيل إجابة لاختبار التراجع الذري الكامل عند تعارض ترتيب الخطوات.',
            'category_ids' => [$category->id],
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Descriptive,
                    'name' => 'خطوة أولى',
                    'description' => 'وصف الخطوة الأولى.',
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Analytical,
                    'name' => 'خطوة مكررة الترتيب',
                    'description' => 'وصف يتسبب في انتهاك قيد التفرد.',
                ],
            ],
        ]))->toThrow(QueryException::class);

        $this->assertDatabaseCount('answers', 0);
        $this->assertDatabaseCount('answer_translations', 0);
        $this->assertDatabaseCount('categorizables', 0);
        $this->assertDatabaseCount('response_methodology_steps', 0);
        $this->assertDatabaseCount('response_methodology_step_translations', 0);
        $this->assertDatabaseCount('versions', 0);
        Notification::assertNothingSent();
    });
});
