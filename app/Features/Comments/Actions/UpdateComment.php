<?php

declare(strict_types=1);

namespace App\Features\Comments\Actions;

use App\Features\Comments\Models\Comment;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\VersionStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateComment
{
    /**
     * Update an active comment and append a sequential approved Version snapshot linked to the latest approved base version.
     *
     * @param  array{
     *     language_code?: string,
     *     body: string,
     * }  $attributes
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException<Comment>
     */
    public function handle(User $actor, Comment $comment, array $attributes): Comment
    {
        return DB::transaction(static function () use ($actor, $comment, $attributes): Comment {
            $lockedComment = Comment::query()
                ->withTrashed()
                ->whereKey($comment->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedComment instanceof Comment || $lockedComment->trashed()) {
                throw (new ModelNotFoundException)->setModel(Comment::class, [$comment->id]);
            }

            Gate::forUser($actor)->authorize('update', $lockedComment);

            $nextLanguageCode = $attributes['language_code'] ?? $lockedComment->language_code;
            $nextBody = $attributes['body'];

            $existingVersions = Version::query()
                ->where('versionable_type', $lockedComment->getMorphClass())
                ->where('versionable_id', $lockedComment->id)
                ->orderByDesc('version_number')
                ->lockForUpdate()
                ->get(['id', 'version_number', 'status']);

            $highestVersion = $existingVersions->first();
            $highestVersionNumber = $highestVersion instanceof Version ? $highestVersion->version_number : 0;
            $latestApprovedVersion = $existingVersions->first(
                static fn (Version $version): bool => $version->status === VersionStatus::Approved,
            );

            $lockedComment->update([
                'language_code' => $nextLanguageCode,
                'body' => $nextBody,
            ]);

            $now = now();

            Version::query()->create([
                'versionable_type' => $lockedComment->getMorphClass(),
                'versionable_id' => $lockedComment->id,
                'version_number' => $highestVersionNumber + 1,
                'base_version_id' => $latestApprovedVersion?->id,
                'snapshot' => [
                    'language_code' => $nextLanguageCode,
                    'body' => $nextBody,
                ],
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            $comment->setRawAttributes($lockedComment->getAttributes(), true);

            if ($lockedComment->user_id === $actor->id) {
                $comment->setRelation('author', $actor);
            } else {
                $comment->load('author');
            }

            return $comment;
        });
    }
}
