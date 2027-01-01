<?php

declare(strict_types=1);

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Rules\NoCategoryParentCycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('NoCategoryParentCycle validation rule', function (): void {
    it('allows null parent_id and valid cycle-free parents matching the category type', function (): void {
        $root = Category::factory()->forQuestions()->create();
        $child = Category::factory()->forQuestions()->create(['parent_id' => $root->id]);

        $nullValidator = Validator::make(
            ['parent_id' => null],
            ['parent_id' => ['nullable', new NoCategoryParentCycle(CategoryType::Question, $root->id)]],
        );
        expect($nullValidator->passes())->toBeTrue();

        $validDescendantValidator = Validator::make(
            ['parent_id' => $child->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question)]],
        );
        expect($validDescendantValidator->passes())->toBeTrue();

        $siblingRoot = Category::factory()->forQuestions()->create();
        $reparentValidator = Validator::make(
            ['parent_id' => $siblingRoot->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question, $child->id)]],
        );
        expect($reparentValidator->passes())->toBeTrue();
    });

    it('rejects self-parenting, 2-node cycles, deep ancestor cycles, type mismatches, and unknown parent IDs', function (): void {
        $root = Category::factory()->forQuestions()->create();
        $child = Category::factory()->forQuestions()->create(['parent_id' => $root->id]);
        $grandchild = Category::factory()->forQuestions()->create(['parent_id' => $child->id]);
        $answerRoot = Category::factory()->forAnswers()->create();

        // Self-reference: root -> root.
        $selfCycle = Validator::make(
            ['parent_id' => $root->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question, $root->id)]],
        );
        expect($selfCycle->fails())->toBeTrue();

        // Direct child cycle: root -> child (where child -> root).
        $directCycle = Validator::make(
            ['parent_id' => $child->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question, $root->id)]],
        );
        expect($directCycle->fails())->toBeTrue();

        // Multi-hop ancestor cycle: root -> grandchild (where grandchild -> child -> root).
        $deepCycle = Validator::make(
            ['parent_id' => $grandchild->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question, $root->id)]],
        );
        expect($deepCycle->fails())->toBeTrue();

        // CategoryType mismatch: Answer category placed under Question parent.
        $typeMismatch = Validator::make(
            ['parent_id' => $root->id],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Answer)]],
        );
        expect($typeMismatch->fails())->toBeTrue()
            ->and(
                Validator::make(
                    ['parent_id' => $answerRoot->id],
                    ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question)]],
                )->fails(),
            )->toBeTrue();

        // Unknown / malformed parent ID.
        $unknownParent = Validator::make(
            ['parent_id' => 999999],
            ['parent_id' => [new NoCategoryParentCycle(CategoryType::Question)]],
        );
        expect($unknownParent->fails())->toBeTrue();
    });
});
