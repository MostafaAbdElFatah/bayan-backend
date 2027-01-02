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
use App\Features\Versioning\Notifications\SubmissionQueuedForReviewNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\PermissionName;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

/**
 * Seed an approved versionable target and its Version #1 approved snapshot for each of the 9 morph aliases.
 *
 * @return array{
 *     target: Model,
 *     baseVersion: Version,
 *     proposedSnapshot: array<string, mixed>,
 *     assertLiveUnchanged: Closure(): void,
 * }
 */
function seedVersionableProposalTarget(
    string $versionableType,
    Language $arabic,
    User $author,
): array {
    $questionCategory = Category::factory()->forQuestions()->create();
    $proposedQuestionCategory = Category::factory()->forQuestions()->create();
    $answerCategory = Category::factory()->forAnswers()->create();
    $proposedAnswerCategory = Category::factory()->forAnswers()->create();
    $tag = Tag::factory()->create();
    $proposedTag = Tag::factory()->create();

    $question = Question::factory()->approved()->create(['user_id' => $author->id]);
    $question->categories()->attach($questionCategory->id);
    $question->tags()->attach($tag->id);

    $questionTranslation = QuestionTranslation::factory()->approved()->create([
        'question_id' => $question->id,
        'language_id' => $arabic->id,
        'title' => 'Original Published Question Title',
        'body' => 'Original published question body content for non-destructive test verification.',
        'translated_by' => $author->id,
    ]);

    $answer = Answer::factory()->approved()->create([
        'question_id' => $question->id,
        'user_id' => $author->id,
    ]);
    $answer->categories()->attach($answerCategory->id);

    $answerTranslation = AnswerTranslation::factory()->approved()->create([
        'answer_id' => $answer->id,
        'language_id' => $arabic->id,
        'short_answer' => 'Original published short answer.',
        'detailed_answer' => 'Original published detailed explanation [Ref: Original Source p. 1].',
        'translated_by' => $author->id,
    ]);

    $step = ResponseMethodologyStep::factory()->create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Descriptive,
        'step_order' => 1,
    ]);

    $stepTranslation = ResponseMethodologyStepTranslation::factory()->approved()->create([
        'step_id' => $step->id,
        'language_id' => $arabic->id,
        'name' => 'Original Step Name',
        'description' => 'Original step description.',
        'translated_by' => $author->id,
    ]);

    $comment = Comment::factory()->create([
        'question_id' => $question->id,
        'user_id' => $author->id,
        'body' => 'Original published comment body.',
    ]);

    $categoryTranslation = CategoryTranslation::factory()->approved()->create([
        'category_id' => $questionCategory->id,
        'language_id' => $arabic->id,
        'name' => 'Original Category Name',
        'description' => 'Original category description.',
        'translated_by' => $author->id,
    ]);

    $tagTranslation = TagTranslation::factory()->approved()->create([
        'tag_id' => $tag->id,
        'language_id' => $arabic->id,
        'name' => 'Original Tag Name',
        'translated_by' => $author->id,
    ]);

    [$target, $initialSnapshot, $proposedSnapshot, $assertLiveUnchanged] = match ($versionableType) {
        'question' => [
            $question,
            ['category_ids' => [$questionCategory->id], 'tag_ids' => [$tag->id]],
            ['category_ids' => [$proposedQuestionCategory->id], 'tag_ids' => [$proposedTag->id]],
            static function () use ($question, $questionCategory, $tag): void {
                expect($question->categories()->pluck('categories.id')->all())->toBe([$questionCategory->id]);
                expect($question->tags()->pluck('tags.id')->all())->toBe([$tag->id]);
            },
        ],
        'question_translation' => [
            $questionTranslation,
            [
                'language_id' => $arabic->id,
                'title' => $questionTranslation->title,
                'body' => $questionTranslation->body,
            ],
            [
                'language_id' => $arabic->id,
                'title' => 'Proposed Updated Question Title',
                'body' => 'Proposed updated question body with citations and clearer phrasing.',
            ],
            static function () use ($questionTranslation): void {
                $fresh = $questionTranslation->fresh();
                expect($fresh?->title)->toBe('Original Published Question Title');
                expect($fresh?->body)->toBe('Original published question body content for non-destructive test verification.');
            },
        ],
        'answer' => [
            $answer,
            ['category_ids' => [$answerCategory->id]],
            ['category_ids' => [$proposedAnswerCategory->id]],
            static function () use ($answer, $answerCategory): void {
                expect($answer->categories()->pluck('categories.id')->all())->toBe([$answerCategory->id]);
            },
        ],
        'answer_translation' => [
            $answerTranslation,
            [
                'language_id' => $arabic->id,
                'short_answer' => $answerTranslation->short_answer,
                'detailed_answer' => $answerTranslation->detailed_answer,
            ],
            [
                'language_id' => $arabic->id,
                'short_answer' => 'Proposed refined short answer.',
                'detailed_answer' => 'Proposed refined detailed proof [Ref: Primary Source p. 12].',
            ],
            static function () use ($answerTranslation): void {
                $fresh = $answerTranslation->fresh();
                expect($fresh?->short_answer)->toBe('Original published short answer.');
                expect($fresh?->detailed_answer)->toBe('Original published detailed explanation [Ref: Original Source p. 1].');
            },
        ],
        'methodology_step' => [
            $step,
            [
                'methodology_type' => MethodologyType::Descriptive->value,
                'step_order' => 1,
            ],
            [
                'methodology_type' => MethodologyType::Deductive->value,
                'step_order' => 2,
            ],
            static function () use ($step): void {
                $fresh = $step->fresh();
                expect($fresh?->methodology_type)->toBe(MethodologyType::Descriptive);
                expect($fresh?->step_order)->toBe(1);
            },
        ],
        'methodology_step_translation' => [
            $stepTranslation,
            [
                'language_id' => $arabic->id,
                'name' => $stepTranslation->name,
                'description' => $stepTranslation->description,
            ],
            [
                'language_id' => $arabic->id,
                'name' => 'Proposed Updated Step Name',
                'description' => 'Proposed updated step reasoning and evidence.',
            ],
            static function () use ($stepTranslation): void {
                $fresh = $stepTranslation->fresh();
                expect($fresh?->name)->toBe('Original Step Name');
                expect($fresh?->description)->toBe('Original step description.');
            },
        ],
        'comment' => [
            $comment,
            ['body' => $comment->body],
            ['body' => 'Proposed refined scholarly comment text.'],
            static function () use ($comment): void {
                expect($comment->fresh()?->body)->toBe('Original published comment body.');
            },
        ],
        'category_translation' => [
            $categoryTranslation,
            [
                'language_id' => $arabic->id,
                'name' => $categoryTranslation->name,
                'description' => $categoryTranslation->description,
            ],
            [
                'language_id' => $arabic->id,
                'name' => 'Proposed Category Name',
                'description' => 'Proposed category overview description.',
            ],
            static function () use ($categoryTranslation): void {
                $fresh = $categoryTranslation->fresh();
                expect($fresh?->name)->toBe('Original Category Name');
                expect($fresh?->description)->toBe('Original category description.');
            },
        ],
        'tag_translation' => [
            $tagTranslation,
            [
                'language_id' => $arabic->id,
                'name' => $tagTranslation->name,
            ],
            [
                'language_id' => $arabic->id,
                'name' => 'Proposed Updated Tag Name',
            ],
            static function () use ($tagTranslation): void {
                expect($tagTranslation->fresh()?->name)->toBe('Original Tag Name');
            },
        ],
        default => throw new InvalidArgumentException("Unsupported versionable type [{$versionableType}]."),
    };

    $baseVersion = Version::factory()
        ->forVersionable($target)
        ->approved()
        ->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => $initialSnapshot,
            'submitted_by' => $author->id,
        ]);

    return [
        'target' => $target,
        'baseVersion' => $baseVersion,
        'proposedSnapshot' => $proposedSnapshot,
        'assertLiveUnchanged' => $assertLiveUnchanged,
    ];
}

