<?php

declare(strict_types=1);

namespace App\Features\Versioning\DTOs;

use App\Features\Answers\Enums\MethodologyType;
use App\Features\Answers\Models\Answer;
use App\Features\Answers\Models\AnswerTranslation;
use App\Features\Answers\Models\ResponseMethodologyStep;
use App\Features\Answers\Models\ResponseMethodologyStepTranslation;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Models\Category;
use App\Features\Categories\Models\CategoryTranslation;
use App\Features\Categories\Rules\MatchingCategoryType;
use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\QuestionTranslation;
use App\Features\Tags\Models\Tag;
use App\Features\Tags\Models\TagTranslation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class VersionSnapshotSchema
{
    public const array SUPPORTED_TYPES = [
        'question',
        'question_translation',
        'answer',
        'answer_translation',
        'methodology_step',
        'methodology_step_translation',
        'comment',
        'category_translation',
        'tag_translation',
    ];

    public const array TRANSLATION_TYPES = [
        'question_translation',
        'answer_translation',
        'methodology_step_translation',
        'category_translation',
        'tag_translation',
    ];

    /**
     * @var array<string, class-string<Model>>
     */
    private const array MORPH_MODELS = [
        'question' => Question::class,
        'question_translation' => QuestionTranslation::class,
        'answer' => Answer::class,
        'answer_translation' => AnswerTranslation::class,
        'methodology_step' => ResponseMethodologyStep::class,
        'methodology_step_translation' => ResponseMethodologyStepTranslation::class,
        'comment' => Comment::class,
        'category_translation' => CategoryTranslation::class,
        'tag_translation' => TagTranslation::class,
    ];

    /**
     * @var array<string, array{parent_model: class-string<Model>, foreign_key: string}>
     */
    private const array TRANSLATION_PARENTS = [
        'question_translation' => [
            'parent_model' => Question::class,
            'foreign_key' => 'question_id',
        ],
        'answer_translation' => [
            'parent_model' => Answer::class,
            'foreign_key' => 'answer_id',
        ],
        'methodology_step_translation' => [
            'parent_model' => ResponseMethodologyStep::class,
            'foreign_key' => 'step_id',
        ],
        'category_translation' => [
            'parent_model' => Category::class,
            'foreign_key' => 'category_id',
        ],
        'tag_translation' => [
            'parent_model' => Tag::class,
            'foreign_key' => 'tag_id',
        ],
    ];

    private const int MAX_UNSIGNED_SMALLINT = 65535;

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(
        public string $versionableType,
        public array $snapshot,
    ) {
        self::assertSupportedType($this->versionableType);
    }

    /**
     * List all nine supported versionable morph aliases.
     *
     * @return list<string>
     */
    public static function supportedTypes(): array
    {
        return self::SUPPORTED_TYPES;
    }

    /**
     * Determine whether the given morph alias is one of the nine supported versionable types.
     */
    public static function isSupportedType(string $versionableType): bool
    {
        return isset(self::MORPH_MODELS[$versionableType]);
    }

    /**
     * Determine whether the given morph alias represents a localized `*_translation` entity.
     */
    public static function isTranslationType(string $versionableType): bool
    {
        return isset(self::TRANSLATION_PARENTS[$versionableType]);
    }

    /**
     * Resolve the Eloquent model class mapped to a supported versionable morph alias.
     *
     * @return class-string<Model>
     *
     * @throws InvalidArgumentException
     */
    public static function modelClassFor(string $versionableType): string
    {
        self::assertSupportedType($versionableType);

        return self::MORPH_MODELS[$versionableType];
    }

    /**
     * Return the owning parent model class and foreign key column for a `*_translation` morph alias.
     *
     * @return array{parent_model: class-string<Model>, foreign_key: string}|null
     */
    public static function translationParentDefinition(string $versionableType): ?array
    {
        return self::TRANSLATION_PARENTS[$versionableType] ?? null;
    }

    /**
     * List the canonical allowed top-level snapshot keys for a supported versionable morph alias.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException
     */
    public static function allowedKeysFor(string $versionableType): array
    {
        self::assertSupportedType($versionableType);

        return match ($versionableType) {
            'question' => ['category_ids', 'tag_ids'],
            'question_translation' => ['language_id', 'title', 'body'],
            'answer' => ['category_ids'],
            'answer_translation' => ['language_id', 'short_answer', 'detailed_answer'],
            'methodology_step' => ['methodology_type', 'step_order'],
            'methodology_step_translation' => ['language_id', 'name', 'description'],
            'comment' => ['body'],
            'category_translation' => ['language_id', 'name', 'description'],
            'tag_translation' => ['language_id', 'name'],
            default => self::throwUnsupportedType($versionableType),
        };
    }

    /**
     * Build Laravel validation rules for a typed snapshot payload under the given attribute name.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     *
     * @throws InvalidArgumentException
     */
    public static function rulesFor(string $versionableType, string $attribute = 'snapshot'): array
    {
        $allowedKeys = implode(',', self::allowedKeysFor($versionableType));
        $baseRule = [$attribute => ['bail', 'required', "array:{$allowedKeys}"]];

        return match ($versionableType) {
            'question' => [
                ...$baseRule,
                "{$attribute}.category_ids" => ['present', 'array'],
                "{$attribute}.category_ids.*" => [
                    'integer',
                    'min:1',
                    'distinct',
                    new MatchingCategoryType(CategoryType::Question),
                ],
                "{$attribute}.tag_ids" => ['present', 'array'],
                "{$attribute}.tag_ids.*" => [
                    'integer',
                    'min:1',
                    'distinct',
                    Rule::exists('tags', 'id'),
                ],
            ],
            'question_translation' => [
                ...$baseRule,
                "{$attribute}.language_id" => self::activeLanguageRules(),
                "{$attribute}.title" => ['required', 'string', 'max:255', 'not_regex:/\A\s*\z/u'],
                "{$attribute}.body" => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            ],
            'answer' => [
                ...$baseRule,
                "{$attribute}.category_ids" => ['present', 'array'],
                "{$attribute}.category_ids.*" => [
                    'integer',
                    'min:1',
                    'distinct',
                    new MatchingCategoryType(CategoryType::Answer),
                ],
            ],
            'answer_translation' => [
                ...$baseRule,
                "{$attribute}.language_id" => self::activeLanguageRules(),
                "{$attribute}.short_answer" => ['required', 'string', 'not_regex:/\A\s*\z/u'],
                "{$attribute}.detailed_answer" => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            ],
            'methodology_step' => [
                ...$baseRule,
                "{$attribute}.methodology_type" => [
                    'present',
                    static function (string $field, mixed $value, Closure $fail): void {
                        /** @var Closure(string, ?string=): PotentiallyTranslatedString $fail */
                        if (self::resolveMethodologyType($value) === null) {
                            $fail('validation.invalid_methodology_type')->translate();
                        }
                    },
                ],
                "{$attribute}.step_order" => [
                    'present',
                    static function (string $field, mixed $value, Closure $fail): void {
                        /** @var Closure(string, ?string=): PotentiallyTranslatedString $fail */
                        $stepOrder = self::parsePositiveInteger($value);

                        if ($stepOrder === null || $stepOrder > self::MAX_UNSIGNED_SMALLINT) {
                            $fail('validation.invalid_methodology_step_order')->translate();
                        }
                    },
                ],
            ],
            'methodology_step_translation' => [
                ...$baseRule,
                "{$attribute}.language_id" => self::activeLanguageRules(),
                "{$attribute}.name" => ['required', 'string', 'max:255', 'not_regex:/\A\s*\z/u'],
                "{$attribute}.description" => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            ],
            'comment' => [
                ...$baseRule,
                "{$attribute}.body" => ['required', 'string', 'max:5000', 'not_regex:/\A\s*\z/u'],
            ],
            'category_translation' => [
                ...$baseRule,
                "{$attribute}.language_id" => self::activeLanguageRules(),
                "{$attribute}.name" => ['required', 'string', 'max:160', 'not_regex:/\A\s*\z/u'],
                "{$attribute}.description" => ['nullable', 'string'],
            ],
            'tag_translation' => [
                ...$baseRule,
                "{$attribute}.language_id" => self::activeLanguageRules(),
                "{$attribute}.name" => ['required', 'string', 'max:120', 'not_regex:/\A\s*\z/u'],
            ],
            default => self::throwUnsupportedType($versionableType),
        };
    }

    /**
     * Validate a raw snapshot array against the target morph schema and return a normalized readonly DTO.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws InvalidArgumentException
     * @throws ValidationException
     */
    public static function validate(
        string $versionableType,
        array $snapshot,
        string $attribute = 'snapshot',
    ): self {
        Validator::make(
            [$attribute => $snapshot],
            self::rulesFor($versionableType, $attribute),
        )->validate();

        return self::normalize($versionableType, $snapshot);
    }

    /**
     * Normalize a snapshot payload into its canonical, deterministic field map for `versions.snapshot`.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws InvalidArgumentException
     */
    public static function normalize(string $versionableType, array $snapshot): self
    {
        self::assertSupportedType($versionableType);

        $normalized = match ($versionableType) {
            'question' => [
                'category_ids' => self::normalizeIdentifierList($snapshot['category_ids'] ?? []),
                'tag_ids' => self::normalizeIdentifierList($snapshot['tag_ids'] ?? []),
            ],
            'question_translation' => [
                'language_id' => self::requirePositiveInteger($versionableType, 'language_id', $snapshot['language_id'] ?? null),
                'title' => self::requireTrimmedString($versionableType, 'title', $snapshot['title'] ?? null),
                'body' => self::requireTrimmedString($versionableType, 'body', $snapshot['body'] ?? null),
            ],
            'answer' => [
                'category_ids' => self::normalizeIdentifierList($snapshot['category_ids'] ?? []),
            ],
            'answer_translation' => [
                'language_id' => self::requirePositiveInteger($versionableType, 'language_id', $snapshot['language_id'] ?? null),
                'short_answer' => self::requireTrimmedString($versionableType, 'short_answer', $snapshot['short_answer'] ?? null),
                'detailed_answer' => self::requireTrimmedString($versionableType, 'detailed_answer', $snapshot['detailed_answer'] ?? null),
            ],
            'methodology_step' => [
                'methodology_type' => self::requireMethodologyType($versionableType, $snapshot['methodology_type'] ?? null)->value,
                'step_order' => self::requireStepOrder($versionableType, $snapshot['step_order'] ?? null),
            ],
            'methodology_step_translation' => [
                'language_id' => self::requirePositiveInteger($versionableType, 'language_id', $snapshot['language_id'] ?? null),
                'name' => self::requireTrimmedString($versionableType, 'name', $snapshot['name'] ?? null),
                'description' => self::requireTrimmedString($versionableType, 'description', $snapshot['description'] ?? null),
            ],
            'comment' => [
                'body' => self::requireTrimmedString($versionableType, 'body', $snapshot['body'] ?? null),
            ],
            'category_translation' => [
                'language_id' => self::requirePositiveInteger($versionableType, 'language_id', $snapshot['language_id'] ?? null),
                'name' => self::requireTrimmedString($versionableType, 'name', $snapshot['name'] ?? null),
                'description' => self::normalizeNullableString($snapshot['description'] ?? null),
            ],
            'tag_translation' => [
                'language_id' => self::requirePositiveInteger($versionableType, 'language_id', $snapshot['language_id'] ?? null),
                'name' => self::requireTrimmedString($versionableType, 'name', $snapshot['name'] ?? null),
            ],
            default => self::throwUnsupportedType($versionableType),
        };

        return new self($versionableType, $normalized);
    }

    /**
     * Determine whether a target model or any of its owning `Question`/`Answer` ancestors is soft-deleted.
     */
    public static function isTargetOrAncestorSoftDeleted(Model $target): bool
    {
        if ($target::isSoftDeletable() && method_exists($target, 'trashed') && $target->trashed() === true) {
            return true;
        }

        if ($target instanceof QuestionTranslation || $target instanceof Comment || $target instanceof Answer) {
            if ($target->relationLoaded('question')) {
                $question = $target->getRelation('question');

                return ! $question instanceof Question || $question->trashed();
            }

            return ! Question::query()->whereKey($target->question_id)->exists();
        }

        if ($target instanceof AnswerTranslation || $target instanceof ResponseMethodologyStep) {
            $answer = $target->relationLoaded('answer')
                ? $target->getRelation('answer')
                : Answer::query()->find($target->answer_id);

            return ! $answer instanceof Answer || self::isTargetOrAncestorSoftDeleted($answer);
        }

        if ($target instanceof ResponseMethodologyStepTranslation) {
            $methodologyStep = $target->relationLoaded('step')
                ? $target->getRelation('step')
                : ResponseMethodologyStep::query()->find($target->step_id);

            return ! $methodologyStep instanceof ResponseMethodologyStep
                || self::isTargetOrAncestorSoftDeleted($methodologyStep);
        }

        return false;
    }

    /**
     * Determine whether this normalized schema targets one of the five `*_translation` morph types.
     */
    public function isTranslation(): bool
    {
        return self::isTranslationType($this->versionableType);
    }

    /**
     * Return the normalized `language_id` for `*_translation` snapshots, or `null` for non-translation targets.
     */
    public function languageId(): ?int
    {
        $languageId = $this->snapshot['language_id'] ?? null;

        return is_int($languageId) ? $languageId : null;
    }

    /**
     * Export the normalized canonical snapshot payload ready for `versions.snapshot` persistence.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->snapshot;
    }

    /**
     * @return list<mixed>
     */
    private static function activeLanguageRules(): array
    {
        return [
            'required',
            'integer',
            'min:1',
            Rule::exists('languages', 'id')->where(
                static fn (Builder $query): Builder => $query->where('is_active', true),
            ),
        ];
    }

    private static function assertSupportedType(string $versionableType): void
    {
        if (! self::isSupportedType($versionableType)) {
            self::throwUnsupportedType($versionableType);
        }
    }

    private static function throwUnsupportedType(string $versionableType): never
    {
        throw new InvalidArgumentException("Unsupported versionable morph alias [{$versionableType}].");
    }

    /**
     * Normalize an array of identifier values into a sorted, deduplicated list of positive integers.
     *
     * @return list<int>
     */
    private static function normalizeIdentifierList(mixed $identifiers): array
    {
        if (! is_array($identifiers)) {
            throw new InvalidArgumentException('Snapshot identifier list must be an array.');
        }

        $normalizedIdentifiers = [];

        foreach ($identifiers as $identifier) {
            $parsedIdentifier = self::parsePositiveInteger($identifier);

            if ($parsedIdentifier === null) {
                throw new InvalidArgumentException('Snapshot identifier list entries must be positive integers.');
            }

            $normalizedIdentifiers[$parsedIdentifier] = $parsedIdentifier;
        }

        $values = array_values($normalizedIdentifiers);
        sort($values);

        return $values;
    }

    private static function requirePositiveInteger(string $versionableType, string $field, mixed $value): int
    {
        $parsed = self::parsePositiveInteger($value);

        if ($parsed === null) {
            throw new InvalidArgumentException("Invalid {$field} in [{$versionableType}] snapshot.");
        }

        return $parsed;
    }

    private static function requireStepOrder(string $versionableType, mixed $value): int
    {
        $stepOrder = self::requirePositiveInteger($versionableType, 'step_order', $value);

        if ($stepOrder > self::MAX_UNSIGNED_SMALLINT) {
            throw new InvalidArgumentException("Invalid step_order in [{$versionableType}] snapshot.");
        }

        return $stepOrder;
    }

    private static function requireMethodologyType(string $versionableType, mixed $value): MethodologyType
    {
        $methodologyType = self::resolveMethodologyType($value);

        if ($methodologyType === null) {
            throw new InvalidArgumentException("Invalid methodology_type in [{$versionableType}] snapshot.");
        }

        return $methodologyType;
    }

    private static function requireTrimmedString(string $versionableType, string $field, mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException("Invalid {$field} in [{$versionableType}] snapshot.");
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            throw new InvalidArgumentException("Blank {$field} is not allowed in [{$versionableType}] snapshot.");
        }

        return $trimmed;
    }

    private static function normalizeNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException('Nullable string snapshot field must be a string or null.');
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function resolveMethodologyType(mixed $value): ?MethodologyType
    {
        if ($value instanceof MethodologyType) {
            return $value;
        }

        $parsed = self::parsePositiveInteger($value);

        return $parsed !== null ? MethodologyType::tryFrom($parsed) : null;
    }

    private static function parsePositiveInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/^[1-9]\d*$/', $value) === 1) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);

            return is_int($parsed) && $parsed > 0 ? $parsed : null;
        }

        return null;
    }
}
