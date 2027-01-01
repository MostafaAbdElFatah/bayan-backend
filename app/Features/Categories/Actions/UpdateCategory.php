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

final class UpdateCategory
{
    /**
     * Update a category and record approved translation `Version` lineage for new or changed translations.
     *
     * @param  array{
     *     slug?: string,
     *     type?: int|string|CategoryType,
     *     parent_id?: int|null,
     *     translations?: array<int, array{language_id: int|string, name: string, description?: string|null}>,
     * }  $attributes
     */
    public function handle(User $actor, Category $category, array $attributes): Category
    {
        Gate::forUser($actor)->authorize('update', $category);

        return DB::transaction(function () use ($actor, $category, $attributes): Category {
            /** @var Category $locked */
            $locked = Category::query()
                ->whereKey($category->id)
                ->lockForUpdate()
                ->firstOrFail();

            $updates = [];

            if (array_key_exists('slug', $attributes)) {
                $updates['slug'] = strtolower(trim($attributes['slug']));
            }

            if (array_key_exists('type', $attributes)) {
                $resolvedType = CategoryType::tryFromMixed($attributes['type']);

                if ($resolvedType !== null) {
                    $updates['type'] = $resolvedType;
                }
            }

            if (array_key_exists('parent_id', $attributes)) {
                $updates['parent_id'] = $attributes['parent_id'] !== null
                    ? (int) $attributes['parent_id']
                    : null;
            }

            if ($updates !== []) {
                $locked->forceFill($updates)->save();
            }

            if (isset($attributes['translations'])) {
                foreach ($attributes['translations'] as $item) {
                    $this->upsertTranslation($actor, $locked->id, $item);
                }
            }

            return $locked->load(['translations', 'children.translations']);
        });
    }

    /**
     * @param  array{language_id: int|string, name: string, description?: string|null}  $item
     */
    private function upsertTranslation(User $actor, int $categoryId, array $item): void
    {
        $now = now();
        $languageId = (int) $item['language_id'];
        $name = trim($item['name']);
        $description = isset($item['description']) && trim($item['description']) !== ''
            ? trim($item['description'])
            : null;

        /** @var CategoryTranslation|null $existing */
        $existing = CategoryTranslation::query()
            ->where('category_id', $categoryId)
            ->where('language_id', $languageId)
            ->lockForUpdate()
            ->first();

        if (! $existing instanceof CategoryTranslation) {
            $created = CategoryTranslation::query()->create([
                'category_id' => $categoryId,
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
                'versionable_id' => $created->id,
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

            return;
        }

        if (
            $existing->name === $name
            && $existing->description === $description
            && $existing->status === ContentStatus::Approved
        ) {
            return;
        }

        $existing->forceFill([
            'name' => $name,
            'description' => $description,
            'status' => ContentStatus::Approved,
            'reviewed_by' => $actor->id,
            'reviewed_at' => $now,
        ])->save();

        $latestVersionNumber = Version::query()
            ->where('versionable_type', 'category_translation')
            ->where('versionable_id', $existing->id)
            ->orderByDesc('version_number')
            ->lockForUpdate()
            ->value('version_number');

        $latestApprovedId = Version::query()
            ->where('versionable_type', 'category_translation')
            ->where('versionable_id', $existing->id)
            ->where('status', VersionStatus::Approved->value)
            ->orderByDesc('version_number')
            ->value('id');

        Version::query()->create([
            'versionable_type' => 'category_translation',
            'versionable_id' => $existing->id,
            'version_number' => (is_int($latestVersionNumber) ? $latestVersionNumber : (int) $latestVersionNumber) + 1,
            'base_version_id' => is_int($latestApprovedId) ? $latestApprovedId : ($latestApprovedId !== null ? (int) $latestApprovedId : null),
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
}