describe('Version proposal authentication and authorization boundaries', function (): void {
    it('returns 401 for unauthenticated guests and 403 for users lacking versions.propose and translations.submit', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $baseVersion = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $translation->title,
                'body' => $translation->body,
            ],
        ]);

        $payload = [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $baseVersion->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Unauthorized Edit Proposal',
                'body' => 'Body attempting unauthorized version proposal submission.',
            ],
        ];

        $this->postJson('/api/v1/versions', $payload)
            ->assertUnauthorized();

        $unprivilegedUser = User::factory()->create();

        $this->actingAs($unprivilegedUser)
            ->postJson('/api/v1/versions', $payload)
            ->assertForbidden();

        $this->assertDatabaseCount('versions', 1);
    });
});

describe('Non-destructive edit proposals across all 9 versionable morph aliases', function (): void {
    it('creates a pending Version #2 linked to base_version_id without mutating the live entity and notifies matching reviewers', function (string $versionableType): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $author = User::factory()->create();
        $author->assignRole(RoleName::User->value);

        $contributor = User::factory()->create(['name' => 'Proposer Zayd']);
        $contributor->assignRole(RoleName::User->value);

        $peerUser = User::factory()->create();
        $peerUser->assignRole(RoleName::User->value);

        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $inactiveReviewer = User::factory()->reviewer()->inactive()->create();

        [
            'target' => $target,
            'baseVersion' => $baseVersion,
            'proposedSnapshot' => $proposedSnapshot,
            'assertLiveUnchanged' => $assertLiveUnchanged,
        ] = seedVersionableProposalTarget($versionableType, $arabic, $author);

        $response = $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => $versionableType,
            'versionable_id' => $target->getKey(),
            'base_version_id' => $baseVersion->id,
            'snapshot' => $proposedSnapshot,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.versionable_type', $versionableType)
            ->assertJsonPath('data.versionable_id', $target->getKey())
            ->assertJsonPath('data.version_number', 2)
            ->assertJsonPath('data.base_version_id', $baseVersion->id)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue());

        $assertLiveUnchanged();

        $this->assertDatabaseHas('versions', [
            'versionable_type' => $versionableType,
            'versionable_id' => $target->getKey(),
            'version_number' => 2,
            'base_version_id' => $baseVersion->id,
            'status' => VersionStatus::Pending->value,
            'submitted_by' => $contributor->id,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);

        if (str_ends_with($versionableType, '_translation')) {
            Notification::assertSentTo(
                [$translator, $reviewer, $admin, $superAdmin],
                SubmissionQueuedForReviewNotification::class,
                static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === $versionableType
                    && $notification->versionableId === (int) $target->getKey()
                    && $notification->versionNumber === 2,
            );
            Notification::assertNotSentTo(
                [$contributor, $peerUser, $inactiveReviewer],
                SubmissionQueuedForReviewNotification::class,
            );
        } else {
            Notification::assertSentTo(
                [$reviewer, $admin, $superAdmin],
                SubmissionQueuedForReviewNotification::class,
                static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === $versionableType
                    && $notification->versionableId === (int) $target->getKey()
                    && $notification->versionNumber === 2,
            );
            Notification::assertNotSentTo(
                [$translator, $contributor, $peerUser, $inactiveReviewer],
                SubmissionQueuedForReviewNotification::class,
            );
        }
    })->with([
        'question' => ['question'],
        'question_translation' => ['question_translation'],
        'answer' => ['answer'],
        'answer_translation' => ['answer_translation'],
        'methodology_step' => ['methodology_step'],
        'methodology_step_translation' => ['methodology_step_translation'],
        'comment' => ['comment'],
        'category_translation' => ['category_translation'],
        'tag_translation' => ['tag_translation'],
    ]);
});

