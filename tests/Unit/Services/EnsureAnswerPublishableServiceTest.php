<?php

declare(strict_types=1);

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Exceptions\UnpublishableAnswerException;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Answers\Services\EnsureAnswerPublishableService;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Tests\TestCase;

uses(TestCase::class);

function makeHydratedAnswerForPublishability(
    string $shortAnswer = 'Concise scholarly conclusion.',
    string $detailedAnswer = 'Detailed cited explanation [Ref: Source p.12].',
    array $steps = [
        [
            'step_order' => 1,
            'methodology_type' => MethodologyType::Analytical,
            'name' => 'Premise verification',
            'description' => 'Verify textual premises before drawing conclusions.',
        ],
    ],
    int $languageId = 1,
): Answer {
    $answer = new Answer([
        'question_id' => 10,
        'user_id' => 5,
        'status' => ContentStatus::Pending,
    ]);
    $answer->id = 42;

    $translation = new AnswerTranslation([
        'answer_id' => 42,
        'language_id' => $languageId,
        'short_answer' => $shortAnswer,
        'detailed_answer' => $detailedAnswer,
        'status' => ContentStatus::Pending,
        'translated_by' => 5,
    ]);
    $answer->setRelation('translations', new Collection([$translation]));

    $stepModels = [];

    foreach ($steps as $index => $stepData) {
        $step = new ResponseMethodologyStep([
            'answer_id' => 42,
            'methodology_type' => $stepData['methodology_type'],
            'step_order' => $stepData['step_order'],
        ]);
        $step->id = 100 + $index;

        $stepTranslations = [];

        if (($stepData['include_translation'] ?? true) === true) {
            $stepTranslations[] = new ResponseMethodologyStepTranslation([
                'step_id' => $step->id,
                'language_id' => $stepData['language_id'] ?? $languageId,
                'name' => $stepData['name'],
                'description' => $stepData['description'],
                'status' => ContentStatus::Pending,
                'translated_by' => 5,
            ]);
        }

        $step->setRelation('translations', new Collection($stepTranslations));
        $stepModels[] = $step;
    }

    $answer->setRelation('methodologySteps', new Collection($stepModels));

    return $answer;
}

it('passes with zero missing requirements when short_answer, detailed_answer, and at least one translated methodology step exist', function (): void {
    $service = new EnsureAnswerPublishableService;
    $answer = makeHydratedAnswerForPublishability();

    expect($service->missingRequirements($answer))->toBe([]);

    $service->ensurePublishable($answer);
});

it('identifies blank short_answer, blank detailed_answer, and missing methodology steps', function (
    string $shortAnswer,
    string $detailedAnswer,
    array $steps,
    array $expectedMissing,
): void {
    $service = new EnsureAnswerPublishableService;
    $answer = makeHydratedAnswerForPublishability($shortAnswer, $detailedAnswer, $steps);

    expect($service->missingRequirements($answer))->toBe($expectedMissing);
})->with([
    'whitespace-only short_answer' => [
        '   ',
        'Detailed scholarly explanation.',
        [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Descriptive,
                'name' => 'Step 1',
                'description' => 'Step 1 description.',
            ],
        ],
        ['short_answer'],
    ],
    'whitespace-only detailed_answer' => [
        'Concise summary.',
        "\n\t ",
        [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Experimental,
                'name' => 'Step 1',
                'description' => 'Step 1 description.',
            ],
        ],
        ['detailed_answer'],
    ],
    'zero methodology steps' => [
        'Concise summary.',
        'Detailed scholarly explanation.',
        [],
        ['methodology_steps'],
    ],
    'step missing matching language translation' => [
        'Concise summary.',
        'Detailed scholarly explanation.',
        [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Historical,
                'name' => 'French only step',
                'description' => 'Translated in another language ID.',
                'language_id' => 99,
            ],
        ],
        ['methodology_steps'],
    ],
    'step with blank translated name or description' => [
        'Concise summary.',
        'Detailed scholarly explanation.',
        [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Inductive,
                'name' => '   ',
                'description' => 'Valid description.',
            ],
        ],
        ['methodology_steps'],
    ],
    'all three components missing simultaneously' => [
        '',
        '',
        [],
        ['short_answer', 'detailed_answer', 'methodology_steps'],
    ],
]);

