<?php

namespace Database\Factories;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'roles' => [Role::Moderator],
            'active' => true,
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function lead(): static
    {
        return $this->state(['roles' => [Role::Lead]]);
    }

    public function contentCreator(): static
    {
        return $this->state(['roles' => [Role::ContentCreator]]);
    }

    public function moderator(): static
    {
        return $this->state(['roles' => [Role::Moderator]]);
    }

    public function designer(string $specialty = 'graphic'): static
    {
        return $this->state(['roles' => [Role::Designer], 'specialty' => $specialty]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(['must_change_password' => true]);
    }
}
