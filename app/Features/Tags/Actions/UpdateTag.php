<?php

declare(strict_types=1);

namespace App\Features\Tags\Actions;

use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class UpdateTag
{
    /**
     * Update a tag and record approved translation `Version` lineage for new or changed translations.
     *
     * @param  array{
     *     slug?: string,
     *     translations?: array<int, array{language_id: int|string, name: string}>,
     * }  $attributes
     */
    public function handle(User $actor, Tag $tag, array $attributes): Tag
    {
        Gate::forUser($actor)->authorize('update', $tag);

        return DB::transaction(function () use ($actor, $tag, $attributes): Tag {
            /** @var Tag $locked */
            $locked = Tag::query()
                ->whereKey($tag->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('slug', $attributes)) {
                $locked->forceFill([
                    'slug' => strtolower(trim($attributes['slug'])),
                ])->save();
            }

            if (isset($attributes['translations'])) {
                foreach ($attributes['translations'] as $item) {
                    $this->upsertTranslation($actor, $locked->id, $item);
                }
            }

            return $locked->load('translations');
        });
    }

    /**
     * @param  array{language_id: int|string, name: string}  $item
     */
    private function upsertTranslation(User $actor, int $tagId, array $item): void
    {
        $now = now();
        $languageId = (int) $item['language_id'];
        $name = trim($item['name']);

        /** @var TagTranslation|null $existing */
        $existing = TagTranslation::query()
            ->where('tag_id', $tagId)
            ->where('language_id', $languageId)
            ->lockForUpdate()
            ->first();

        if (! $existing instanceof TagTranslation) {
            $created = TagTranslation::query()->create([
                'tag_id' => $tagId,
                'language_id' => $languageId,
                'name' => $name,
                'status' => ContentStatus::Approved,
                'translated_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            Version::query()->create([
                'versionable_type' => 'tag_translation',
                'versionable_id' => $created->id,
                'version_number' => 1,
                'base_version_id' => null,
                'snapshot' => [
                    'language_id' => $languageId,
                    'name' => $name,
                ],
                'status' => VersionStatus::Approved,
                'submitted_by' => $actor->id,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
            ]);

            return;
        }

        if ($existing->name === $name && $existing->status === ContentStatus::Approved) {
            return;
        }

        $existing->forceFill([
            'name' => $name,
            'status' => ContentStatus::Approved,
            'reviewed_by' => $actor->id,
            'reviewed_at' => $now,
        ])->save();

        $latestVersionNumber = Version::query()
            ->where('versionable_type', 'tag_translation')
            ->where('versionable_id', $existing->id)
            ->orderByDesc('version_number')
            ->lockForUpdate()
            ->value('version_number');

        $latestApprovedId = Version::query()
            ->where('versionable_type', 'tag_translation')
            ->where('versionable_id', $existing->id)
            ->where('status', VersionStatus::Approved->value)
            ->orderByDesc('version_number')
            ->value('id');

        Version::query()->create([
            'versionable_type' => 'tag_translation',
            'versionable_id' => $existing->id,
            'version_number' => (is_int($latestVersionNumber) ? $latestVersionNumber : (int) $latestVersionNumber) + 1,
            'base_version_id' => is_int($latestApprovedId) ? $latestApprovedId : ($latestApprovedId !== null ? (int) $latestApprovedId : null),
            'snapshot' => [
                'language_id' => $languageId,
                'name' => $name,
            ],
            'status' => VersionStatus::Approved,
            'submitted_by' => $actor->id,
            'reviewed_by' => $actor->id,
            'reviewed_at' => $now,
        ]);
    }
}
