<?php

declare(strict_types=1);

namespace App\Features\Versioning\Actions;

use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use App\Features\Versioning\Models\VersionComment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class AddVersionComment
{
    /**
     * Persist a typed editorial `VersionComment` (`general`, `change_request`, or `rejection`) on a `Version`.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(
        User $actor,
        Version $version,
        VersionCommentType $commentType,
        string $body,
    ): VersionComment {
        $trimmedBody = trim($body);

        if ($trimmedBody === '' || mb_strlen($trimmedBody) < 3) {
            throw ValidationException::withMessages([
                'body' => [__('validation.min.string', ['attribute' => __('validation.attributes.body'), 'min' => 3])],
            ]);
        }

        return DB::transaction(static function () use ($actor, $version, $commentType, $trimmedBody): VersionComment {
            $lockedVersion = Version::query()
                ->whereKey($version->id)
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($actor)->authorize('review', $lockedVersion);

            $comment = VersionComment::query()->create([
                'version_id' => $lockedVersion->id,
                'user_id' => $actor->id,
                'comment_type' => $commentType,
                'body' => $trimmedBody,
            ]);

            $comment->setRelation('author', $actor);

            return $comment;
        });
    }
}
