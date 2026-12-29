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
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

it('registers the enforced morph map for user, categorizable, and all 9 versionable aliases', function (): void {
    expect(Relation::requiresMorphMap())->toBeTrue()
        ->and(Relation::morphMap())->toBe([
            'user' => User::class,
            'question' => Question::class,
            'answer' => Answer::class,
            'comment' => Comment::class,
            'methodology_step' => ResponseMethodologyStep::class,
            'question_translation' => QuestionTranslation::class,
            'answer_translation' => AnswerTranslation::class,
            'category_translation' => CategoryTranslation::class,
            'tag_translation' => TagTranslation::class,
            'methodology_step_translation' => ResponseMethodologyStepTranslation::class,
        ]);
});

it('supports language scopes and full domain model relations with soft deletes and morph aliases', function (): void {
    $author = User::factory()->create();
    $reviewer = User::factory()->create();

    $arabic = Language::create([
        'code' => 'ar',
        'name' => 'Arabic',
        'direction' => TextDirection::Rtl,
        'is_active' => true,
        'is_default' => true,
    ]);
    Language::create([
        'code' => 'fr',
        'name' => 'French',
        'direction' => TextDirection::Ltr,
        'is_active' => false,
        'is_default' => false,
    ]);

    expect(Language::query()->active()->pluck('code')->all())->toBe(['ar'])
        ->and(Language::query()->default()->first()?->direction)->toBe(TextDirection::Rtl);

    $rootCategory = Category::create([
        'type' => CategoryType::Question,
        'slug' => 'root-topic',
    ]);
    $childCategory = Category::create([
        'parent_id' => $rootCategory->id,
        'type' => CategoryType::Question,
        'slug' => 'child-topic',
    ]);
    $categoryTranslation = $childCategory->translations()->create([
        'language_id' => $arabic->id,
        'name' => 'Child Topic',
        'description' => 'Localized description',
        'status' => ContentStatus::Approved,
        'translated_by' => $author->id,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);

    $answerCategory = Category::create([
        'type' => CategoryType::Answer,
        'slug' => 'answer-topic',
    ]);

    $tag = Tag::create(['slug' => 'epistemology']);
    $tagTranslation = $tag->translations()->create([
        'language_id' => $arabic->id,
        'name' => 'Epistemology',
        'status' => ContentStatus::Approved,
        'translated_by' => $author->id,
    ]);

    $question = Question::create([
        'user_id' => $author->id,
        'status' => ContentStatus::Approved,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);
    $relatedQuestion = Question::create([
        'user_id' => $author->id,
        'status' => ContentStatus::Approved,
    ]);

    $questionTranslation = $question->translations()->create([
        'language_id' => $arabic->id,
        'title' => 'Sample Question',
        'body' => 'Detailed question body.',
        'status' => ContentStatus::Approved,
        'translated_by' => $author->id,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);

    $question->categories()->attach($childCategory->id);
    $question->tags()->attach($tag->id);
    $question->relatedQuestions()->attach($relatedQuestion->id);

    $answer = Answer::create([
        'question_id' => $question->id,
        'user_id' => $author->id,
        'status' => ContentStatus::Approved,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);
    $answer->categories()->attach($answerCategory->id);
    $answerTranslation = $answer->translations()->create([
        'language_id' => $arabic->id,
        'short_answer' => 'Short answer.',
        'detailed_answer' => 'Detailed answer.',
        'status' => ContentStatus::Approved,
        'translated_by' => $author->id,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);

    $stepTwo = ResponseMethodologyStep::create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Analytical,
        'step_order' => 2,
    ]);
    $stepOne = ResponseMethodologyStep::create([
        'answer_id' => $answer->id,
        'methodology_type' => MethodologyType::Descriptive,
        'step_order' => 1,
    ]);
    $stepTranslation = $stepOne->translations()->create([
        'language_id' => $arabic->id,
        'name' => 'Step One',
        'description' => 'Step description.',
        'status' => ContentStatus::Approved,
        'translated_by' => $author->id,
    ]);

    $comment = Comment::create([
        'question_id' => $question->id,
        'user_id' => $author->id,
        'body' => 'Helpful context.',
    ]);

    $versionOne = $questionTranslation->versions()->create([
        'version_number' => 1,
        'snapshot' => ['language_id' => $arabic->id, 'title' => 'Sample Question', 'body' => 'v1'],
        'status' => VersionStatus::Approved,
        'submitted_by' => $author->id,
        'reviewed_by' => $reviewer->id,
        'reviewed_at' => now(),
    ]);
    $versionTwo = $questionTranslation->versions()->create([
        'version_number' => 2,
        'base_version_id' => $versionOne->id,
        'snapshot' => ['language_id' => $arabic->id, 'title' => 'Updated Question', 'body' => 'v2'],
        'status' => VersionStatus::Pending,
        'submitted_by' => $author->id,
    ]);
    $versionComment = $versionTwo->comments()->create([
        'user_id' => $reviewer->id,
        'comment_type' => VersionCommentType::ChangeRequest,
        'body' => 'Please clarify wording.',
    ]);

    expect($rootCategory->children)->toHaveCount(1)
        ->and($childCategory->parent?->id)->toBe($rootCategory->id)
        ->and($childCategory->questions->pluck('id')->all())->toBe([$question->id])
        ->and($answerCategory->answers->pluck('id')->all())->toBe([$answer->id])
        ->and($question->categories->first()?->pivot)->toBeInstanceOf(Categorizable::class)
        ->and($question->categories->first()?->pivot->getTable())->toBe('categorizables')
        ->and($question->categories->first()?->pivot->getAttribute('categorizable_type'))->toBe('question')
        ->and($answer->categories->first()?->pivot)->toBeInstanceOf(Categorizable::class)
        ->and($answer->categories->first()?->pivot->getAttribute('categorizable_type'))->toBe('answer')
        ->and($categoryTranslation->language->id)->toBe($arabic->id)
        ->and($tag->questions)->toHaveCount(1)
        ->and($tagTranslation->translator->id)->toBe($author->id)
        ->and($question->relatedQuestions->pluck('id')->all())->toBe([$relatedQuestion->id])
        ->and($relatedQuestion->inverseRelatedQuestions->pluck('id')->all())->toBe([$question->id])
        ->and($answer->methodologySteps->pluck('step_order')->all())->toBe([1, 2])
        ->and($answer->categories->pluck('id')->all())->toBe([$answerCategory->id])
        ->and($answerTranslation->answer->id)->toBe($answer->id)
        ->and($stepTwo->methodology_type)->toBe(MethodologyType::Analytical)
        ->and($stepTranslation->step->id)->toBe($stepOne->id)
        ->and($comment->question->id)->toBe($question->id)
        ->and($comment->author->id)->toBe($author->id)
        ->and($versionOne->versionable_type)->toBe('question_translation')
        ->and($versionOne->snapshot)->toBe(['language_id' => $arabic->id, 'title' => 'Sample Question', 'body' => 'v1'])
        ->and($versionOne->updated_at)->toBeNull()
        ->and($versionTwo->baseVersion?->id)->toBe($versionOne->id)
        ->and($versionOne->derivedVersions->pluck('id')->all())->toBe([$versionTwo->id])
        ->and($questionTranslation->latestApprovedVersion?->id)->toBe($versionOne->id)
        ->and($questionTranslation->latestVersion?->id)->toBe($versionTwo->id)
        ->and($versionComment->comment_type)->toBe(VersionCommentType::ChangeRequest)
        ->and($versionComment->author->id)->toBe($reviewer->id)
        ->and($versionComment->version->id)->toBe($versionTwo->id);

    $comment->delete();
    $answer->delete();
    $question->delete();

    expect(Comment::query()->find($comment->id))->toBeNull()
        ->and(Comment::withTrashed()->find($comment->id))->not->toBeNull()
        ->and(Answer::query()->find($answer->id))->toBeNull()
        ->and(Answer::withTrashed()->find($answer->id))->not->toBeNull()
        ->and(Question::query()->find($question->id))->toBeNull()
        ->and(Question::withTrashed()->find($question->id))->not->toBeNull()
        ->and(Version::query()->find($versionOne->id))->not->toBeNull();
});

it('normalizes legacy string enum values in versions.snapshot on read and restore without rewriting persisted history', function (): void {
    $author = User::factory()->create();
    $question = Question::factory()->approved()->create(['user_id' => $author->id]);
    $answer = Answer::factory()->pending()->create([
        'question_id' => $question->id,
        'user_id' => $author->id,
    ]);

    $rawHistoricalJson = json_encode([
        'question_id' => $question->id,
        'status' => ContentStatus::Approved->wireValue(),
    ], JSON_THROW_ON_ERROR);

    $versionId = DB::table('versions')->insertGetId([
        'versionable_type' => $answer->getMorphClass(),
        'versionable_id' => $answer->id,
        'version_number' => 1,
        'base_version_id' => null,
        'snapshot' => $rawHistoricalJson,
        'status' => VersionStatus::Pending->value,
        'submitted_by' => $author->id,
        'created_at' => now(),
    ]);

    $version = Version::query()->findOrFail($versionId);

    expect($version->snapshot)->toBe([
        'question_id' => $question->id,
        'status' => ContentStatus::Approved->value,
    ]);

    $restoredAnswer = $version->fillVersionable(new Answer);
    expect($restoredAnswer->question_id)->toBe($question->id)
        ->and($restoredAnswer->status)->toBe(ContentStatus::Approved);

    // Updating another column on Version must never rewrite the untouched historical JSONB payload.
    $version->update(['status' => VersionStatus::Approved]);

    $persistedRawSnapshot = (string) DB::table('versions')
        ->where('id', $versionId)
        ->value('snapshot');
    $persistedDecoded = json_decode($persistedRawSnapshot, true, 512, JSON_THROW_ON_ERROR);

    expect($persistedDecoded['status'])->toBe(ContentStatus::Approved->wireValue());
});
