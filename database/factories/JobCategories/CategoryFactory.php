<?php

namespace Database\Factories\JobCategories;

use App\Models\JobCategories\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = $this->faker->unique()->word(); // Or use specific list in seeder

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name),
        ];
    }
}
