<?php

declare(strict_types=1);

namespace App\Features\Versioning\Models;

use App\Features\Users\Models\User;
use App\Shared\Enums\VersionStatus;
use Database\Factories\VersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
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
            'snapshot' => 'json',
            'status' => VersionStatus::class,
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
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
