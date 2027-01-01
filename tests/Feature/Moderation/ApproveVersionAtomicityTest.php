<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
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
use App\Features\Versioning\Notifications\SubmissionReviewedNotification;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\RoleName;
use App\Shared\Enums\VersionStatus;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Atomic version approval promotion across all 9 versionable morph types (FR-013)', function (): void {
    it('atomically promotes proposed snapshots onto live models, records reviewer attribution, and notifies the submitter', function (string $versionableType): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $submitter = User::factory()->create(['name' => 'Proposer Zayd']);
        $submitter->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create(['name' => 'Dr. Reviewer']);

        $initialQuestionCategory = Category::factory()->forQuestions()->create();
        $updatedQuestionCategory = Category::factory()->forQuestions()->create();
        $initialAnswerCategory = Category::factory()->forAnswers()->create();
        $updatedAnswerCategory = Category::factory()->forAnswers()->create();
        $initialTag = Tag::factory()->create();
        $updatedTag = Tag::factory()->create();

        $question = Question::factory()->approved()->create(['user_id' => $submitter->id]);
        $question->categories()->attach($initialQuestionCategory->id);
        $question->tags()->attach($initialTag->id);

        $questionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'Old Question Title',
            'body' => 'Old question body text.',
        ]);

        $answer = Answer::factory()->approved()->create([
            'question_id' => $question->id,
            'user_id' => $submitter->id,
        ]);
        $answer->categories()->attach($initialAnswerCategory->id);

        $answerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'Old short answer.',
            'detailed_answer' => 'Old detailed answer.',
        ]);

        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Descriptive,
            'step_order' => 1,
        ]);

        $stepTranslation = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'Old Step Name',
            'description' => 'Old step description.',
        ]);

        $comment = Comment::factory()->create([
            'question_id' => $question->id,
            'user_id' => $submitter->id,
            'body' => 'Old comment body.',
        ]);

        $categoryTranslation = CategoryTranslation::factory()->approved()->create([
            'category_id' => $initialQuestionCategory->id,
            'language_id' => $arabic->id,
            'name' => 'Old Category Name',
            'description' => 'Old category description.',
        ]);

        $tagTranslation = TagTranslation::factory()->approved()->create([
            'tag_id' => $initialTag->id,
            'language_id' => $arabic->id,
            'name' => 'Old Tag Name',
        ]);

        [$target, $v1Snapshot, $v2Snapshot, $assertPromoted] = match ($versionableType) {
            'question' => [
                $question,
                ['category_ids' => [$initialQuestionCategory->id], 'tag_ids' => [$initialTag->id]],
                ['category_ids' => [$updatedQuestionCategory->id], 'tag_ids' => [$updatedTag->id]],
                static function () use ($question, $updatedQuestionCategory, $updatedTag): void {
                    expect($question->categories()->pluck('categories.id')->all())->toBe([$updatedQuestionCategory->id])
                        ->and($question->tags()->pluck('tags.id')->all())->toBe([$updatedTag->id]);
                },
            ],
            'question_translation' => [
                $questionTranslation,
                ['language_id' => $arabic->id, 'title' => 'Old Question Title', 'body' => 'Old question body text.'],
                ['language_id' => $arabic->id, 'title' => 'Promoted Question Title', 'body' => 'Promoted question body text.'],
                static function () use ($questionTranslation, $reviewer): void {
                    $fresh = $questionTranslation->fresh();
                    expect($fresh?->title)->toBe('Promoted Question Title')
                        ->and($fresh?->body)->toBe('Promoted question body text.')
                        ->and($fresh?->reviewed_by)->toBe($reviewer->id);
                },
            ],
            'answer' => [
                $answer,
                ['category_ids' => [$initialAnswerCategory->id]],
                ['category_ids' => [$updatedAnswerCategory->id]],
                static function () use ($answer, $updatedAnswerCategory): void {
                    expect($answer->categories()->pluck('categories.id')->all())->toBe([$updatedAnswerCategory->id]);
                },
            ],
            'answer_translation' => [
                $answerTranslation,
                ['language_id' => $arabic->id, 'short_answer' => 'Old short answer.', 'detailed_answer' => 'Old detailed answer.'],
                ['language_id' => $arabic->id, 'short_answer' => 'Promoted short answer.', 'detailed_answer' => 'Promoted detailed answer [Ref: Source p. 9].'],
                static function () use ($answerTranslation, $reviewer): void {
                    $fresh = $answerTranslation->fresh();
                    expect($fresh?->short_answer)->toBe('Promoted short answer.')
                        ->and($fresh?->detailed_answer)->toBe('Promoted detailed answer [Ref: Source p. 9].')
                        ->and($fresh?->reviewed_by)->toBe($reviewer->id);
                },
            ],
            'methodology_step' => [
                $step,
                ['methodology_type' => MethodologyType::Descriptive->value, 'step_order' => 1],
                ['methodology_type' => MethodologyType::Deductive->value, 'step_order' => 2],
                static function () use ($step): void {
                    $fresh = $step->fresh();
                    expect($fresh?->methodology_type)->toBe(MethodologyType::Deductive)
                        ->and($fresh?->step_order)->toBe(2);
                },
            ],
            'methodology_step_translation' => [
                $stepTranslation,
                ['language_id' => $arabic->id, 'name' => 'Old Step Name', 'description' => 'Old step description.'],
                ['language_id' => $arabic->id, 'name' => 'Promoted Step Name', 'description' => 'Promoted step description.'],
                static function () use ($stepTranslation, $reviewer): void {
                    $fresh = $stepTranslation->fresh();
                    expect($fresh?->name)->toBe('Promoted Step Name')
                        ->and($fresh?->description)->toBe('Promoted step description.')
                        ->and($fresh?->reviewed_by)->toBe($reviewer->id);
                },
            ],
            'comment' => [
                $comment,
                ['body' => 'Old comment body.'],
                ['body' => 'Promoted scholarly comment body.'],
                static function () use ($comment): void {
                    expect($comment->fresh()?->body)->toBe('Promoted scholarly comment body.');
                },
            ],
            'category_translation' => [
                $categoryTranslation,
                ['language_id' => $arabic->id, 'name' => 'Old Category Name', 'description' => 'Old category description.'],
                ['language_id' => $arabic->id, 'name' => 'Promoted Category Name', 'description' => 'Promoted category description.'],
                static function () use ($categoryTranslation, $reviewer): void {
                    $fresh = $categoryTranslation->fresh();
                    expect($fresh?->name)->toBe('Promoted Category Name')
                        ->and($fresh?->description)->toBe('Promoted category description.')
                        ->and($fresh?->reviewed_by)->toBe($reviewer->id);
                },
            ],
            'tag_translation' => [
                $tagTranslation,
                ['language_id' => $arabic->id, 'name' => 'Old Tag Name'],
                ['language_id' => $arabic->id, 'name' => 'Promoted Tag Name'],
                static function () use ($tagTranslation, $reviewer): void {
                    $fresh = $tagTranslation->fresh();
                    expect($fresh?->name)->toBe('Promoted Tag Name')
                        ->and($fresh?->reviewed_by)->toBe($reviewer->id);
                },
            ],
            default => throw new InvalidArgumentException("Unsupported type [{$versionableType}]."),
        };

        $v1 = Version::factory()->forVersionable($target)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => $v1Snapshot,
        ]);

        $v2 = Version::factory()->forVersionable($target)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => $v2Snapshot,
            'submitted_by' => $submitter->id,
        ]);

        $response = $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v2->id}/approve");

        $response->assertOk()
            ->assertJsonPath('data.id', $v2->id)
            ->assertJsonPath('data.status', VersionStatus::Approved->wireValue())
            ->assertJsonPath('data.reviewed_by', $reviewer->id);

        $assertPromoted();

        Notification::assertSentTo(
            $submitter,
            SubmissionReviewedNotification::class,
            static fn (SubmissionReviewedNotification $notification): bool => $notification->versionId === $v2->id
                && $notification->decision === VersionStatus::Approved
                && $notification->reviewerName === 'Dr. Reviewer',
        );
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

