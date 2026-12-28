<?php

declare(strict_types=1);

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Rules\MatchingCategoryType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('passes when the category exists and matches the expected category type', function (
    CategoryType $expectedType,
    bool $castIdToString,
): void {
    $category = Category::factory()->create(['type' => $expectedType]);
    $inputValue = $castIdToString ? (string) $category->id : $category->id;

    $validator = Validator::make(
        ['category_ids' => [$inputValue]],
        ['category_ids.*' => [new MatchingCategoryType($expectedType)]],
    );

    expect($validator->passes())->toBeTrue();
})->with([
    'question category with integer ID' => [CategoryType::Question, false],
    'question category with numeric string ID' => [CategoryType::Question, true],
    'answer category with integer ID' => [CategoryType::Answer, false],
    'answer category with numeric string ID' => [CategoryType::Answer, true],
]);

it('rejects an answer-typed category when a question category is required with an English error message', function (): void {
    app()->setLocale('en');
    $answerCategory = Category::factory()->forAnswers()->create();

    $validator = Validator::make(
        ['category_ids' => [$answerCategory->id]],
        ['category_ids.*' => [new MatchingCategoryType(CategoryType::Question)]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->first('category_ids.0'))
        ->toBe('The selected category must be a valid question category.');
});

it('rejects a question-typed category when an answer category is required with a localized Arabic error message', function (): void {
    app()->setLocale('ar');
    $questionCategory = Category::factory()->forQuestions()->create();

    $validator = Validator::make(
        ['category_ids' => [$questionCategory->id]],
        ['category_ids.*' => [new MatchingCategoryType(CategoryType::Answer)]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->first('category_ids.0'))
        ->toBe('يجب أن يكون التصنيف المحدد تصنيف إجابات صالحاً.');
});

it('rejects non-existent category identifiers', function (): void {
    $existingCategory = Category::factory()->forQuestions()->create();

    $validator = Validator::make(
        ['category_ids' => [$existingCategory->id + 999]],
        ['category_ids.*' => [new MatchingCategoryType(CategoryType::Question)]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->keys())->toBe(['category_ids.0']);
});

it('rejects malformed or non-positive category identifiers without querying the database', function (mixed $invalidId): void {
    DB::enableQueryLog();
    DB::flushQueryLog();

    $validator = Validator::make(
        ['category_id' => $invalidId],
        ['category_id' => ['present', new MatchingCategoryType(CategoryType::Question)]],
    );

    $executedQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($validator->fails())->toBeTrue();
    expect($executedQueries)->toBe([]);
})->with([
    'zero integer' => [0],
    'negative integer' => [-4],
    'zero string' => ['0'],
    'leading-zero string' => ['05'],
    'negative numeric string' => ['-7'],
    'alphabetic string' => ['epistemology'],
    'alphanumeric string' => ['12abc'],
    '64-bit integer overflow string' => ['999999999999999999999999999'],
    'floating-point number' => [2.5],
    'boolean true' => [true],
    'nested array' => [[1]],
]);

it('batches wildcard array category lookups into a single query per validator run', function (): void {
    $firstQuestionCategory = Category::factory()->forQuestions()->create();
    $secondQuestionCategory = Category::factory()->forQuestions()->create();
    $thirdQuestionCategory = Category::factory()->forQuestions()->create();
    $answerCategory = Category::factory()->forAnswers()->create();
    $missingCategoryId = $answerCategory->id + 500;

    DB::enableQueryLog();
    DB::flushQueryLog();

    $validator = Validator::make(
        [
            'category_ids' => [
                $firstQuestionCategory->id,
                $secondQuestionCategory->id,
                $answerCategory->id,
                $missingCategoryId,
                $thirdQuestionCategory->id,
            ],
        ],
        [
            'category_ids.*' => [new MatchingCategoryType(CategoryType::Question)],
        ],
    );

    $passes = $validator->passes();
    $executedQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($passes)->toBeFalse();
    expect($executedQueries)->toHaveCount(1);
    expect($validator->errors()->keys())->toBe(['category_ids.2', 'category_ids.3']);
});

it('resets cached category lookups across distinct validator instances when persisted category types change', function (): void {
    $category = Category::factory()->forQuestions()->create();
    $rule = new MatchingCategoryType(CategoryType::Question);

    $initialValidator = Validator::make(
        ['category_id' => $category->id],
        ['category_id' => [$rule]],
    );

    expect($initialValidator->passes())->toBeTrue();

    $category->update(['type' => CategoryType::Answer]);

    $subsequentValidator = Validator::make(
        ['category_id' => $category->id],
        ['category_id' => [$rule]],
    );

    expect($subsequentValidator->fails())->toBeTrue();
});

it('evaluates directly via validate without a bound validator instance', function (): void {
    $questionCategory = Category::factory()->forQuestions()->create();
    $answerCategory = Category::factory()->forAnswers()->create();
    $rule = new MatchingCategoryType(CategoryType::Question);
    $recordedKeys = [];

    $fail = static function (string $message) use (&$recordedKeys): PotentiallyTranslatedString {
        $recordedKeys[] = $message;

        return new PotentiallyTranslatedString($message, app('translator'));
    };

    $rule->validate('category_id', $questionCategory->id, $fail);
    expect($recordedKeys)->toBe([]);

    $rule->validate('category_id', $answerCategory->id, $fail);
    expect($recordedKeys)->toBe(['validation.matching_question_category']);
});
