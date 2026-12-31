<?php

declare(strict_types=1);

namespace App\Features\Answers\Requests;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Rules\DistinctMethodologyStepOrder;
use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Rules\MatchingCategoryType;
use App\Features\Questions\Models\Question;
use App\Shared\Enums\ContentStatus;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StoreAnswerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to submit or publish an answer on the target question.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        $createResponse = Gate::forUser($user)->inspect('create', Answer::class);

        if ($createResponse->denied()) {
            return $createResponse;
        }

        $question = $this->route('question');

        if ($question instanceof Question) {
            if ($question->trashed()) {
                return Response::denyAsNotFound();
            }

            if ($question->status !== ContentStatus::Approved) {
                return Gate::forUser($user)->allows('view', $question)
                    ? Response::deny()
                    : Response::denyAsNotFound();
            }
        }

        return $createResponse;
    }

    /**
     * Determine whether the authenticated actor requested and is authorized to publish immediately.
     */
    public function shouldPublishImmediately(): bool
    {
        $user = $this->user();

        if ($user === null || ! $this->boolean('publish_immediately')) {
            return false;
        }

        return Gate::forUser($user)->allows('publish', Answer::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $stepsRules = $this->shouldPublishImmediately()
            ? ['bail', 'required', 'array', 'min:1', new DistinctMethodologyStepOrder]
            : ['bail', 'sometimes', 'nullable', 'array', new DistinctMethodologyStepOrder];

        return [
            'language_id' => [
                'required',
                'integer',
                Rule::exists('languages', 'id')->where(
                    static fn (Builder $query): Builder => $query->where('is_active', true),
                ),
            ],
            'short_answer' => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            'detailed_answer' => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer',
                'distinct',
                new MatchingCategoryType(CategoryType::Answer),
            ],
            'publish_immediately' => ['sometimes', 'boolean'],
            'steps' => $stepsRules,
            'steps.*.step_order' => ['sometimes'],
            'steps.*.methodology_type' => ['sometimes'],
            'steps.*.name' => ['required', 'string', 'max:255', 'not_regex:/\A\s*\z/u'],
            'steps.*.description' => ['required', 'string', 'not_regex:/\A\s*\z/u'],
            'user_id' => ['prohibited', 'exclude'],
            'question_id' => ['prohibited', 'exclude'],
            'status' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'roles' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
            'reviewed_by' => ['prohibited', 'exclude'],
            'reviewed_at' => ['prohibited', 'exclude'],
            'translated_by' => ['prohibited', 'exclude'],
        ];
    }
}
