<?php

declare(strict_types=1);

namespace App\Features\Categories\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $category_id
 * @property string $categorizable_type
 * @property int $categorizable_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['category_id', 'categorizable_type', 'categorizable_id'])]
class Categorizable extends MorphPivot
{
    protected $table = 'categorizables';

    public $incrementing = false;

    public $timestamps = true;

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function categorizable(): MorphTo
    {
        return $this->morphTo();
    }
}
