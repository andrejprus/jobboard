<?php

namespace Database\Factories\Companies;

use App\Enums\Companies\CompanyLocationType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\Geography\City;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyOffice> */
final class CompanyOfficeFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => $this->faker->unique()->city().' workplace',
            'location_type' => CompanyLocationType::RegionalOffice,
            'description' => 'A fictional workplace for testing.',
            'is_active' => true,
            'is_public' => true,
        ];
    }

    public function inCity(City $city, string $timezone = 'UTC'): self
    {
        return $this->state(fn () => [
            'country_id' => $city->country_id,
            'region_id' => $city->region_id,
            'city_id' => $city->id,
            'latitude' => $city->latitude,
            'longitude' => $city->longitude,
            'timezone' => $timezone,
        ]);
    }

    public function headquarters(): self
    {
        return $this->state(fn () => ['location_type' => CompanyLocationType::Headquarters, 'is_headquarters' => true]);
    }
}
