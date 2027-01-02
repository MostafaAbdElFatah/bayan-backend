<?php

declare(strict_types=1);

namespace App\Features\Versioning\Requests;

use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Models\Version;
use App\Shared\Enums\ContentStatus;
use App\Shared\Enums\VersionStatus;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreVersionProposalRequest extends FormRequest
{
    private ?Model $resolvedTarget = null;

    private ?Model $resolvedParentTarget = null;

    private ?Version $resolvedBaseVersion = null;

    /**
     * Determine if the user is authorized to submit a non-destructive edit or new-language translation proposal.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        $rawVersionableType = $this->input('versionable_type');
        $versionableType = is_string($rawVersionableType) && VersionSnapshotSchema::isSupportedType($rawVersionableType)
            ? $rawVersionableType
            : null;

        if ($versionableType === null) {
            return Gate::forUser($user)->inspect('propose', Version::class);
        }

        return Gate::forUser($user)->inspect(
            'propose',
            [Version::class, $versionableType, $this->isNewTranslationProposal()],
        );
    }

    /**
     * Determine whether this payload proposes a brand-new `*_translation` record via `parent_id`.
     */
    public function isNewTranslationProposal(): bool
    {
        return ! $this->hasNonEmptyValue($this->input('versionable_id'))
            && $this->hasNonEmptyValue($this->input('parent_id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $this->resolvedTarget = null;
        $this->resolvedParentTarget = null;
        $this->resolvedBaseVersion = null;

        $rawVersionableType = $this->input('versionable_type');
        $snapshotRules = is_string($rawVersionableType) && VersionSnapshotSchema::isSupportedType($rawVersionableType)
            ? VersionSnapshotSchema::rulesFor($rawVersionableType, 'snapshot')
            : ['snapshot' => ['bail', 'required', 'array', $this->deferredSnapshotSchemaRule()]];

        return [
            'versionable_type' => [
                'bail',
                'required',
                'string',
                Rule::in(VersionSnapshotSchema::supportedTypes()),
            ],
            'versionable_id' => [
                'bail',
                'nullable',
                'integer',
                'min:1',
                $this->targetExistenceRule(),
            ],
            'parent_id' => [
                'bail',
                'nullable',
                'integer',
                'min:1',
                $this->parentTargetRule(),
            ],
            'base_version_id' => [
                'bail',
                'nullable',
                'integer',
                'min:1',
                $this->baseVersionRule(),
            ],
            ...$snapshotRules,
            'user_id' => ['prohibited', 'exclude'],
            'submitted_by' => ['prohibited', 'exclude'],
            'version_number' => ['prohibited', 'exclude'],
            'status' => ['prohibited', 'exclude'],
            'reviewed_by' => ['prohibited', 'exclude'],
            'reviewed_at' => ['prohibited', 'exclude'],
            'translated_by' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'roles' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
        ];
    }

    /**
     * Resolve the validated versionable morph alias.
     */
    public function versionableType(): string
    {
        return (string) $this->validated('versionable_type');
    }

    /**
     * Resolve the validated target identifier when proposing an edit to an existing record.
     */
    public function versionableId(): ?int
    {
        return self::parsePositiveInteger($this->validated('versionable_id'));
    }

    /**
     * Resolve the validated parent entity identifier when proposing a brand-new language translation.
     */
    public function parentId(): ?int
    {
        return self::parsePositiveInteger($this->validated('parent_id'));
    }

    /**
     * Resolve the validated `base_version_id` (`null` for new-language translation proposals).
     */
    public function baseVersionId(): ?int
    {
        return self::parsePositiveInteger($this->validated('base_version_id'));
    }

    /**
     * Build the normalized, immutable `VersionSnapshotSchema` DTO from validated request data.
     */
    public function snapshotSchema(): VersionSnapshotSchema
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = $this->validated('snapshot');

        return VersionSnapshotSchema::normalize($this->versionableType(), $snapshot);
    }

    /**
     * Return the live versionable model resolved during validation (`null` on new-translation proposals).
     */
    public function resolvedTarget(): ?Model
    {
        return $this->resolvedTarget;
    }

    /**
     * Return the live parent model resolved during new-translation validation (`null` on existing-target edits).
     */
    public function resolvedParentTarget(): ?Model
    {
        return $this->resolvedParentTarget;
    }

    /**
     * Return the approved base `Version` resolved during validation (`null` on new-translation proposals).
     */
    public function resolvedBaseVersion(): ?Version
    {
        return $this->resolvedBaseVersion;
    }

    private function targetExistenceRule(): ValidationRule
    {
        $captureTarget = function (Model $target): void {
            $this->resolvedTarget = $target;
        };

        return new class($captureTarget) implements DataAwareRule, ValidationRule
        {
            public bool $implicit = true;

            /** @var array<string, mixed> */
            private array $data = [];

            /**
             * @param  Closure(Model): void  $captureTarget
             */
            public function __construct(
                private readonly Closure $captureTarget,
            ) {}

            /**
             * @param  array<string, mixed>  $data
             */
            public function setData(array $data): static
            {
                $this->data = $data;

                return $this;
            }

            /**
             * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
             */
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $versionableType = $this->data['versionable_type'] ?? null;

                if (! is_string($versionableType) || ! VersionSnapshotSchema::isSupportedType($versionableType)) {
                    return;
                }

                $hasVersionableId = StoreVersionProposalRequest::hasValue($value);
                $hasParentId = StoreVersionProposalRequest::hasValue($this->data['parent_id'] ?? null);

                if (! $hasVersionableId) {
                    if (! $hasParentId || ! VersionSnapshotSchema::isTranslationType($versionableType)) {
                        $fail('validation.required')->translate();
                    }

                    return;
                }

                $versionableId = StoreVersionProposalRequest::parsePositiveInteger($value);

                if ($versionableId === null) {
                    return;
                }

                $modelClass = VersionSnapshotSchema::modelClassFor($versionableType);
                $target = $modelClass::query()->find($versionableId);

                if (! $target instanceof Model || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($target)) {
                    $fail('validation.exists')->translate();

                    return;
                }

                ($this->captureTarget)($target);

                if (VersionSnapshotSchema::isTranslationType($versionableType) && is_array($this->data['snapshot'] ?? null)) {
                    $snapshotLanguageId = StoreVersionProposalRequest::parsePositiveInteger(
                        $this->data['snapshot']['language_id'] ?? null,
                    );

                    if ($snapshotLanguageId !== null && (int) $target->getAttribute('language_id') !== $snapshotLanguageId) {
                        $fail('snapshot.language_id', 'validation.in')->translate();
                    }
                }
            }
        };
    }

    private function parentTargetRule(): ValidationRule
    {
        $captureParent = function (Model $parentTarget): void {
            $this->resolvedParentTarget = $parentTarget;
        };

        return new class($captureParent) implements DataAwareRule, ValidationRule
        {
            /** @var array<string, mixed> */
            private array $data = [];

            /**
             * @param  Closure(Model): void  $captureParent
             */
            public function __construct(
                private readonly Closure $captureParent,
            ) {}

            /**
             * @param  array<string, mixed>  $data
             */
            public function setData(array $data): static
            {
                $this->data = $data;

                return $this;
            }

            /**
             * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
             */
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $versionableType = $this->data['versionable_type'] ?? null;

                if (! is_string($versionableType) || ! VersionSnapshotSchema::isSupportedType($versionableType)) {
                    return;
                }

                $hasVersionableId = StoreVersionProposalRequest::hasValue($this->data['versionable_id'] ?? null);
                $parentDefinition = VersionSnapshotSchema::translationParentDefinition($versionableType);

                if ($hasVersionableId || $parentDefinition === null) {
                    $fail('validation.prohibited')->translate();

                    return;
                }

                $parentId = StoreVersionProposalRequest::parsePositiveInteger($value);

                if ($parentId === null) {
                    return;
                }

                $parentModelClass = $parentDefinition['parent_model'];
                $parentTarget = $parentModelClass::query()->find($parentId);

                if (! $parentTarget instanceof Model || VersionSnapshotSchema::isTargetOrAncestorSoftDeleted($parentTarget)) {
                    $fail('validation.exists')->translate();

                    return;
                }

                ($this->captureParent)($parentTarget);

                if (is_array($this->data['snapshot'] ?? null)) {
                    $snapshotLanguageId = StoreVersionProposalRequest::parsePositiveInteger(
                        $this->data['snapshot']['language_id'] ?? null,
                    );

                    if ($snapshotLanguageId !== null) {
                        $translationModelClass = VersionSnapshotSchema::modelClassFor($versionableType);
                        $approvedAlreadyExists = $translationModelClass::query()
                            ->where($parentDefinition['foreign_key'], $parentId)
                            ->where('language_id', $snapshotLanguageId)
                            ->where('status', ContentStatus::Approved->value)
                            ->exists();

                        if ($approvedAlreadyExists) {
                            $fail('snapshot.language_id', 'validation.unique')->translate();
                        }
                    }
                }
            }
        };
    }

    private function baseVersionRule(): ValidationRule
    {
        $captureBaseVersion = function (Version $baseVersion): void {
            $this->resolvedBaseVersion = $baseVersion;
        };

        return new class($captureBaseVersion) implements DataAwareRule, ValidationRule
        {
            public bool $implicit = true;

            /** @var array<string, mixed> */
            private array $data = [];

            /**
             * @param  Closure(Version): void  $captureBaseVersion
             */
            public function __construct(
                private readonly Closure $captureBaseVersion,
            ) {}

            /**
             * @param  array<string, mixed>  $data
             */
            public function setData(array $data): static
            {
                $this->data = $data;

                return $this;
            }

            /**
             * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
             */
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $versionableType = $this->data['versionable_type'] ?? null;

                if (! is_string($versionableType) || ! VersionSnapshotSchema::isSupportedType($versionableType)) {
                    return;
                }

                $hasVersionableId = StoreVersionProposalRequest::hasValue($this->data['versionable_id'] ?? null);
                $hasParentId = StoreVersionProposalRequest::hasValue($this->data['parent_id'] ?? null);
                $hasBaseVersionId = StoreVersionProposalRequest::hasValue($value);

                if (! $hasVersionableId && $hasParentId && VersionSnapshotSchema::isTranslationType($versionableType)) {
                    if ($hasBaseVersionId) {
                        $fail('validation.prohibited')->translate();
                    }

                    return;
                }

                if (! $hasVersionableId) {
                    return;
                }

                if (! $hasBaseVersionId) {
                    $fail('validation.required')->translate();

                    return;
                }

                $baseVersionId = StoreVersionProposalRequest::parsePositiveInteger($value);
                $versionableId = StoreVersionProposalRequest::parsePositiveInteger($this->data['versionable_id'] ?? null);

                if ($baseVersionId === null || $versionableId === null) {
                    return;
                }

                $baseVersion = Version::query()
                    ->whereKey($baseVersionId)
                    ->where('versionable_type', $versionableType)
                    ->where('versionable_id', $versionableId)
                    ->where('status', VersionStatus::Approved->value)
                    ->first();

                if (! $baseVersion instanceof Version) {
                    $fail('validation.exists')->translate();

                    return;
                }

                ($this->captureBaseVersion)($baseVersion);
            }
        };
    }

    private function deferredSnapshotSchemaRule(): ValidationRule
    {
        return new class implements DataAwareRule, ValidationRule, ValidatorAwareRule
        {
            /** @var array<string, mixed> */
            private array $data = [];

            private ?Validator $validator = null;

            /**
             * @param  array<string, mixed>  $data
             */
            public function setData(array $data): static
            {
                $this->data = $data;

                return $this;
            }

            public function setValidator(Validator $validator): static
            {
                $this->validator = $validator;

                return $this;
            }

            /**
             * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
             */
            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $versionableType = $this->data['versionable_type'] ?? null;

                if (
                    ! is_string($versionableType)
                    || ! VersionSnapshotSchema::isSupportedType($versionableType)
                    || ! is_array($value)
                ) {
                    return;
                }

                $nestedValidator = ValidatorFacade::make(
                    [$attribute => $value],
                    VersionSnapshotSchema::rulesFor($versionableType, $attribute),
                );

                if ($nestedValidator->passes()) {
                    return;
                }

                if ($this->validator !== null) {
                    foreach ($nestedValidator->errors()->messages() as $errorKey => $errorMessages) {
                        foreach ($errorMessages as $errorMessage) {
                            $this->validator->errors()->add($errorKey, $errorMessage);
                        }
                    }

                    return;
                }

                $fail('validation.array')->translate();
            }
        };
    }

    /**
     * @internal
     */
    public static function hasValue(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /**
     * @internal
     */
    public static function parsePositiveInteger(mixed $value): ?int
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

    private function hasNonEmptyValue(mixed $value): bool
    {
        return self::hasValue($value);
    }
}
