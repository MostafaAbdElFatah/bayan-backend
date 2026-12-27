<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Languages\Models\Language;
use App\Shared\Enums\TextDirection;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Language>
 */
#[UseModel(Language::class)]
class LanguageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('[a-z]{2}-[a-z]{2}'),
            'name' => fake()->word(),
            'direction' => TextDirection::Ltr,
            'is_active' => true,
            'is_default' => false,
        ];
    }

    /**
     * Mark the language as the default active language.
     */
    public function default(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    /**
     * Mark the language as inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'is_default' => false,
        ]);
    }

    /**
     * Configure Arabic (default RTL) language attributes.
     */
    public function arabic(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => 'ar',
            'name' => 'العربية',
            'direction' => TextDirection::Rtl,
            'is_active' => true,
            'is_default' => true,
        ]);
    }

    /**
     * Configure English (LTR) language attributes.
     */
    public function english(): static
    {
        return $this->state(fn (array $attributes) => [
            'code' => 'en',
            'name' => 'English',
            'direction' => TextDirection::Ltr,
            'is_active' => true,
            'is_default' => false,
        ]);
    }
}
