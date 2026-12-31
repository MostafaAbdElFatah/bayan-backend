<?php

declare(strict_types=1);

namespace App\Features\Questions\Models;

use App\Features\Answers\Models\Answer;
use App\Features\Categories\Models\Categorizable;
use App\Features\Categories\Models\Category;
use App\Features\Comments\Models\Comment;
use App\Features\Tags\Models\QuestionTag;
use App\Features\Tags\Models\Tag;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Authorization\Contracts\OwnedResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Traits\HasTranslations;
use App\Shared\Traits\HasVersions;
use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property ContentStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['user_id', 'status', 'reviewed_by', 'reviewed_at'])]
#[UseFactory(QuestionFactory::class)]
class Question extends Model implements OwnedResource
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, HasTranslations, HasVersions, SoftDeletes;

    /**
     * Get the identifier of the user who owns this resource.
     */
    public function getOwnerId(): ?int
    {
        $ownerId = $this->getAttribute('user_id');

        return is_int($ownerId) ? $ownerId : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContentStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return class-string<Model>
     */
    protected function translationModel(): string
    {
        return QuestionTranslation::class;
    }

    /**
     * @return class-string<Model>
     */
    protected function versionModel(): string
    {
        return Version::class;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<Answer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return MorphToMany<Category, $this, Categorizable>
     */
    public function categories(): MorphToMany
    {
        return $this->morphToMany(
            Category::class,
            'categorizable',
            'categorizables',
        )->using(Categorizable::class)
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<Tag, $this, QuestionTag>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'question_tags')
            ->using(QuestionTag::class)
            ->withTimestamps();
    }

    /**
     * Related questions where this question holds the canonical lower ID.
     *
     * @return BelongsToMany<self, $this, RelatedQuestion>
     */
    public function relatedQuestions(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'related_questions', 'question_id', 'related_question_id')
            ->using(RelatedQuestion::class)
            ->withTimestamps();
    }

    /**
     * Related questions where this question holds the canonical higher ID.
     *
     * @return BelongsToMany<self, $this, RelatedQuestion>
     */
    public function inverseRelatedQuestions(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'related_questions', 'related_question_id', 'question_id')
            ->using(RelatedQuestion::class)
            ->withTimestamps();
    }
}
