<?php

namespace Database\Factories\Users;

use App\Models\Users\User;
use App\Enums\Identity\AdminLevel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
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
            'role' => 'seeker',
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * A job seeker account.
     */
    public function seeker(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'seeker']);
    }

    /**
     * An employer account.
     */
    public function employer(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'employer']);
    }

    /**
     * An administrator (default level: owner). The stored role is only a placeholder, `employer`, so the role
     * based candidate queries and chat checks never see administrators; User::cabinet() reports `admin`.
     */
    public function admin(AdminLevel|string $level = AdminLevel::Owner): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'employer',
            'is_admin' => true,
            'admin_level' => $level instanceof AdminLevel ? $level->value : $level,
        ]);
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
}
