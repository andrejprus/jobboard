<?php

namespace Database\Factories\Geography;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<City>
 */
class CityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'region_id' => Region::factory(),
            'country_id' => fn (array $attributes): int => (int) Region::query()->findOrFail($attributes['region_id'])->country_id,
            'type' => 'city',
            'name' => fake()->city(),
            'native_name' => fn (array $attributes): string => $attributes['name'],
            'slug' => fn (array $attributes): string => Str::slug($attributes['native_name']),
            'search_name' => fn (array $attributes): string => GeographyNames::normalize($attributes['native_name']),
            'search_aliases' => fn (array $attributes): string => GeographyNames::aliases([
                $attributes['name'],
                $attributes['native_name'],
                ...array_values($attributes['labels'] ?? []),
                ...($attributes['alternate_names'] ?? []),
            ]),
        ];
    }

    public function directlyIn(Country $country): static
    {
        return $this->for($country)->state(['region_id' => null]);
    }
}
