<?php

declare(strict_types=1);

namespace App\Features\Comments\Models;

use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Authorization\Contracts\OwnedResource;
use App\Shared\Traits\HasVersions;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $question_id
 * @property int $user_id
 * @property string $body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['question_id', 'user_id', 'body'])]
#[UseFactory(CommentFactory::class)]
class Comment extends Model implements OwnedResource
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, HasVersions, SoftDeletes;

    /**
     * Get the identifier of the user who owns this resource.
     */
    public function getOwnerId(): ?int
    {
        $ownerId = $this->getAttribute('user_id');

        return is_int($ownerId) ? $ownerId : null;
    }

    /**
     * @return class-string<Model>
     */
    protected function versionModel(): string
    {
        return Version::class;
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
