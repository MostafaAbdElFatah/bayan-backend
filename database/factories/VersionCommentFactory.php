<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VersionComment>
 */
#[UseModel(VersionComment::class)]
class VersionCommentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'version_id' => Version::factory(),
            'user_id' => User::factory(),
            'comment_type' => VersionCommentType::General,
            'body' => fake()->sentence(10),
        ];
    }

    /**
     * Configure a general editorial comment.
     */
    public function general(): static
    {
        return $this->state(fn (array $attributes) => [
            'comment_type' => VersionCommentType::General,
        ]);
    }

    /**
     * Configure a change-request editorial comment.
     */
    public function changeRequest(): static
    {
        return $this->state(fn (array $attributes) => [
            'comment_type' => VersionCommentType::ChangeRequest,
        ]);
    }

    /**
     * Configure a rejection editorial comment.
     */
    public function rejection(): static
    {
        return $this->state(fn (array $attributes) => [
            'comment_type' => VersionCommentType::Rejection,
        ]);
    }
}
