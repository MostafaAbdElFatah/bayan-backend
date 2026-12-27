<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
#[UseModel(Category::class)]
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'type' => CategoryType::Question,
            'slug' => fake()->unique()->slug(2),
        ];
    }

    /**
     * Configure a question-scoped category.
     */
    public function forQuestions(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CategoryType::Question,
        ]);
    }

    /**
     * Configure an answer-scoped category.
     */
    public function forAnswers(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CategoryType::Answer,
        ]);
    }
}
