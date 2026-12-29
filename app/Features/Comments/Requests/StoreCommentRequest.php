<?php

declare(strict_types=1);

namespace App\Features\Comments\Requests;

use App\Features\Comments\Models\Comment;
use App\Features\Questions\Models\Question;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class StoreCommentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to create a comment on the target question.
     */
    public function authorize(): Response
    {
        $user = $this->user();

        if ($user === null) {
            return Response::deny();
        }

        $question = $this->route('question');
        $arguments = $question instanceof Question
            ? [Comment::class, $question]
            : Comment::class;

        return Gate::forUser($user)->inspect('create', $arguments);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
            'user_id' => ['prohibited', 'exclude'],
            'question_id' => ['prohibited', 'exclude'],
            'status' => ['prohibited', 'exclude'],
            'role' => ['prohibited', 'exclude'],
            'roles' => ['prohibited', 'exclude'],
            'permissions' => ['prohibited', 'exclude'],
            'reviewed_by' => ['prohibited', 'exclude'],
            'reviewed_at' => ['prohibited', 'exclude'],
        ];
    }
}