describe('Clarification Q1 own-published-question edits, sequential numbering, and new-language translation proposals', function (): void {
    it('holds a contributor edit to their own published question as pending without altering public read output and numbers subsequent proposals sequentially', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);
        $secondContributor = User::factory()->create();
        $secondContributor->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create(['user_id' => $owner->id]);
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'العنوان المنشور الأصلي',
            'body' => 'النص المنشور الأصلي قبل اقتراح التعديل.',
            'translated_by' => $owner->id,
        ]);
        $baseVersion = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $translation->title,
                'body' => $translation->body,
            ],
            'submitted_by' => $owner->id,
        ]);

        $this->actingAs($owner)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $baseVersion->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان مقترح من صاحب السؤال',
                'body' => 'تعديل مقترح يجب أن يبقى معلقاً ولا يغيّر النص المنشور.',
            ],
        ])->assertCreated()
            ->assertJsonPath('data.version_number', 2)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue());

        $this->actingAs($secondContributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $baseVersion->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'عنوان مقترح ثانٍ',
                'body' => 'تعديل مقترح ثانٍ برقم إصدار متسلسل ثالث.',
            ],
        ])->assertCreated()
            ->assertJsonPath('data.version_number', 3)
            ->assertJsonPath('data.base_version_id', $baseVersion->id);

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/questions/{$question->id}?lang=ar")
            ->assertOk()
            ->assertJsonPath('data.translation.title', 'العنوان المنشور الأصلي')
            ->assertJsonPath('data.translation.body', 'النص المنشور الأصلي قبل اقتراح التعديل.');
    });

    it('creates a pending new-language translation proposal with Version #1, updates the submitter own pending draft, appends sequential pending versions for peers, and rejects duplicate already-approved language translations', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $translator = User::factory()->translator()->create();
        $peerTranslator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $regularPeer = User::factory()->create();
        $regularPeer->assignRole(RoleName::User->value);

        $question = Question::factory()->approved()->create();
        QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'السؤال الأصلي بالعربية',
            'body' => 'نص السؤال المعتمد باللغة العربية.',
        ]);

        $response = $this->actingAs($translator)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Proposed English Question Translation',
                'body' => 'Full proposed English translation awaiting editorial approval.',
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.versionable_type', 'question_translation')
            ->assertJsonPath('data.version_number', 1)
            ->assertJsonPath('data.base_version_id', null)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue());

        $newTranslation = QuestionTranslation::query()
            ->where('question_id', $question->id)
            ->where('language_id', $english->id)
            ->firstOrFail();

        expect($newTranslation->status)->toBe(ContentStatus::Pending);
        expect($newTranslation->translated_by)->toBe($translator->id);

        Notification::assertSentTo(
            [$peerTranslator, $reviewer, $admin, $superAdmin],
            SubmissionQueuedForReviewNotification::class,
            static fn (SubmissionQueuedForReviewNotification $notification): bool => $notification->versionableType === 'question_translation'
                && $notification->versionableId === $newTranslation->id
                && $notification->versionNumber === 1,
        );
        Notification::assertNotSentTo([$translator, $regularPeer], SubmissionQueuedForReviewNotification::class);

        app('auth')->forgetGuards();

        $this->getJson("/api/v1/questions/{$question->id}?lang=en")
            ->assertOk()
            ->assertJsonPath('meta.fallback_applied', true)
            ->assertJsonPath('meta.displayed_language_code', 'ar');

        // Submitter updating their own pending translation draft updates Version #1 in-place without creating duplicate rows (Edge Case 6).
        $updatedDraftResponse = $this->actingAs($translator)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Refined English Question Translation Draft',
                'body' => 'Refined English draft updated by its original translator before review.',
            ],
        ]);

        $updatedDraftResponse->assertCreated()
            ->assertJsonPath('data.versionable_id', $newTranslation->id)
            ->assertJsonPath('data.version_number', 1)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue())
            ->assertJsonPath('data.snapshot.title', 'Refined English Question Translation Draft');

        expect($newTranslation->fresh()?->title)->toBe('Refined English Question Translation Draft')
            ->and(QuestionTranslation::query()->where('question_id', $question->id)->where('language_id', $english->id)->count())->toBe(1);

        // A second translator submitting a pending translation for the same language appends sequential Version #2 (pending) on the same translation record.
        $peerPendingResponse = $this->actingAs($peerTranslator)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Alternative Peer English Translation',
                'body' => 'Alternative English translation queued sequentially while awaiting editorial review.',
            ],
        ]);

        $peerPendingResponse->assertCreated()
            ->assertJsonPath('data.versionable_id', $newTranslation->id)
            ->assertJsonPath('data.version_number', 2)
            ->assertJsonPath('data.base_version_id', null)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue());

        expect(QuestionTranslation::query()->where('question_id', $question->id)->where('language_id', $english->id)->count())->toBe(1);

        // Attempting to propose a new-language translation via parent_id for an ALREADY APPROVED language (Arabic) still returns 422.
        $this->actingAs($translator)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Duplicate Approved Arabic Translation Attempt',
                'body' => 'Attempting to create a duplicate row for an already approved language.',
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['snapshot.language_id']);

        // Resubmitting a new translation proposal after an initial unapproved translation row was marked rejected re-queues it as pending Version #3.
        Version::query()
            ->where('versionable_type', 'question_translation')
            ->where('versionable_id', $newTranslation->id)
            ->update(['status' => VersionStatus::Rejected->value]);
        $newTranslation->update(['status' => ContentStatus::Rejected]);

        $resubmittedAfterRejection = $this->actingAs($translator)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'parent_id' => $question->id,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Resubmitted English Translation After Feedback',
                'body' => 'Revised English translation addressing editorial rejection feedback.',
            ],
        ]);

        $resubmittedAfterRejection->assertCreated()
            ->assertJsonPath('data.version_number', 3)
            ->assertJsonPath('data.status', VersionStatus::Pending->wireValue());

        expect($newTranslation->fresh()?->status)->toBe(ContentStatus::Pending);
    });
});

