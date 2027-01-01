<?php

declare(strict_types=1);

namespace App\Features\Categories\Actions;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class CreateCategory
{
    /**
     * Create a hierarchical category, its localized approved translations, and `Version #1` lineage.
     *
     * @param  array{
     *     slug: string,
     *     type: int|string|CategoryType,
     *     parent_id?: int|null,
     *     translations: array<int, array{language_id: int|string, name: string, description?: string|null}>,
     * }  $attributes
     */
    public function handle(User $actor, array $attributes): Category
    {
        Gate::forUser($actor)->authorize('create', Category::class);

        $type = CategoryType::tryFromMixed($attributes['type']) ?? CategoryType::Question;
        $parentId = isset($attributes['parent_id']) ? (int) $attributes['parent_id'] : null;

        return DB::transaction(static function () use ($actor, $attributes, $type, $parentId): Category {
            $now = now();

            $category = Category::query()->create([
                'slug' => strtolower(trim($attributes['slug'])),
                'type' => $type,
                'parent_id' => $parentId,
            ]);

            foreach ($attributes['translations'] as $item) {
                $languageId = (int) $item['language_id'];
                $name = trim($item['name']);
                $description = isset($item['description']) && trim($item['description']) !== ''
                    ? trim($item['description'])
                    : null;

                $translation = CategoryTranslation::query()->create([
                    'category_id' => $category->id,
                    'language_id' => $languageId,
                    'name' => $name,
                    'description' => $description,
                    'status' => ContentStatus::Approved,
                    'translated_by' => $actor->id,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);

                Version::query()->create([
                    'versionable_type' => 'category_translation',
                    'versionable_id' => $translation->id,
                    'version_number' => 1,
                    'base_version_id' => null,
                    'snapshot' => [
                        'language_id' => $languageId,
                        'name' => $name,
                        'description' => $description,
                    ],
                    'status' => VersionStatus::Approved,
                    'submitted_by' => $actor->id,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);
            }

            return $category->load(['translations', 'children.translations']);
        });
    }
}
