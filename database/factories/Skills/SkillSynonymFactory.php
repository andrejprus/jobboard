<?php

namespace Database\Factories\Skills;

use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SkillSynonym> */
final class SkillSynonymFactory extends Factory
{
    public function definition(): array
    {
        return [
            'skill_id' => Skill::factory(),
            'name' => $this->faker->unique()->words(2, true),
        ];
    }
}
