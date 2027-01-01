<?php

declare(strict_types=1);

namespace App\Features\Tags\Actions;

use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DeleteTag
{
    /**
     * Delete a tag inside a row-locked transaction.
     */
    public function handle(User $actor, Tag $tag): void
    {
        Gate::forUser($actor)->authorize('delete', $tag);

        DB::transaction(static function () use ($tag): void {
            /** @var Tag $locked */
            $locked = Tag::query()
                ->whereKey($tag->id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->delete();
        });
    }
}
