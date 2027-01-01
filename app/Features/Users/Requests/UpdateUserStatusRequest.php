<?php

declare(strict_types=1);

namespace App\Features\Users\Requests;

use App\Features\Users\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateUserStatusRequest extends FormRequest
{
    public function authorize(): Response
    {
        $actor = $this->user();
        $target = $this->route('user');

        if ($actor === null || ! $target instanceof User) {
            return Response::deny();
        }

        return Gate::forUser($actor)->inspect('updateStatus', $target);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_active' => ['required_without:anonymize', 'boolean'],
            'anonymize' => ['sometimes', 'boolean'],
        ];
    }
}
