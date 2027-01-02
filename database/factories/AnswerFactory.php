<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Answers\Models\Answer;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Shared\Enums\ContentStatus;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Answer>
 */
#[UseModel(Answer::class)]
class AnswerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_id' => Question::factory(),
            'user_id' => User::factory(),
            'status' => ContentStatus::Pending,
            'submitted_for_review_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ];
    }

    /**
     * Mark the answer as saved in pre-review pending state (not yet submitted to the moderation queue).
     */
    public function unsubmitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Pending,
            'submitted_for_review_at' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    /**
     * Mark the answer as pending review.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContentStatus::Pending,
            'submitted_for_review_at' => now(),
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    /**
     * Mark the answer as approved.
     */
    public function approved(): static
    {
        return $this->state(function (array $attributes): array {
            $timestamp = now();

            return [
                'status' => ContentStatus::Approved,
                'submitted_for_review_at' => $timestamp,
                'reviewed_by' => User::factory(),
                'reviewed_at' => $timestamp,
            ];
        });
    }

    /**
     * Mark the answer as rejected.
     */
    public function rejected(): static
    {
        return $this->state(function (array $attributes): array {
            $timestamp = now();

            return [
                'status' => ContentStatus::Rejected,
                'submitted_for_review_at' => $timestamp,
                'reviewed_by' => User::factory(),
                'reviewed_at' => $timestamp,
            ];
        });
    }
}
