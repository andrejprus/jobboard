<?php

namespace Database\Factories\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Profile> */
final class ProfileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->seeker(),
            'data' => [
                'headline' => fake()->jobTitle(),
                'about' => fake()->sentence(),
                'job_preferences' => ['job_search_status' => 'active_search'],
            ],
        ];
    }
}
