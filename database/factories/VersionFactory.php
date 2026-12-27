<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Version>
 */
#[UseModel(Version::class)]
class VersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'versionable_type' => 'question_translation',
            'versionable_id' => QuestionTranslation::factory(),
            'version_number' => 1,
            'base_version_id' => null,
            'snapshot' => [
                'title' => fake()->sentence(5),
                'body' => fake()->paragraph(),
            ],
            'status' => VersionStatus::Pending,
            'submitted_by' => User::factory(),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    /**
     * Attach the version to a specific versionable model using its morph alias.
     */
    public function forVersionable(Model $versionable): static
    {
        return $this->state(fn (array $attributes) => [
            'versionable_type' => $versionable->getMorphClass(),
            'versionable_id' => $versionable->getKey(),
        ]);
    }

    /**
     * Mark the version as pending review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VersionStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    /**
     * Mark the version as approved.
     */
    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VersionStatus::Approved,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Mark the version as rejected.
     */
    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => VersionStatus::Rejected,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }
}
