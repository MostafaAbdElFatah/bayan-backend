<?php

declare(strict_types=1);

namespace App\Features\Versioning\Models;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\TextDirection;
use App\Shared\Enums\VersionStatus;
use Database\Factories\VersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $versionable_type
 * @property int $versionable_id
 * @property int $version_number
 * @property int|null $base_version_id
 * @property array<string, mixed> $snapshot
 * @property VersionStatus $status
 * @property int $submitted_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 */
#[Fillable([
    'versionable_type',
    'versionable_id',
    'version_number',
    'base_version_id',
    'snapshot',
    'status',
    'submitted_by',
    'reviewed_by',
    'reviewed_at',
])]
#[UseFactory(VersionFactory::class)]
class Version extends Model
{
    /** @use HasFactory<VersionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'status' => VersionStatus::class,
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Decode and normalize legacy string enum values in `snapshot` on read without rewriting persisted JSONB history.
     *
     * @return Attribute<array<string, mixed>, array<string, mixed>|string>
     */
    protected function snapshot(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes): array {
                $decoded = is_string($value)
                    ? $this->fromJson($value)
                    : (is_array($value) ? $value : []);

                if (! is_array($decoded)) {
                    return [];
                }

                $versionableType = isset($attributes['versionable_type']) && is_string($attributes['versionable_type'])
                    ? $attributes['versionable_type']
                    : null;

                return self::normalizeSnapshotAttributes($decoded, $versionableType);
            },
            set: function (mixed $value, array $attributes): string {
                $decoded = is_string($value)
                    ? $this->fromJson($value)
                    : (is_array($value) ? $value : []);

                $versionableType = isset($attributes['versionable_type']) && is_string($attributes['versionable_type'])
                    ? $attributes['versionable_type']
                    : $this->versionable_type ?? null;

                $normalized = is_array($decoded)
                    ? self::normalizeSnapshotAttributes($decoded, $versionableType)
                    : [];

                return $this->asJson($normalized);
            },
        );
    }

    /**
     * Normalize any legacy string enum values inside a snapshot payload into their integer enum backing values.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function normalizeSnapshotAttributes(array $snapshot, ?string $versionableType = null): array
    {
        if (array_key_exists('status', $snapshot)) {
            $resolvedStatus = ContentStatus::tryFromMixed($snapshot['status']);

            if ($resolvedStatus !== null) {
                $snapshot['status'] = $resolvedStatus->value;
            }
        }

        if (array_key_exists('direction', $snapshot)) {
            $resolvedDirection = TextDirection::tryFromMixed($snapshot['direction']);

            if ($resolvedDirection !== null) {
                $snapshot['direction'] = $resolvedDirection->value;
            }
        }

        if (array_key_exists('methodology_type', $snapshot)) {
            $resolvedMethodology = MethodologyType::tryFromMixed($snapshot['methodology_type']);

            if ($resolvedMethodology !== null) {
                $snapshot['methodology_type'] = $resolvedMethodology->value;
            }
        }

        if (array_key_exists('comment_type', $snapshot)) {
            $resolvedCommentType = VersionCommentType::tryFromMixed($snapshot['comment_type']);

            if ($resolvedCommentType !== null) {
                $snapshot['comment_type'] = $resolvedCommentType->value;
            }
        }

        if (
            array_key_exists('type', $snapshot)
            && ($versionableType === null || $versionableType === 'category' || $versionableType === Category::class)
        ) {
            $resolvedCategoryType = CategoryType::tryFromMixed($snapshot['type']);

            if ($resolvedCategoryType !== null) {
                $snapshot['type'] = $resolvedCategoryType->value;
            }
        }

        return $snapshot;
    }

    /**
     * Restore normalized snapshot attributes onto a target versionable model in memory without rewriting history.
     *
     * @template TModel of Model
     *
     * @param  TModel  $target
     * @return TModel
     */
    public function fillVersionable(Model $target): Model
    {
        $snapshot = $this->snapshot;
        $fillable = $target->getFillable();

        if ($fillable !== []) {
            $attributes = array_intersect_key($snapshot, array_flip($fillable));

            return $target->fill($attributes);
        }

        return $target->forceFill($snapshot);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function versionable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function baseVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_version_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function derivedVersions(): HasMany
    {
        return $this->hasMany(self::class, 'base_version_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<VersionComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(VersionComment::class);
    }
}
