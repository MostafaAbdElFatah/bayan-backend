<?php

declare(strict_types=1);

namespace App\Features\Tags\Models;

use App\Features\Questions\Models\Question;
use App\Shared\Traits\HasTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug'])]
class Tag extends Model
{
    use HasTranslations;

    /**
     * @return class-string<Model>
     */
    protected function translationModel(): string
    {
        return TagTranslation::class;
    }

    /**
     * @return HasMany<QuestionTag, $this>
     */
    public function questionTags(): HasMany
    {
        return $this->hasMany(QuestionTag::class);
    }

    /**
     * @return BelongsToMany<Question, $this, QuestionTag>
     */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'question_tags')
            ->using(QuestionTag::class)
            ->withTimestamps();
    }
}
