<?php

declare(strict_types=1);

namespace App\Features\Questions\Actions;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\RelatedQuestion;
use App\Features\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class SyncRelatedQuestions
{
    /**
     * Persist a canonical bidirectional `(min(a, b), max(a, b))` related-question pair (`FR-006`).
     */
    public function link(User $actor, Question $question, Question $relatedQuestion): RelatedQuestion
    {
        Gate::forUser($actor)->authorize('manageRelated', Question::class);

        if ($question->id === $relatedQuestion->id) {
            throw new InvalidArgumentException('A question cannot be linked to itself.');
        }

        [$lowerId, $higherId] = [
            min($question->id, $relatedQuestion->id),
            max($question->id, $relatedQuestion->id),
        ];

        return DB::transaction(static function () use ($lowerId, $higherId): RelatedQuestion {
            Question::query()
                ->whereIn('id', [$lowerId, $higherId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            /** @var RelatedQuestion|null $existing */
            $existing = RelatedQuestion::query()
                ->where('question_id', $lowerId)
                ->where('related_question_id', $higherId)
                ->first();

            if ($existing instanceof RelatedQuestion) {
                return $existing;
            }

            /** @var RelatedQuestion $created */
            $created = RelatedQuestion::query()->create([
                'question_id' => $lowerId,
                'related_question_id' => $higherId,
            ]);

            return $created;
        });
    }

    /**
     * Remove a canonical bidirectional related-question pair regardless of parameter direction (`FR-006`).
     */
    public function unlink(User $actor, Question $question, Question $relatedQuestion): void
    {
        Gate::forUser($actor)->authorize('manageRelated', Question::class);

        if ($question->id === $relatedQuestion->id) {
            return;
        }

        [$lowerId, $higherId] = [
            min($question->id, $relatedQuestion->id),
            max($question->id, $relatedQuestion->id),
        ];

        DB::transaction(static function () use ($lowerId, $higherId): void {
            RelatedQuestion::query()
                ->where('question_id', $lowerId)
                ->where('related_question_id', $higherId)
                ->delete();
        });
    }
}
