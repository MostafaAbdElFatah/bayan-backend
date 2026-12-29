<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Rules\DistinctMethodologyStepOrder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Tests\TestCase;

uses(TestCase::class);

it('passes for an empty steps collection or valid steps across all seven methodology types', function (): void {
    $emptyValidator = Validator::make(
        ['steps' => []],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    $allSevenSteps = array_map(
        static fn (MethodologyType $type): array => [
            'step_order' => $type->value,
            'methodology_type' => $type->value,
            'name' => "Step {$type->value}",
            'description' => "Description for {$type->name}.",
        ],
        MethodologyType::cases(),
    );

    $populatedValidator = Validator::make(
        ['steps' => $allSevenSteps],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($emptyValidator->passes())->toBeTrue();
    expect($populatedValidator->passes())->toBeTrue();
});

it('accepts canonical numeric strings and MethodologyType enum instances as well as repeated methodology_type values on distinct step orders', function (): void {
    $validator = Validator::make(
        [
            'steps' => [
                [
                    'step_order' => '1',
                    'methodology_type' => '3',
                ],
                [
                    'step_order' => 2,
                    'methodology_type' => MethodologyType::Analytical,
                ],
                [
                    'step_order' => '5',
                    'methodology_type' => '7',
                ],
            ],
        ],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($validator->passes())->toBeTrue();
});

it('rejects duplicate step_order values across integer and numeric string representations with localized messages', function (): void {
    app()->setLocale('en');

    $englishValidator = Validator::make(
        [
            'steps' => [
                ['step_order' => 1, 'methodology_type' => MethodologyType::Descriptive->value],
                ['step_order' => '1', 'methodology_type' => MethodologyType::Analytical->value],
                ['step_order' => 1, 'methodology_type' => MethodologyType::Deductive->value],
            ],
        ],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($englishValidator->fails())->toBeTrue();
    expect($englishValidator->errors()->keys())->toBe([
        'steps.1.step_order',
        'steps.2.step_order',
    ]);
    expect($englishValidator->errors()->first('steps.1.step_order'))
        ->toBe('Each methodology step must have a unique step order.');

    app()->setLocale('ar');

    $arabicValidator = Validator::make(
        [
            'steps' => [
                ['step_order' => 2, 'methodology_type' => MethodologyType::Historical->value],
                ['step_order' => 2, 'methodology_type' => MethodologyType::Comparative->value],
            ],
        ],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($arabicValidator->fails())->toBeTrue();
    expect($arabicValidator->errors()->first('steps.1.step_order'))
        ->toBe('يجب أن تحمل كل خطوة منهجية قيمة ترتيب الخطوة فريدة غير مكررة.');
});

it('rejects missing, non-positive, or malformed step_order values with localized messages', function (mixed $invalidOrder): void {
    app()->setLocale('en');

    $step = ['methodology_type' => MethodologyType::Descriptive->value];

    if ($invalidOrder !== '__MISSING__') {
        $step['step_order'] = $invalidOrder;
    }

    $validator = Validator::make(
        ['steps' => [$step]],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->keys())->toBe(['steps.0.step_order']);
    expect($validator->errors()->first('steps.0.step_order'))
        ->toBe('The step order must be a positive integer.');
})->with([
    'missing key' => ['__MISSING__'],
    'null value' => [null],
    'zero integer' => [0],
    'negative integer' => [-2],
    'zero string' => ['0'],
    'leading-zero string' => ['01'],
    'negative numeric string' => ['-5'],
    'alphabetic string' => ['first'],
    '64-bit integer overflow string' => ['999999999999999999999999999'],
    'floating-point number' => [1.5],
    'boolean true' => [true],
    'nested array' => [[1]],
]);

it('rejects methodology_type values outside 1..7 or malformed representations with localized English and Arabic messages', function (mixed $invalidType): void {
    app()->setLocale('en');

    $step = ['step_order' => 1];

    if ($invalidType !== '__MISSING__') {
        $step['methodology_type'] = $invalidType;
    }

    $validator = Validator::make(
        ['steps' => [$step]],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->keys())->toBe(['steps.0.methodology_type']);
    expect($validator->errors()->first('steps.0.methodology_type'))
        ->toBe('The selected methodology type must be between 1 and 7.');
})->with([
    'missing key' => ['__MISSING__'],
    'null value' => [null],
    'zero below minimum' => [0],
    'negative integer' => [-1],
    'eight above maximum' => [8],
    'ninety-nine out of range' => [99],
    'zero string' => ['0'],
    'eight string' => ['8'],
    'leading-zero string' => ['03'],
    'enum name string' => ['descriptive'],
    'empty string' => [''],
    'floating-point number' => [3.5],
    'boolean true' => [true],
    'nested array' => [[3]],
]);

it('localizes invalid step_order and out-of-range methodology_type messages in Arabic and reports multiple step violations in one pass', function (): void {
    app()->setLocale('ar');

    $validator = Validator::make(
        [
            'steps' => [
                [
                    'step_order' => 1,
                    'methodology_type' => 99,
                ],
                [
                    'step_order' => 1,
                    'methodology_type' => MethodologyType::Descriptive->value,
                ],
                [
                    'step_order' => 0,
                    'methodology_type' => 8,
                ],
            ],
        ],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->keys())->toBe([
        'steps.0.methodology_type',
        'steps.1.step_order',
        'steps.2.step_order',
        'steps.2.methodology_type',
    ]);
    expect($validator->errors()->first('steps.0.methodology_type'))
        ->toBe('يجب أن يكون نوع المنهجية المحدد رقماً بين 1 و7.');
    expect($validator->errors()->first('steps.2.step_order'))
        ->toBe('يجب أن يكون ترتيب الخطوة عدداً صحيحاً موجباً.');
});

it('fails gracefully when the outer steps payload or an inner step item is not an array', function (): void {
    $nonArrayOuterValidator = Validator::make(
        ['steps' => 'not-an-array'],
        ['steps' => ['present', new DistinctMethodologyStepOrder]],
    );

    $nonArrayItemValidator = Validator::make(
        ['steps' => ['not-a-step-array']],
        ['steps' => [new DistinctMethodologyStepOrder]],
    );

    expect($nonArrayOuterValidator->fails())->toBeTrue();
    expect($nonArrayOuterValidator->errors()->keys())->toBe(['steps']);

    expect($nonArrayItemValidator->fails())->toBeTrue();
    expect($nonArrayItemValidator->errors()->keys())->toBe(['steps.0']);
});

it('evaluates directly via validate without a bound validator instance', function (): void {
    $rule = new DistinctMethodologyStepOrder;
    $recordedFailures = [];

    $fail = static function (string $attributeOrMessage, ?string $message = null) use (&$recordedFailures): PotentiallyTranslatedString {
        $translationKey = $message ?? $attributeOrMessage;
        $targetAttribute = $message !== null ? $attributeOrMessage : 'steps';
        $recordedFailures[$targetAttribute] = $translationKey;

        return new PotentiallyTranslatedString($translationKey, app('translator'));
    };

    $rule->validate('steps', [
        ['step_order' => 1, 'methodology_type' => 1],
        ['step_order' => 2, 'methodology_type' => 7],
    ], $fail);

    expect($recordedFailures)->toBe([]);

    $rule->validate('steps', [
        ['step_order' => 1, 'methodology_type' => 9],
        ['step_order' => 1, 'methodology_type' => 2],
    ], $fail);

    expect($recordedFailures)->toBe([
        'steps.0.methodology_type' => 'validation.invalid_methodology_type',
        'steps.1.step_order' => 'validation.distinct_methodology_step_order',
    ]);
});
