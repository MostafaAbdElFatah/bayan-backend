<?php

declare(strict_types=1);

namespace App\Features\Tags\Models;

use App\Features\Languages\Models\Language;
use App\Features\Tags\Observers\TagTranslationObserver;
use App\Features\Users\Models\User;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Traits\HasVersions;
use Database\Factories\TagTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tag_id
 * @property int $language_id
 * @property string $name
 * @property ContentStatus $status
 * @property int $translated_by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tag_id',
    'language_id',
    'name',
    'status',
    'translated_by',
    'reviewed_by',
    'reviewed_at',
])]
#[ObservedBy(TagTranslationObserver::class)]
#[UseFactory(TagTranslationFactory::class)]
class TagTranslation extends Model
{
    /** @use HasFactory<TagTranslationFactory> */
    use HasFactory, HasVersions;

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
    protected function versionModel(): string
    {
        return Version::class;
    }

    /**
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    /**
     * @return BelongsTo<Language, $this>
     */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function translator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'translated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
