<?php

namespace Database\Factories\Geography;

use App\Models\Geography\Country;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Country>
 */
class CountryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->regexify('(Q[M-Z]|X[A-JL-Z]|ZZ)'),
            'name' => fn (array $attributes): string => 'Test country '.$attributes['code'],
            'native_name' => fn (array $attributes): string => $attributes['name'],
            'slug' => fn (array $attributes): string => Str::slug($attributes['native_name']),
            'search_name' => fn (array $attributes): string => GeographyNames::normalize($attributes['native_name']),
            'allows_direct_cities' => false,
        ];
    }
}
