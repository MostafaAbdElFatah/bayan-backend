<?php

declare(strict_types=1);

namespace App\Features\Categories\Actions;

use App\Features\Categories\Exceptions\CategoryHasChildrenConflictException;
use App\Features\Categories\Models\Category;
use App\Features\Users\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class DeleteCategory
{
    /**
     * Delete a leaf category inside a row-locked transaction, blocking deletion when child categories exist (`409`).
     *
     * @throws CategoryHasChildrenConflictException
     */
    public function handle(User $actor, Category $category): void
    {
        Gate::forUser($actor)->authorize('delete', $category);

        DB::transaction(static function () use ($category): void {
            /** @var Category $locked */
            $locked = Category::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->children()->exists()) {
                throw new CategoryHasChildrenConflictException($locked->id);
            }

            $locked->delete();
        });
    }
}
