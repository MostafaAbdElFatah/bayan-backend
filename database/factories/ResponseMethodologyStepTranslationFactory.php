<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Languages\Models\Language;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResponseMethodologyStepTranslation>
 */
#[UseModel(ResponseMethodologyStepTranslation::class)]
class ResponseMethodologyStepTranslationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'step_id' => ResponseMethodologyStep::factory(),
            'language_id' => Language::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->paragraph(),
            'status' => ContentStatus::Pending,
            'translated_by' => User::factory(),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    /**
     * Mark the translation as pending review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    /**
     * Mark the translation as approved.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Approved,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Mark the translation as rejected.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Rejected,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }
}
