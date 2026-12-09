<?php

namespace Database\Factories;

use App\Models\Application;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Application>
 */
class ApplicationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_id' => JobListing::factory(),
            'user_id' => User::factory()->seeker(),
            'resume_path' => 'resumes/'.$this->faker->uuid().'.pdf',
            'cover_letter' => $this->faker->paragraph(),
            'status' => 'pending',
        ];
    }
}
