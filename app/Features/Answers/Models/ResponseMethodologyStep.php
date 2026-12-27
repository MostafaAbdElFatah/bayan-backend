<?php

declare(strict_types=1);

namespace App\Features\Answers\Models;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Versioning\Models\Version;
use App\Shared\Traits\HasTranslations;
use App\Shared\Traits\HasVersions;
use Database\Factories\ResponseMethodologyStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $answer_id
 * @property MethodologyType $methodology_type
 * @property int $step_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['answer_id', 'methodology_type', 'step_order'])]
#[UseFactory(ResponseMethodologyStepFactory::class)]
class ResponseMethodologyStep extends Model
{
    /** @use HasFactory<ResponseMethodologyStepFactory> */
    use HasFactory, HasTranslations, HasVersions;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'methodology_type' => MethodologyType::class,
            'step_order' => 'integer',
        ];
    }

    /**
     * @return class-string<Model>
     */
    protected function translationModel(): string
    {
        return ResponseMethodologyStepTranslation::class;
    }

    protected function translationForeignKey(): string
    {
        return 'step_id';
    }

    /**
     * @return class-string<Model>
     */
    protected function versionModel(): string
    {
        return Version::class;
    }

    /**
     * @return BelongsTo<Answer, $this>
     */
    public function answer(): BelongsTo
    {
        return $this->belongsTo(Answer::class);
    }
}
