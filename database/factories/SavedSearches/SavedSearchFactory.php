<?php

namespace Database\Factories\SavedSearches;

use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SavedSearch> */
final class SavedSearchFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->seeker(),
            'title' => fake()->jobTitle(),
            'filters' => ['search' => fake()->jobTitle()],
        ];
    }
}
