<?php

declare(strict_types=1);

namespace App\Features\Categories\Models;

use App\Features\Answers\Models\Answer;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Observers\CategoryObserver;
use App\Features\Questions\Models\Question;
use App\Shared\Traits\HasTranslations;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property CategoryType $type
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['parent_id', 'type', 'slug'])]
#[ObservedBy(CategoryObserver::class)]
#[UseFactory(CategoryFactory::class)]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasTranslations;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CategoryType::class,
        ];
    }

    /**
     * @return class-string<Model>
     */
    protected function translationModel(): string
    {
        return CategoryTranslation::class;
    }

    /**
     * Get the parent category in the hierarchy.
     *
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Get the direct child categories.
     *
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Get the questions assigned to this category.
     *
     * @return MorphToMany<Question, $this, Categorizable>
     */
    public function questions(): MorphToMany
    {
        return $this->morphedByMany(
            Question::class,
            'categorizable',
            'categorizables',
        )->using(Categorizable::class)
            ->withTimestamps();
    }

    /**
     * Get the answers assigned to this category.
     *
     * @return MorphToMany<Answer, $this, Categorizable>
     */
    public function answers(): MorphToMany
    {
        return $this->morphedByMany(
            Answer::class,
            'categorizable',
            'categorizables',
        )->using(Categorizable::class)
            ->withTimestamps();
    }
}
