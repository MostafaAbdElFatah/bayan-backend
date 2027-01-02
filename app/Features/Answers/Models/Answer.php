<?php

declare(strict_types=1);

namespace App\Features\Answers\Models;

use App\Features\Categories\Models\Categorizable;
use App\Features\Categories\Models\Category;
use App\Features\Questions\Models\Question;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Authorization\Contracts\OwnedResource;
use App\Shared\Enums\ContentStatus;
use App\Shared\Traits\HasTranslations;
use App\Shared\Traits\HasVersions;
use Database\Factories\AnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $question_id
 * @property int $user_id
 * @property ContentStatus $status
 * @property Carbon|null $submitted_for_review_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['question_id', 'user_id', 'status', 'submitted_for_review_at', 'reviewed_by', 'reviewed_at'])]
#[UseFactory(AnswerFactory::class)]
class Answer extends Model implements OwnedResource
{
    /** @use HasFactory<AnswerFactory> */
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
     * Determine whether this answer has been explicitly submitted to the moderation review queue.
     */
    public function isSubmittedForReview(): bool
    {
        return $this->submitted_for_review_at !== null;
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
            'submitted_for_review_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return class-string<Model>
     */
    protected function translationModel(): string
    {
        return AnswerTranslation::class;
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

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return HasMany<ResponseMethodologyStep, $this>
     */
    public function methodologySteps(): HasMany
    {
        return $this->hasMany(ResponseMethodologyStep::class)
            ->orderBy('step_order');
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
}
