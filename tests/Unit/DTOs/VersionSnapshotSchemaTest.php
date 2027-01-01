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
use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('VersionSnapshotSchema catalog and morph metadata', function (): void {
    it('exposes all 9 canonical versionable morph aliases, model mappings, and translation parent definitions', function (): void {
        expect(VersionSnapshotSchema::supportedTypes())->toBe([
            'question',
            'question_translation',
            'answer',
            'answer_translation',
            'methodology_step',
            'methodology_step_translation',
            'comment',
            'category_translation',
            'tag_translation',
        ]);

        expect(VersionSnapshotSchema::modelClassFor('question'))->toBe(Question::class)
            ->and(VersionSnapshotSchema::modelClassFor('question_translation'))->toBe(QuestionTranslation::class)
            ->and(VersionSnapshotSchema::modelClassFor('answer'))->toBe(Answer::class)
            ->and(VersionSnapshotSchema::modelClassFor('answer_translation'))->toBe(AnswerTranslation::class)
            ->and(VersionSnapshotSchema::modelClassFor('methodology_step'))->toBe(ResponseMethodologyStep::class)
            ->and(VersionSnapshotSchema::modelClassFor('methodology_step_translation'))->toBe(ResponseMethodologyStepTranslation::class)
            ->and(VersionSnapshotSchema::modelClassFor('comment'))->toBe(Comment::class)
            ->and(VersionSnapshotSchema::modelClassFor('category_translation'))->toBe(CategoryTranslation::class)
            ->and(VersionSnapshotSchema::modelClassFor('tag_translation'))->toBe(TagTranslation::class);

        expect(VersionSnapshotSchema::isTranslationType('question'))->toBeFalse()
            ->and(VersionSnapshotSchema::isTranslationType('answer'))->toBeFalse()
            ->and(VersionSnapshotSchema::isTranslationType('methodology_step'))->toBeFalse()
            ->and(VersionSnapshotSchema::isTranslationType('comment'))->toBeFalse()
            ->and(VersionSnapshotSchema::isTranslationType('question_translation'))->toBeTrue()
            ->and(VersionSnapshotSchema::isTranslationType('answer_translation'))->toBeTrue()
            ->and(VersionSnapshotSchema::isTranslationType('methodology_step_translation'))->toBeTrue()
            ->and(VersionSnapshotSchema::isTranslationType('category_translation'))->toBeTrue()
            ->and(VersionSnapshotSchema::isTranslationType('tag_translation'))->toBeTrue();

        expect(VersionSnapshotSchema::translationParentDefinition('question'))->toBeNull()
            ->and(VersionSnapshotSchema::translationParentDefinition('question_translation'))->toBe([
                'parent_model' => Question::class,
                'foreign_key' => 'question_id',
            ])
            ->and(VersionSnapshotSchema::translationParentDefinition('answer_translation'))->toBe([
                'parent_model' => Answer::class,
                'foreign_key' => 'answer_id',
            ])
            ->and(VersionSnapshotSchema::translationParentDefinition('methodology_step_translation'))->toBe([
                'parent_model' => ResponseMethodologyStep::class,
                'foreign_key' => 'step_id',
            ])
            ->and(VersionSnapshotSchema::translationParentDefinition('category_translation'))->toBe([
                'parent_model' => Category::class,
                'foreign_key' => 'category_id',
            ])
            ->and(VersionSnapshotSchema::translationParentDefinition('tag_translation'))->toBe([
                'parent_model' => Tag::class,
                'foreign_key' => 'tag_id',
            ]);
    });

    it('rejects unsupported versionable morph aliases across schema operations', function (): void {
        expect(VersionSnapshotSchema::isSupportedType('unknown_entity'))->toBeFalse()
            ->and(fn (): string => VersionSnapshotSchema::modelClassFor('unknown_entity'))->toThrow(InvalidArgumentException::class)
            ->and(fn (): array => VersionSnapshotSchema::allowedKeysFor('unknown_entity'))->toThrow(InvalidArgumentException::class)
            ->and(fn (): array => VersionSnapshotSchema::rulesFor('unknown_entity'))->toThrow(InvalidArgumentException::class)
            ->and(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('unknown_entity', []))->toThrow(InvalidArgumentException::class)
            ->and(fn (): VersionSnapshotSchema => new VersionSnapshotSchema('unknown_entity', []))->toThrow(InvalidArgumentException::class);
    });
});

