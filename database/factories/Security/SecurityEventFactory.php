<?php

namespace Database\Factories\Security;

use App\Enums\Security\SecurityEventType;
use App\Models\Security\SecurityEvent;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecurityEvent>
 */
class SecurityEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'email' => fake()->safeEmail(),
            'type' => fake()->randomElement(SecurityEventType::cases()),
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'meta' => null,
        ];
    }
}
