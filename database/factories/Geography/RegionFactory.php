<?php

namespace Database\Factories\Geography;

use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Region>
 */
class RegionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'country_id' => Country::factory(),
            'type' => 'region',
            'name' => fake()->city().' Region',
            'native_name' => fn (array $attributes): string => $attributes['name'],
            'slug' => fn (array $attributes): string => Str::slug($attributes['native_name']),
            'search_name' => fn (array $attributes): string => GeographyNames::normalize($attributes['native_name']),
        ];
    }
}
