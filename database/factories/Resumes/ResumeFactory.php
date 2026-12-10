<?php

namespace Database\Factories\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resume> */
final class ResumeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->seeker(),
            'title' => fake()->jobTitle(),
            'language' => 'en',
            'visibility' => ResumeVisibility::Private,
            'is_primary' => false,
        ];
    }

    public function primary(): static
    {
        return $this->state(['is_primary' => true]);
    }

    public function discoverable(): static
    {
        return $this->state(['visibility' => ResumeVisibility::Discoverable]);
    }
}