describe('Version proposal validation and privilege-injection guards', function (): void {
    it('rejects unknown morph types, soft-deleted targets, mismatched base_version_id, malformed snapshots, and prohibited attributes', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $otherUser = User::factory()->create();

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $otherQuestion = Question::factory()->approved()->create();
        $otherBaseVersion = Version::factory()->forVersionable($otherQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);
        $deletedQuestion = Question::factory()->approved()->create();
        $deletedQuestionBase = Version::factory()->forVersionable($deletedQuestion)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ]);
        $deletedQuestion->delete();

        $step = ResponseMethodologyStep::factory()->create();
        $stepBase = Version::factory()->forVersionable($step)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['methodology_type' => 1, 'step_order' => 1],
        ]);

        $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'unknown_entity',
            'versionable_id' => 1,
            'snapshot' => ['foo' => 'bar'],
        ])->assertUnprocessable();

        $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'question',
            'versionable_id' => $deletedQuestion->id,
            'base_version_id' => $deletedQuestionBase->id,
            'snapshot' => ['category_ids' => [], 'tag_ids' => []],
        ])->assertUnprocessable();

        $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $otherBaseVersion->id,
            'snapshot' => [
                'language_id' => $inactiveLanguage->id,
                'title' => '',
            ],
        ])->assertUnprocessable();

        $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'methodology_step',
            'versionable_id' => $step->id,
            'base_version_id' => $stepBase->id,
            'snapshot' => [
                'methodology_type' => 99,
                'step_order' => 0,
            ],
        ])->assertUnprocessable();

        $this->actingAs($contributor)->postJson('/api/v1/versions', [
            'versionable_type' => 'question_translation',
            'versionable_id' => $translation->id,
            'base_version_id' => $otherBaseVersion->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'Privilege Injection Attempt',
                'body' => 'Attempting to override audit fields on version creation.',
            ],
            'submitted_by' => $otherUser->id,
            'status' => VersionStatus::Approved->wireValue(),
            'reviewed_by' => $otherUser->id,
            'reviewed_at' => now()->toIso8601String(),
            'role' => RoleName::Admin->value,
            'roles' => [RoleName::Admin->value],
            'permissions' => [PermissionName::VersionsReviewContent->value],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'submitted_by',
                'status',
                'reviewed_by',
                'reviewed_at',
                'role',
                'roles',
                'permissions',
            ]);
    });
});
