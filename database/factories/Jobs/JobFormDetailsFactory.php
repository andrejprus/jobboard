<?php

namespace Database\Factories\Jobs;

use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<JobFormDetails> */
class JobFormDetailsFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'job_id' => JobListing::factory(),
            'data' => ['language' => 'en', 'summary' => $this->faker->sentence()],
        ];
    }
}
