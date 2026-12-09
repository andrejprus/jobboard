<?php

namespace Database\Factories\Notifications;

use App\Models\Notifications\ResumeAlert;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResumeAlert>
 */
class ResumeAlertFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->employer(),
            'name' => $this->faker->words(3, true),
            'keywords' => 'PHP AND Laravel',
            'search_criteria' => null,
        ];
    }
}
