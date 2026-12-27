<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\ResponseMethodologyStep;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResponseMethodologyStep>
 */
#[UseModel(ResponseMethodologyStep::class)]
class ResponseMethodologyStepFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'answer_id' => Answer::factory(),
            'methodology_type' => fake()->randomElement(MethodologyType::cases()),
            'step_order' => 1,
        ];
    }
}
