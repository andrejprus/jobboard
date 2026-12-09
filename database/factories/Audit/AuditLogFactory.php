<?php

namespace Database\Factories\Audit;

use App\Models\Audit\AuditLog;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory()->admin(),
            'action' => fake()->randomElement(['user.blocked', 'job.hidden', 'company.verified']),
            'subject_type' => (new User)->getMorphClass(),
            'subject_id' => User::factory(),
            'meta' => ['reason' => fake()->sentence()],
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }
}
