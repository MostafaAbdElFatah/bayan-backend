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
use App\Features\Tags\Models\Tag;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Services\VersionDiffService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('VersionDiffService field-by-field bilingual diffing and stale base conflict detection (FR-012)', function (): void {
    it('computes field-level before/after diffs across Arabic RTL, English LTR, and array snapshots with zero conflict when base_version_id is current', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
            'title' => 'العنوان الأصلي للسؤال',
            'body' => 'النص الأصلي المعتمد للسؤال.',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'العنوان الأصلي للسؤال',
                'body' => 'النص الأصلي المعتمد للسؤال.',
            ],
        ]);

        $v2 = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $arabic->id,
                'title' => 'العنوان الأصلي للسؤال',
                'body' => 'النص المقترح المحدَّث مع توثيق المصادر الأصلية.',
            ],
        ]);

        $service = new VersionDiffService;
        $diff = $service->compare($v2);

        expect($diff->versionId)->toBe($v2->id)
            ->and($diff->versionableType)->toBe('question_translation')
            ->and($diff->baseVersionId)->toBe($v1->id)
            ->and($diff->latestApprovedVersionId)->toBe($v1->id)
            ->and($diff->hasBaseConflict)->toBeFalse()
            ->and($diff->isTargetDeleted)->toBeFalse();

        $diffsByField = collect($diff->fieldDiffs)->keyBy('field');

        expect($diffsByField->get('language_id'))->toMatchArray([
            'field' => 'language_id',
            'before' => $arabic->id,
            'after' => $arabic->id,
            'changed' => false,
            'conflicted' => false,
        ]);

        expect($diffsByField->get('title'))->toMatchArray([
            'field' => 'title',
            'before' => 'العنوان الأصلي للسؤال',
            'after' => 'العنوان الأصلي للسؤال',
            'changed' => false,
            'conflicted' => false,
        ]);

        expect($diffsByField->get('body'))->toMatchArray([
            'field' => 'body',
            'before' => 'النص الأصلي المعتمد للسؤال.',
            'after' => 'النص المقترح المحدَّث مع توثيق المصادر الأصلية.',
            'changed' => true,
            'conflicted' => false,
        ]);

        $catA = Category::factory()->forQuestions()->create();
        $catB = Category::factory()->forQuestions()->create();
        $tagA = Tag::factory()->create();

        $qV1 = Version::factory()->forVersionable($question)->approved()->create([
            'version_number' => 1,
            'snapshot' => ['category_ids' => [$catA->id], 'tag_ids' => []],
        ]);
        $qV2 = Version::factory()->forVersionable($question)->pending()->create([
            'version_number' => 2,
            'base_version_id' => $qV1->id,
            'snapshot' => ['category_ids' => [$catA->id, $catB->id], 'tag_ids' => [$tagA->id]],
        ]);

        $questionDiff = $service->compare($qV2);
        expect($questionDiff->hasBaseConflict)->toBeFalse()
            ->and(collect($questionDiff->fieldDiffs)->where('changed', true)->pluck('field')->all())
            ->toBe(['category_ids', 'tag_ids']);
    });

    it('flags hasBaseConflict and field-level conflicted markers when a newer approved version supersedes base_version_id', function (): void {
        $english = Language::factory()->english()->default()->create();
        $question = Question::factory()->approved()->create();
        $translation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $english->id,
            'title' => 'Title Approved in V2',
            'body' => 'Original V1 Body',
        ]);

        $v1 = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Original V1 Title',
                'body' => 'Original V1 Body',
            ],
        ]);

        $v2Approved = Version::factory()->forVersionable($translation)->approved()->create([
            'version_number' => 2,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Title Approved in V2',
                'body' => 'Original V1 Body',
            ],
        ]);

        $v3StalePending = Version::factory()->forVersionable($translation)->pending()->create([
            'version_number' => 3,
            'base_version_id' => $v1->id,
            'snapshot' => [
                'language_id' => $english->id,
                'title' => 'Competing V3 Title',
                'body' => 'Updated V3 Body',
            ],
        ]);

        $service = new VersionDiffService;
        $staleDiff = $service->compare($v3StalePending);

        expect($staleDiff->hasBaseConflict)->toBeTrue()
            ->and($staleDiff->baseVersionId)->toBe($v1->id)
            ->and($staleDiff->latestApprovedVersionId)->toBe($v2Approved->id)
            ->and($staleDiff->latestApprovedVersionNumber)->toBe(2);

        $diffsByField = collect($staleDiff->fieldDiffs)->keyBy('field');

        expect($diffsByField->get('title'))->toMatchArray([
            'before' => 'Original V1 Title',
            'after' => 'Competing V3 Title',
            'current_live' => 'Title Approved in V2',
            'changed' => true,
            'conflicted' => true,
        ]);

        expect($diffsByField->get('body'))->toMatchArray([
            'before' => 'Original V1 Body',
            'after' => 'Updated V3 Body',
            'current_live' => 'Original V1 Body',
            'changed' => true,
            'conflicted' => false,
        ]);

        // Historical already-approved V2 does not report an active pending conflict.
        expect($service->compare($v2Approved)->hasBaseConflict)->toBeFalse();
    });

    it('detects soft-deleted targets and previews Q5 answer publishability missing requirements', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $english = Language::factory()->english()->create();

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
            'description' => 'وصف الخطوة التحليلية.',
        ]);

        $pendingEnglishAnswerTranslation = AnswerTranslation::factory()->pending()->create([
            'answer_id' => $answer->id,
            'language_id' => $english->id,
            'short_answer' => 'English short answer without English step translation.',
            'detailed_answer' => 'English detailed answer without English step translation.',
        ]);
        $englishV1 = Version::factory()->forVersionable($pendingEnglishAnswerTranslation)->pending()->create([
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'language_id' => $english->id,
                'short_answer' => $pendingEnglishAnswerTranslation->short_answer,
                'detailed_answer' => $pendingEnglishAnswerTranslation->detailed_answer,
            ],
        ]);

        $service = new VersionDiffService;
        $englishDiff = $service->compare($englishV1);

        expect($englishDiff->hasBaseConflict)->toBeFalse()
            ->and($englishDiff->answerMissingRequirements)->toBe(['methodology_steps']);

        $answer->delete();

        expect($service->compare($englishV1)->isTargetDeleted)->toBeTrue();
    });
});
