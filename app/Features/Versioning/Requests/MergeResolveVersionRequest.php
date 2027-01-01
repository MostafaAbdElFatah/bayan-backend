<?php

declare(strict_types=1);

namespace App\Features\Versioning\Requests;

use App\Features\Versioning\DTOs\VersionSnapshotSchema;
use App\Features\Versioning\Enums\VersionCommentType;
use App\Features\Versioning\Models\Version;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Translation\PotentiallyTranslatedString;
use UnexpectedValueException;

final class MergeResolveVersionRequest extends FormRequest
{
    /**
     * Determine if the authenticated moderator is authorized to merge-resolve the bound stale `Version`.
     */
    public function authorize(): Response
    {
        $user = $this->user();
        $version = $this->route('version');

        if ($user === null || ! $version instanceof Version) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('review', $version);
    }

    /**
     * Normalize optional `comment_type` wire strings and trim explanatory `body` before validation.
     */
    protected function prepareForValidation(): void
    {
        $merges = [];

        if ($this->has('comment_type')) {
            $rawCommentType = $this->input('comment_type');

            if ($rawCommentType instanceof VersionCommentType) {
                $merges['comment_type'] = $rawCommentType->value;
            } elseif (is_string($rawCommentType)) {
                $resolved = VersionCommentType::tryFromLegacyString($rawCommentType);

                if ($resolved !== null) {
                    $merges['comment_type'] = $resolved->value;
                }
            }
        }

        if (! $this->has('body') && is_string($this->input('comment_body'))) {
            $merges['body'] = trim((string) $this->input('comment_body'));
        } elseif (is_string($this->input('body'))) {
            $merges['body'] = trim((string) $this->input('body'));
        }

        if ($merges !== []) {
            $this->merge($merges);
        }
    }

    /**
     * Get the validation rules that apply to the manual Q2 conflict merge-resolution request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $version = $this->route('version');
        $snapshotRules = ($version instanceof Version && VersionSnapshotSchema::isSupportedType($version->versionable_type))
            ? VersionSnapshotSchema::rulesFor($version->versionable_type, 'snapshot')
            : ['snapshot' => ['required', 'array']];

        return [
            ...$snapshotRules,
            'comment_type' => [
                'sometimes',
                'nullable',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var Closure(string, ?string=): PotentiallyTranslatedString $fail */
                    if ($value === null) {
                        return;
                    }

                    $resolved = VersionCommentType::tryFromMixed($value);

                    if (! in_array($resolved, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
                        $fail('validation.in')->translate();
                    }
                },
            ],
            'body' => ['required', 'string', 'min:10', 'max:5000', 'not_regex:/\A\s*\z/u'],
            'user_id' => ['prohibited', 'exclude'],
            'submitted_by' => ['prohibited', 'exclude'],
            'version_id' => ['prohibited', 'exclude'],
            'version_number' => ['prohibited', 'exclude'],
            'status' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'roles' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
            'reviewed_by' => ['prohibited', 'exclude'],
            'reviewed_at' => ['prohibited', 'exclude'],
        ];
    }

    /**
     * Build the normalized merged `VersionSnapshotSchema` DTO for the target versionable type.
     */
    public function snapshotSchema(string $versionableType): VersionSnapshotSchema
    {
        /** @var array<string, mixed> $snapshot */
        $snapshot = $this->validated('snapshot');

        return VersionSnapshotSchema::normalize($versionableType, $snapshot);
    }

    /**
     * Resolve the explanatory comment type recorded on the superseded stale proposal (defaults to `ChangeRequest`).
     *
     * @throws UnexpectedValueException
     */
    public function commentType(): VersionCommentType
    {
        $rawType = $this->validated('comment_type');

        if ($rawType === null) {
            return VersionCommentType::ChangeRequest;
        }

        $resolved = VersionCommentType::tryFromMixed($rawType);

        if (! in_array($resolved, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
            throw new UnexpectedValueException('Validated comment_type must be change_request or rejection.');
        }

        return $resolved;
    }

    /**
     * Resolve the trimmed explanatory feedback body recorded on the superseded stale proposal.
     */
    public function commentBody(): string
    {
        return (string) $this->validated('body');
    }
}
