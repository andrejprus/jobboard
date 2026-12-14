<?php

namespace Database\Factories\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Profile> */
final class ProfileFactory extends Factory
{
    public function forOccupation(CatalogOccupation|string $choice): self
    {
        $occupation = is_string($choice) ? CatalogOccupation::find($choice) : $choice;

        return $this->state(fn (array $attributes) => [
            'data' => array_replace($attributes['data'], $occupation->profile()),
        ]);
    }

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
