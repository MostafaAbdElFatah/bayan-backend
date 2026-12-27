<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Features\Users\Models\User;
use App\Shared\Enums\RoleName;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
#[UseModel(User::class)]
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'is_active' => true,
            'anonymized_at' => null,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * Assign the super-admin role after creating the user.
     */
    public function superAdmin(): static
    {
        return $this->withRole(RoleName::SuperAdmin);
    }

    /**
     * Assign the admin role after creating the user.
     */
    public function admin(): static
    {
        return $this->withRole(RoleName::Admin);
    }

    /**
     * Assign the reviewer role after creating the user.
     */
    public function reviewer(): static
    {
        return $this->withRole(RoleName::Reviewer);
    }

    /**
     * Assign the translator role after creating the user.
     */
    public function translator(): static
    {
        return $this->withRole(RoleName::Translator);
    }

    /**
     * Indicate that the user account is deactivated.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the user account has been anonymized and deactivated.
     */
    public function anonymized(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => 'Anonymized User',
            'email' => 'anonymized-'.Str::uuid()->toString().'@anonymized.local',
            'email_verified_at' => null,
            'is_active' => false,
            'anonymized_at' => now(),
            'remember_token' => null,
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Attach a persisted Spatie role after user creation.
     */
    private function withRole(RoleName $roleName): static
    {
        return $this->afterCreating(static function (User $user) use ($roleName): void {
            $role = Role::findOrCreate($roleName->value, 'web');
            $user->assignRole($role);
        });
    }
}
