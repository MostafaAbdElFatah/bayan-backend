<?php

declare(strict_types=1);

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
use App\Features\Versioning\Actions\MergeResolveVersionConflict;
use App\Features\Versioning\Actions\ProposeVersionEdit;
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Exceptions\VersionAlreadyReviewedConflictException;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Policies\VersionPolicy;
use App\Shared\Enums\RoleName;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->seed(RoleAndPermissionSeeder::class);
});

describe('Direct transactional guard branches in ProposeVersionEdit, MergeResolveVersionConflict, and VersionPolicy', function (): void {
    it('enforces direct Action transaction guards when invoked outside HTTP FormRequests', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

        $contributor = User::factory()->create();
        $contributor->assignRole(RoleName::User->value);
        $reviewer = User::factory()->reviewer()->create();

        $question = Question::factory()->approved()->create(['user_id' => $contributor->id]);
        $qTrans = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'عنوان أصلي',
            'body' => str_repeat('متن طويل لاختبار تلخيص اللقطة بما يتجاوز مئة وستين حرفاً في الإشعار ', 4),
            'translated_by' => $contributor->id,
        ]);
        $v1 = Version::factory()->forVersionable($qTrans)->approved()->create([
            'version_number' => 1,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => $qTrans->title,
                'body' => $qTrans->body,
            ],
        ]);

        $proposeAction = app(ProposeVersionEdit::class);
        $mergeAction = app(MergeResolveVersionConflict::class);

        // 1. ProposeVersionEdit: nonexistent target, language mismatch, nonexistent base_version, and long summary snippet.
        $arSchema = VersionSnapshotSchema::normalize('question_translation', [
            'language_id' => $arabic->id,
            'title' => str_repeat('عنوان طويل جداً لتجاوز حد المئة والستين حرفاً في ملخص الإشعار ', 4),
            'body' => 'متن مقترح جديد ومفصل.',
        ]);
        $enSchema = VersionSnapshotSchema::normalize('question_translation', [
            'language_id' => $english->id,
            'title' => 'Mismatched English Title',
            'body' => 'Mismatched English body.',
        ]);

        expect(fn () => $proposeAction->handle($contributor, $arSchema, 999999, $v1->id))
            ->toThrow(ValidationException::class);

        expect(fn () => $proposeAction->handle($contributor, $enSchema, $qTrans->id, $v1->id))
            ->toThrow(ValidationException::class);

        expect(fn () => $proposeAction->handle($contributor, $arSchema, $qTrans->id, 999999))
            ->toThrow(ValidationException::class);

        $createdProposal = $proposeAction->handle($contributor, $arSchema, $qTrans->id, $v1->id);
        expect($createdProposal->version_number)->toBe(2);

        // New-language translation guards: nonexistent parent & duplicate language row.
        expect(fn () => $proposeAction->handle($contributor, $enSchema, null, null, 999999))
            ->toThrow(ValidationException::class);

        expect(fn () => $proposeAction->handle($contributor, $arSchema, null, null, $question->id))
            ->toThrow(ValidationException::class);

        // 2. MergeResolveVersionConflict: invalid commentType, short body, non-stale base_version_id, language mismatch, and already-reviewed conflict.
        expect(fn () => $mergeAction->handle($reviewer, $createdProposal, $arSchema, 'Valid note body', VersionCommentType::General))
            ->toThrow(ValidationException::class);

        expect(fn () => $mergeAction->handle($reviewer, $createdProposal, $arSchema, 'short', VersionCommentType::ChangeRequest))
            ->toThrow(ValidationException::class);

        expect(fn () => $mergeAction->handle($reviewer, $createdProposal, $enSchema, 'Language mismatch merge note.'))
            ->toThrow(ValidationException::class);

        // Non-stale base_version_id (createdProposal.base_version_id === v1 === latestApprovedVersion) -> ValidationException!
        expect(fn () => $mergeAction->handle($reviewer, $createdProposal, $arSchema, 'Attempting merge when not stale.'))
            ->toThrow(ValidationException::class);

        // Already-reviewed proposal -> VersionAlreadyReviewedConflictException!
        expect(fn () => $mergeAction->handle($reviewer, $v1, $arSchema, 'Attempting merge on already approved V1.'))
            ->toThrow(VersionAlreadyReviewedConflictException::class);
    });

    it('covers VersionPolicy public-approval and owner/submitter resolution across all 9 versionable morph targets', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $owner = User::factory()->create();
        $owner->assignRole(RoleName::User->value);
        $stranger = User::factory()->create();
        $stranger->assignRole(RoleName::User->value);

        $approvedQuestion = Question::factory()->approved()->create(['user_id' => $owner->id]);
        $pendingQuestion = Question::factory()->pending()->create(['user_id' => $owner->id]);
        $pendingQTrans = QuestionTranslation::factory()->pending()->create([
            'question_id' => $pendingQuestion->id,
            'language_id' => $arabic->id,
            'translated_by' => $stranger->id,
        ]);

        $approvedAnswer = Answer::factory()->approved()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $owner->id,
        ]);
        $pendingAnswer = Answer::factory()->pending()->create([
            'question_id' => $approvedQuestion->id,
            'user_id' => $owner->id,
        ]);
        $pendingAnswerTrans = AnswerTranslation::factory()->pending()->create([
            'answer_id' => $pendingAnswer->id,
            'language_id' => $arabic->id,
            'translated_by' => $stranger->id,
        ]);
        $pendingStep = ResponseMethodologyStep::factory()->create(['answer_id' => $pendingAnswer->id]);
        $pendingStepTrans = ResponseMethodologyStepTranslation::factory()->pending()->create([
            'step_id' => $pendingStep->id,
            'language_id' => $arabic->id,
            'translated_by' => $stranger->id,
        ]);

        $approvedStep = ResponseMethodologyStep::factory()->create(['answer_id' => $approvedAnswer->id]);
        $approvedStepTrans = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $approvedStep->id,
            'language_id' => $arabic->id,
            'translated_by' => $owner->id,
        ]);

        $comment = Comment::factory()->create(['question_id' => $approvedQuestion->id, 'user_id' => $owner->id]);
        $category = Category::factory()->forQuestions()->create();
        $catTrans = CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
            'translated_by' => $owner->id,
        ]);
        $tag = Tag::factory()->create();
        $tagTrans = TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
            'translated_by' => $owner->id,
        ]);

        $policy = new VersionPolicy;

        // Publicly approved targets visible to Guests (null user).
        expect($policy->viewHistory(null, $approvedAnswer))->toBeTrue()
            ->and($policy->viewHistory(null, $approvedStep))->toBeTrue()
            ->and($policy->viewHistory(null, $approvedStepTrans))->toBeTrue()
            ->and($policy->viewHistory(null, $comment))->toBeTrue()
            ->and($policy->viewHistory(null, $catTrans))->toBeTrue()
            ->and($policy->viewHistory(null, $tagTrans))->toBeTrue();

        // Pending targets visible to parent owner (Question/Answer owner) even when translated_by someone else!
        expect($policy->viewHistory($owner, $pendingQTrans))->toBeTrue()
            ->and($policy->viewHistory($owner, $pendingAnswerTrans))->toBeTrue()
            ->and($policy->viewHistory($owner, $pendingStep))->toBeTrue()
            ->and($policy->viewHistory($owner, $pendingStepTrans))->toBeTrue();

        // Non-versionable morph model (`user`) & unsupported morph string return false cleanly.
        $unsupportedVersion = new Version(['versionable_type' => 'unsupported_type', 'versionable_id' => 1]);

        expect($policy->viewHistory($owner, $owner))->toBeFalse()
            ->and($policy->viewHistory($owner, $unsupportedVersion))->toBeFalse()
            ->and($policy->viewSnapshot($owner, $unsupportedVersion))->toBeFalse()
            ->and($policy->propose($owner, 'unsupported_type'))->toBeFalse()
            ->and($policy->review($owner, 'unsupported_type'))->toBeFalse();
    });
});
