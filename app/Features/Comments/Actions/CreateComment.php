<?php

declare(strict_types=1);

namespace App\Features\Comments\Actions;

use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateComment
{
    /**
     * Create a discussion comment on a published question and record its initial Version #1 snapshot.
     *
     * @param  array{
     *     language_code: string,
     *     body: string,
     * }  $attributes
     *
     * @throws AuthorizationException
     */
    public function handle(User $actor, Question $question, array $attributes): Comment
    {
        Gate::forUser($actor)->authorize('create', [Comment::class, $question]);

        return DB::transaction(static function () use ($actor, $question, $attributes): Comment {
            $now = now();

            $comment = Comment::query()->create([
                'question_id' => $question->id,
                'user_id' => $actor->id,
                'language_code' => $attributes['language_code'],
                'body' => $attributes['body'],
            ]);

            Version::query()->create([
                'versionable_type' => $comment->getMorphClass(),
                'versionable_id' => $comment->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'language_code' => $comment->language_code,
                    'body' => $comment->body,
                ],
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $comment->setRelation('author', $actor);

            return $comment;
        });
    }
}
