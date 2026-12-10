<?php

namespace Database\Factories\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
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
            'status' => ApplicationStatus::Pending,
        ];
    }
}
