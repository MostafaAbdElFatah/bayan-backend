<?php

declare(strict_types=1);

namespace App\Features\Versioning\Requests;

use App\Features\Answers\Models\Answer;
use App\Features\Answers\Rules\DistinctMethodologyStepOrder;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ApproveInitialAnswerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to moderate and approve the route-bound pending answer.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        $answer = $this->route('answer');

        if ($answer instanceof Answer) {
            if ($answer->trashed()) {
                return Response::allow();
            }

            return Gate::forUser($user)->inspect('moderate', $answer);
        }

        return Gate::forUser($user)->inspect('moderate', Answer::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('languages', 'id')->where(
                    static fn (Builder $query): Builder => $query->where('is_active', true),
                ),
            ],
            'steps' => ['bail', 'sometimes', 'nullable', 'array', 'min:1', new DistinctMethodologyStepOrder],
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
