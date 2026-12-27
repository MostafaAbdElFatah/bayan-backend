<?php

declare(strict_types=1);

namespace App\Features\Questions\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * @property int $question_id
 * @property int $related_question_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['question_id', 'related_question_id'])]
class RelatedQuestion extends Pivot
{
    protected $table = 'related_questions';

    public $incrementing = false;

    public $timestamps = true;

    /**
     * @return BelongsTo<Question, $this>
     */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    /**
     * @return BelongsTo<Question, $this>
     */
    public function relatedQuestion(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'related_question_id');
    }
}