describe('Soft-deleted target block (409 TARGET_DELETED) and Q5 answer completeness gate during version approval', function (): void {
    it('blocks approval with 409 TARGET_DELETED when the target or its owning ancestor was soft-deleted while proposal remained pending', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'Original Title',
            'body' => 'Original Body',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['language_id' => $arabic->id, 'title' => 'Original Title', 'body' => 'Original Body'],
        ]);
        $v2 = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => ['language_id' => $arabic->id, 'title' => 'Proposed Title', 'body' => 'Proposed Body'],
        ]);

        // Soft-delete owning Question after V2 was queued.
        $question->delete();

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$v2->id}/approve")
            ->assertStatus(409)
            ->assertJsonPath('code', 'TARGET_DELETED');

        expect($v2->fresh()?->status)->toBe(VersionStatus::Pending)
            ->and($translation->fresh()?->title)->toBe('Original Title');

        Notification::assertNothingSent();
    });

    it('blocks answer-scoped version approval with 422 UNPUBLISHABLE_ANSWER when Q5 methodology step completeness fails, then succeeds once step translation is approved', function (): void {
        Notification::fake();

        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();
        $translator = User::factory()->translator()->create();
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create();
        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
            'short_answer' => 'خلاصة معتمدة.',
            'detailed_answer' => 'تفصيل معتمد.',
        ]);
        $step = ResponseMethodologyStep::factory()->create([
            'answer_id' => $answer->id,
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 1,
        ]);
        ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
            'name' => 'تحليل النص',
            'description' => 'وصف الخطوة بالعربية.',
        ]);

        // Queue a new English AnswerTranslation proposal WITHOUT an English methodology step translation yet.
        $englishAnswerTrans = AnswerTranslation::factory()->pending()->create([
            'answer_id' => $answer->id,
            'language_id' => $english->id,
            'short_answer' => 'English short answer.',
            'detailed_answer' => 'English detailed answer [Ref: Vol. 1].',
            'translated_by' => $translator->id,
        ]);
        $englishAnswerVersion = Version::factory()->forVersionable($englishAnswerTrans)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'short_answer' => 'English short answer.',
                'detailed_answer' => 'English detailed answer [Ref: Vol. 1].',
            ],
            'submitted_by' => $translator->id,
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$englishAnswerVersion->id}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('code', UnpublishableAnswerException::ERROR_CODE);

        expect($englishAnswerTrans->fresh()?->status)->toBe(ContentStatus::Pending)
            ->and($englishAnswerVersion->fresh()?->status)->toBe(VersionStatus::Pending);

        // Now queue & approve the English step translation first, then approve the English answer translation!
        $englishStepTrans = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $step->id,
            'language_id' => $english->id,
            'name' => 'Textual Analysis',
            'description' => 'English step description.',
            'translated_by' => $translator->id,
        ]);
        $englishStepVersion = Version::factory()->forVersionable($englishStepTrans)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'name' => 'Textual Analysis',
                'description' => 'English step description.',
            ],
            'submitted_by' => $translator->id,
        ]);

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$englishStepVersion->id}/approve")
            ->assertOk();

        $this->actingAs($reviewer)
            ->postJson("/api/v1/admin/moderation/versions/{$englishAnswerVersion->id}/approve")
            ->assertOk();

        expect($englishStepTrans->fresh()?->status)->toBe(ContentStatus::Approved)
            ->and($englishAnswerTrans->fresh()?->status)->toBe(ContentStatus::Approved);
    });
});
