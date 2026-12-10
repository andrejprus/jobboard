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
}
