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

final class CreateTag
{
    /**
     * Create a tag, its localized approved translations, and `Version #1` lineage.
     *
     * @param  array{
     *     slug: string,
     *     translations: array<int, array{language_id: int|string, name: string}>,
     * }  $attributes
     */
    public function handle(User $actor, array $attributes): Tag
    {
        Gate::forUser($actor)->authorize('create', Tag::class);

        return DB::transaction(static function () use ($actor, $attributes): Tag {
            $now = now();

            $tag = Tag::query()->create([
                'slug' => strtolower(trim($attributes['slug'])),
            ]);

            foreach ($attributes['translations'] as $item) {
                $languageId = (int) $item['language_id'];
                $name = trim($item['name']);

                $translation = TagTranslation::query()->create([
                    'tag_id' => $tag->id,
                    'language_id' => $languageId,
                    'name' => $name,
                    'status' => ContentStatus::Approved,
                    'translated_by' => $actor->id,
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => $now,
                ]);

                Version::query()->create([
                    'versionable_type' => 'tag_translation',
                    'versionable_id' => $translation->id,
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
            }

            return $tag->load('translations');
        });
    }
}