describe('VersionSnapshotSchema validation and normalization across all 9 versionable types', function (): void {
    it('validates and normalizes canonical snapshots across all 9 morph aliases', function (): void {
        $arabic = Language::factory()->arabic()->default()->create();
        $firstQuestionCategory = Category::factory()->forQuestions()->create();
        $secondQuestionCategory = Category::factory()->forQuestions()->create();
        $answerCategory = Category::factory()->forAnswers()->create();
        $firstTag = Tag::factory()->create();
        $secondTag = Tag::factory()->create();

        $questionSchema = VersionSnapshotSchema::validate('question', [
            'category_ids' => [(string) $secondQuestionCategory->id, $firstQuestionCategory->id],
            'tag_ids' => [(string) $secondTag->id, $firstTag->id],
        ]);
        expect($questionSchema->isTranslation())->toBeFalse()
            ->and($questionSchema->languageId())->toBeNull()
            ->and($questionSchema->toArray())->toBe([
                'category_ids' => [$firstQuestionCategory->id, $secondQuestionCategory->id],
                'tag_ids' => [$firstTag->id, $secondTag->id],
            ]);

        $emptyQuestionSchema = VersionSnapshotSchema::validate('question', [
            'category_ids' => [],
            'tag_ids' => [],
        ]);
        expect($emptyQuestionSchema->toArray())->toBe([
            'category_ids' => [],
            'tag_ids' => [],
        ]);

        $questionTranslationSchema = VersionSnapshotSchema::validate('question_translation', [
            'language_id' => (string) $arabic->id,
            'title' => '  Refined Epistemological Question Title  ',
            'body' => '  Detailed question text with trimmed outer whitespace.  ',
        ]);
        expect($questionTranslationSchema->isTranslation())->toBeTrue()
            ->and($questionTranslationSchema->languageId())->toBe($arabic->id)
            ->and($questionTranslationSchema->toArray())->toBe([
                'language_id' => $arabic->id,
                'title' => 'Refined Epistemological Question Title',
                'body' => 'Detailed question text with trimmed outer whitespace.',
            ]);

        $answerSchema = VersionSnapshotSchema::validate('answer', [
            'category_ids' => [(string) $answerCategory->id],
        ]);
        expect($answerSchema->toArray())->toBe([
            'category_ids' => [$answerCategory->id],
        ]);

        $answerTranslationSchema = VersionSnapshotSchema::validate('answer_translation', [
            'language_id' => $arabic->id,
            'short_answer' => '  Concise answer summary.  ',
            'detailed_answer' => '  Comprehensive scholarly explanation [Ref: Vol. 2, p. 44].  ',
        ]);
        expect($answerTranslationSchema->toArray())->toBe([
            'language_id' => $arabic->id,
            'short_answer' => 'Concise answer summary.',
            'detailed_answer' => 'Comprehensive scholarly explanation [Ref: Vol. 2, p. 44].',
        ]);

        $methodologyStepSchema = VersionSnapshotSchema::validate('methodology_step', [
            'methodology_type' => (string) MethodologyType::Deductive->value,
            'step_order' => '3',
        ]);
        expect($methodologyStepSchema->toArray())->toBe([
            'methodology_type' => MethodologyType::Deductive->value,
            'step_order' => 3,
        ]);

        $enumStepSchema = VersionSnapshotSchema::validate('methodology_step', [
            'methodology_type' => MethodologyType::Analytical,
            'step_order' => 1,
        ]);
        expect($enumStepSchema->toArray())->toBe([
            'methodology_type' => MethodologyType::Analytical->value,
            'step_order' => 1,
        ]);

        $stepTranslationSchema = VersionSnapshotSchema::validate('methodology_step_translation', [
            'language_id' => $arabic->id,
            'name' => '  Deductive Verification  ',
            'description' => '  Deriving necessary conclusions from established premises.  ',
        ]);
        expect($stepTranslationSchema->toArray())->toBe([
            'language_id' => $arabic->id,
            'name' => 'Deductive Verification',
            'description' => 'Deriving necessary conclusions from established premises.',
        ]);

        $commentSchema = VersionSnapshotSchema::validate('comment', [
            'body' => '  Refined scholarly comment body.  ',
        ]);
        expect($commentSchema->toArray())->toBe([
            'body' => 'Refined scholarly comment body.',
        ]);

        $categoryTranslationSchema = VersionSnapshotSchema::validate('category_translation', [
            'language_id' => $arabic->id,
            'name' => '  Foundations of Epistemology  ',
            'description' => '   ',
        ]);
        expect($categoryTranslationSchema->toArray())->toBe([
            'language_id' => $arabic->id,
            'name' => 'Foundations of Epistemology',
            'description' => null,
        ]);

        $omittedDescriptionCategorySchema = VersionSnapshotSchema::validate('category_translation', [
            'language_id' => $arabic->id,
            'name' => 'Ontology',
        ]);
        expect($omittedDescriptionCategorySchema->toArray())->toBe([
            'language_id' => $arabic->id,
            'name' => 'Ontology',
            'description' => null,
        ]);

        $tagTranslationSchema = VersionSnapshotSchema::validate('tag_translation', [
            'language_id' => $arabic->id,
            'name' => '  Causality  ',
        ]);
        expect($tagTranslationSchema->toArray())->toBe([
            'language_id' => $arabic->id,
            'name' => 'Causality',
        ]);
    });

    it('rejects unallowed extra snapshot keys, inactive languages, mismatched category types, out-of-range methodology steps, and blank strings', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $inactiveLanguage = Language::factory()->inactive()->create(['code' => 'zz']);
        $questionCategory = Category::factory()->forQuestions()->create();
        $answerCategory = Category::factory()->forAnswers()->create();

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('comment', [
            'body' => 'Valid comment',
            'status' => 'approved',
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('question_translation', [
            'language_id' => $inactiveLanguage->id,
            'title' => 'Valid Title',
            'body' => 'Valid Body',
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('question_translation', [
            'language_id' => $arabic->id,
            'title' => '   ',
            'body' => "\t\n",
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('question', [
            'category_ids' => [$answerCategory->id],
            'tag_ids' => [],
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('answer', [
            'category_ids' => [$questionCategory->id],
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('methodology_step', [
            'methodology_type' => 99,
            'step_order' => 0,
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('methodology_step', [
            'methodology_type' => MethodologyType::Descriptive->value,
            'step_order' => 70000,
        ]))->toThrow(ValidationException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::validate('tag_translation', [
            'language_id' => $arabic->id,
            'name' => str_repeat('t', 121),
        ]))->toThrow(ValidationException::class);
    });

    it('detects soft-deleted targets and soft-deleted ancestor chains accurately', function (): void {
        $arabic = Language::factory()->arabic()->create();
        $question = Question::factory()->approved()->create();
        $questionTranslation = QuestionTranslation::factory()->approved()->create([
            'question_id' => $question->id,
            'language_id' => $arabic->id,
        ]);
        $answer = Answer::factory()->approved()->create(['question_id' => $question->id]);
        $answerTranslation = AnswerTranslation::factory()->approved()->create([
            'answer_id' => $answer->id,
            'language_id' => $arabic->id,
        ]);
        $step = ResponseMethodologyStep::factory()->create(['answer_id' => $answer->id]);
        $stepTranslation = ResponseMethodologyStepTranslation::factory()->approved()->create([
            'step_id' => $step->id,
            'language_id' => $arabic->id,
        ]);
        $comment = Comment::factory()->create(['question_id' => $question->id]);

        expect(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($question))->toBeFalse()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($questionTranslation))->toBeFalse()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($answerTranslation))->toBeFalse()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($stepTranslation))->toBeFalse()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($comment))->toBeFalse();

        $answer->delete();

        expect(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($answer->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($answerTranslation->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($step->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($stepTranslation->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($questionTranslation->fresh()))->toBeFalse();

        $question->delete();

        expect(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($question->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($questionTranslation->fresh()))->toBeTrue()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($comment->fresh()))->toBeTrue();

        $category = Category::factory()->forQuestions()->create();
        $categoryTranslation = CategoryTranslation::factory()->approved()->create([
            'category_id' => $category->id,
            'language_id' => $arabic->id,
        ]);
        $tag = Tag::factory()->create();
        $tagTranslation = TagTranslation::factory()->approved()->create([
            'tag_id' => $tag->id,
            'language_id' => $arabic->id,
        ]);

        expect(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($categoryTranslation))->toBeFalse()
            ->and(VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($tagTranslation))->toBeFalse();
    });

    it('rejects malformed raw values when normalize is invoked directly without Validator', function (): void {
        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('question', [
            'category_ids' => 'not-an-array',
            'tag_ids' => [],
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('question', [
            'category_ids' => [0],
            'tag_ids' => [],
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('question_translation', [
            'language_id' => 0,
            'title' => 'Valid',
            'body' => 'Valid',
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('comment', [
            'body' => '   ',
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('comment', [
            'body' => 123,
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('methodology_step', [
            'methodology_type' => 99,
            'step_order' => 1,
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('methodology_step', [
            'methodology_type' => 1,
            'step_order' => 70000,
        ]))->toThrow(InvalidArgumentException::class);

        expect(fn (): VersionSnapshotSchema => VersionSnapshotSchema::normalize('category_translation', [
            'language_id' => 1,
            'name' => 'Valid',
            'description' => ['invalid'],
        ]))->toThrow(InvalidArgumentException::class);
    });
});
