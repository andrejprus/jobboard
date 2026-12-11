<?php

namespace Database\Factories\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyProfile> */
class CompanyProfileFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'legal_name' => $this->faker->company(),
            'employee_count' => $this->faker->numberBetween(2, 200),
        ];
    }

    public function withPublicOffice(): static
    {
        return $this->state(fn () => [
            'office_latitude' => $this->faker->latitude(),
            'office_longitude' => $this->faker->longitude(),
            'office_hours' => 'Monday to Friday, 09:00–17:00',
            'arrival_instructions' => 'Use the main entrance and ask for reception.',
            'accessibility_info' => 'Step-free entrance and lift to the office.',
            'products_services' => $this->faker->sentence(),
            'careers_url' => 'https://careers.example.org/jobs',
        ]);
    }
}