it('throws UnpublishableAnswerException (HTTP 422 UNPUBLISHABLE_ANSWER) listing missing requirements when ensurePublishable fails', function (): void {
    $service = new EnsureAnswerPublishableService;
    $incompleteAnswer = makeHydratedAnswerForPublishability(
        shortAnswer: 'Concise summary.',
        detailedAnswer: 'Detailed scholarly explanation.',
        steps: [],
    );

    try {
        $service->ensurePublishable($incompleteAnswer);
        $this->fail('Expected UnpublishableAnswerException was not thrown.');
    } catch (UnpublishableAnswerException $exception) {
        expect($exception->getCode())->toBe(HttpResponse::HTTP_UNPROCESSABLE_ENTITY);
        expect($exception->answerId)->toBe(42);
        expect($exception->missingRequirements)->toBe(['methodology_steps']);
        expect($exception->context()['error_code'])->toBe(UnpublishableAnswerException::ERROR_CODE);
    }
});

it('rejects steps with blank description, duplicate or non-positive step_order, or invalid raw methodology_type', function (): void {
    $service = new EnsureAnswerPublishableService;

    $blankDescriptionAnswer = makeHydratedAnswerForPublishability(
        steps: [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Analytical,
                'name' => 'Valid step title',
                'description' => " \t\n ",
            ],
        ],
    );

    $duplicateOrderAnswer = makeHydratedAnswerForPublishability(
        steps: [
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Descriptive,
                'name' => 'First step',
                'description' => 'First step description.',
            ],
            [
                'step_order' => 1,
                'methodology_type' => MethodologyType::Deductive,
                'name' => 'Conflicting duplicate step',
                'description' => 'Second step reusing step_order 1.',
            ],
        ],
    );

    $nonPositiveOrderAnswer = makeHydratedAnswerForPublishability(
        steps: [
            [
                'step_order' => 0,
                'methodology_type' => MethodologyType::Historical,
                'name' => 'Zero-order step',
                'description' => 'Step order below 1.',
            ],
        ],
    );

    $invalidRawMethodologyAnswer = makeHydratedAnswerForPublishability();
    /** @var Collection<int, ResponseMethodologyStep> $hydratedSteps */
    $hydratedSteps = $invalidRawMethodologyAnswer->getRelation('methodologySteps');
    $hydratedSteps->firstOrFail()->setRawAttributes([
        'id' => 100,
        'answer_id' => 42,
        'methodology_type' => 99,
        'step_order' => 1,
    ]);

    expect($service->missingRequirements($blankDescriptionAnswer))->toBe(['methodology_steps']);
    expect($service->missingRequirements($duplicateOrderAnswer))->toBe(['methodology_steps']);
    expect($service->missingRequirements($nonPositiveOrderAnswer))->toBe(['methodology_steps']);
    expect($service->missingRequirements($invalidRawMethodologyAnswer))->toBe(['methodology_steps']);
});

it('evaluates explicit target language IDs and prevents cross-language false positives when no single language is complete', function (): void {
    $service = new EnsureAnswerPublishableService;

    $answer = new Answer([
        'question_id' => 10,
        'user_id' => 5,
        'status' => ContentStatus::Pending,
    ]);

    $arabicCompleteText = new AnswerTranslation([
        'language_id' => 1,
        'short_answer' => 'خلاصة عربية مكتملة.',
        'detailed_answer' => 'تفصيل عربي مكتمل.',
        'status' => ContentStatus::Pending,
        'translated_by' => 5,
    ]);
    $englishIncompleteText = new AnswerTranslation([
        'language_id' => 2,
        'short_answer' => '   ',
        'detailed_answer' => 'English detailed body.',
        'status' => ContentStatus::Pending,
        'translated_by' => 5,
    ]);
    $answer->setRelation('translations', new Collection([$arabicCompleteText, $englishIncompleteText]));

    $englishOnlyStep = new ResponseMethodologyStep([
        'methodology_type' => MethodologyType::Comparative,
        'step_order' => 1,
    ]);
    $englishOnlyStep->setRelation('translations', new Collection([
        new ResponseMethodologyStepTranslation([
            'language_id' => 2,
            'name' => 'Comparative step',
            'description' => 'Translated only in English while Arabic lacks steps.',
            'status' => ContentStatus::Pending,
            'translated_by' => 5,
        ]),
    ]));
    $answer->setRelation('methodologySteps', new Collection([$englishOnlyStep]));

    expect($service->missingRequirements($answer))->not->toBe([]);
    expect($service->missingRequirements($answer, languageId: 1))->toBe(['methodology_steps']);
    expect($service->missingRequirements($answer, languageId: 2))->toBe(['short_answer']);
    expect($service->missingRequirements($answer, languageId: 3))->toBe([
        'short_answer',
        'detailed_answer',
        'methodology_steps',
    ]);

    $unloadedEmptyAnswer = new Answer;
    expect($service->missingRequirements($unloadedEmptyAnswer))->toBe([
        'short_answer',
        'detailed_answer',
        'methodology_steps',
    ]);
});
