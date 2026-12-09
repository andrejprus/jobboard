<?php

namespace Database\Factories\Skills;

use App\Models\Skills\Skill;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Skill>
 */
class SkillFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst($this->faker->unique()->word()).' '.$this->faker->unique()->numberBetween(1, 1_000_000),
        ];
    }
}
