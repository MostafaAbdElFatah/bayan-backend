<?php

declare(strict_types=1);

namespace App\Features\Versioning\Requests;

use App\Features\Answers\Models\Answer;
use App\Features\Questions\Models\Question;
use App\Features\Versioning\Enums\VersionCommentType;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Translation\PotentiallyTranslatedString;
use UnexpectedValueException;

final class RejectSubmissionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to reject the route-bound question or answer submission.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        $question = $this->route('question');

        if ($question instanceof Question) {
            if ($question->trashed()) {
                return Response::deny();
            }

            return Gate::forUser($user)->inspect('moderate', $question);
        }

        $answer = $this->route('answer');

        if ($answer instanceof Answer) {
            if ($answer->trashed()) {
                return Response::deny();
            }

            return Gate::forUser($user)->inspect('moderate', $answer);
        }

        return Response::deny();
    }

    /**
     * Normalize wire-string comment types and trim rejection feedback body before validation.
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

        $body = $this->input('body');

        if (is_string($body)) {
            $merges['body'] = trim($body);
        }

        if ($merges !== []) {
            $this->merge($merges);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'comment_type' => [
                'required',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    /** @var Closure(string, ?string=): PotentiallyTranslatedString $fail */
                    $resolved = VersionCommentType::tryFromMixed($value);

                    if (! in_array($resolved, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
                        $fail('validation.in')->translate();
                    }
                },
            ],
            'body' => ['required', 'string', 'min:10', 'max:5000', 'not_regex:/\A\s*\z/u'],
            'user_id' => ['prohibited', 'exclude'],
            'version_id' => ['prohibited', 'exclude'],
            'status' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'roles' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
            'reviewed_by' => ['prohibited', 'exclude'],
            'reviewed_at' => ['prohibited', 'exclude'],
        ];
    }

    /**
     * Resolve the validated rejection comment type enum case.
     *
     * @throws UnexpectedValueException
     */
    public function commentType(): VersionCommentType
    {
        $resolved = VersionCommentType::tryFromMixed($this->validated('comment_type'));

        if (! in_array($resolved, [VersionCommentType::ChangeRequest, VersionCommentType::Rejection], true)) {
            throw new UnexpectedValueException('Validated comment_type must be change_request or rejection.');
        }

        return $resolved;
    }
}
