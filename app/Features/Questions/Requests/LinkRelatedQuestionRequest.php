<?php

declare(strict_types=1);

namespace App\Features\Questions\Requests;

use App\Features\Questions\Models\Question;
use App\Features\Questions\Models\RelatedQuestion;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class LinkRelatedQuestionRequest extends FormRequest
{
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        return Gate::forUser($user)->inspect('manageRelated', Question::class);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        $routeQuestion = $this->route('question');
        if ($routeQuestion instanceof Question) {
            $merged['source_question_id'] = $routeQuestion->id;
        } elseif (is_string($routeQuestion) && ctype_digit($routeQuestion)) {
            $merged['source_question_id'] = (int) $routeQuestion;
        }

        $routeRelated = $this->route('relatedQuestion');
        if (! $this->has('related_question_id') && $routeRelated !== null) {
            if ($routeRelated instanceof Question) {
                $merged['related_question_id'] = $routeRelated->id;
            } elseif (is_string($routeRelated) && ctype_digit($routeRelated)) {
                $merged['related_question_id'] = (int) $routeRelated;
            }
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'source_question_id' => [
                'required',
                'integer',
                Rule::exists('questions', 'id')->whereNull('deleted_at'),
            ],
            'related_question_id' => [
                'required',
                'integer',
                'different:source_question_id',
                Rule::exists('questions', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $sourceId = (int) $this->input('source_question_id');
            $relatedId = (int) $this->input('related_question_id');

            if ($sourceId <= 0 || $relatedId <= 0 || $sourceId === $relatedId) {
                return;
            }

            [$lowerId, $higherId] = [min($sourceId, $relatedId), max($sourceId, $relatedId)];

            if (
                RelatedQuestion::query()
                    ->where('question_id', $lowerId)
                    ->where('related_question_id', $higherId)
                    ->exists()
            ) {
                $validator->errors()->add(
                    'related_question_id',
                    (string) __('validation.related_question_already_linked'),
                );
            }
        });
    }
}
