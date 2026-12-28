<?php

declare(strict_types=1);

namespace App\Features\Auth\Actions;

use App\Features\Users\Models\User;
use App\Features\Users\Traits\ProfileValidationRules;
use App\Shared\Enums\RoleName;
use App\Shared\Traits\PasswordValidationRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Spatie\Permission\Models\Role;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user with the default contributor role.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        /** @var array{name: string, email: string, password: string} $validated */
        $validated = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(static function () use ($validated): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'is_active' => true,
            ]);

            $defaultRole = Role::findOrCreate(RoleName::User->value, 'web');
            $user->assignRole($defaultRole);

            return $user;
        });
    }
}
