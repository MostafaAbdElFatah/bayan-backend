<?php

declare(strict_types=1);

namespace App\Features\Questions\Requests;

use App\Features\Categories\Enums\CategoryType;
use App\Features\Categories\Rules\MatchingCategoryType;
use App\Features\Questions\Models\Question;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StoreQuestionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to submit a question.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('create', Question::class);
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
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'min:20'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer',
                'distinct',
                new MatchingCategoryType(CategoryType::Question),
            ],
            'tag_ids' => ['sometimes', 'array'],
            'tag_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('tags', 'id'),
            ],
            'publish_immediately' => ['sometimes', 'boolean'],
            'user_id' => ['prohibited', 'exclude'],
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
