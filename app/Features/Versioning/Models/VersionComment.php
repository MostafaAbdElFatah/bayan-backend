<?php

declare(strict_types=1);

namespace App\Features\Versioning\Models;

use App\Features\Users\Models\User;
use App\Features\Versioning\Enums\VersionCommentType;
use Database\Factories\VersionCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $version_id
 * @property int $user_id
 * @property VersionCommentType $comment_type
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['version_id', 'user_id', 'comment_type', 'body'])]
#[UseFactory(VersionCommentFactory::class)]
class VersionComment extends Model
{
    /** @use HasFactory<VersionCommentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'comment_type' => VersionCommentType::class,
        ];
    }

    /**
     * @return BelongsTo<Version, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(Version::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
