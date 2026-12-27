<?php

declare(strict_types=1);

namespace App\Shared\Traits;

use App\Shared\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Reusable polymorphic version history relations for versionable Eloquent models.
 *
 * @phpstan-require-extends Model
 */
trait HasVersions
{
    /**
     * Get the Eloquent model class used to store immutable version snapshots.
     *
     * @return class-string<Model>
     */
    abstract protected function versionModel(): string;

    /**
     * Get all version snapshots belonging to this entity.
     *
     * @return MorphMany<Model, $this>
     */
    public function versions(): MorphMany
    {
        return $this->morphMany($this->versionModel(), 'versionable');
    }

    /**
     * Get the highest-numbered version snapshot regardless of review status.
     *
     * @return MorphOne<Model, $this>
     */
    public function latestVersion(): MorphOne
    {
        return $this->morphOne($this->versionModel(), 'versionable')
            ->latestOfMany('version_number');
    }

    /**
     * Get the highest-numbered approved version snapshot for this entity.
     *
     * @return MorphOne<Model, $this>
     */
    public function latestApprovedVersion(): MorphOne
    {
        return $this->morphOne($this->versionModel(), 'versionable')
            ->ofMany(
                ['version_number' => 'max'],
                static fn (Builder $query): Builder => $query->where('status', VersionStatus::Approved->value),
            );
    }

    /**
     * Get pending version proposals awaiting review for this entity.
     *
     * @return MorphMany<Model, $this>
     */
    public function pendingVersions(): MorphMany
    {
        return $this->versions()->where('status', VersionStatus::Pending->value);
    }
}
