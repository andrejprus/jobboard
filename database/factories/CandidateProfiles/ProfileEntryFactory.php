<?php

namespace Database\Factories\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProfileEntry> */
final class ProfileEntryFactory extends Factory
{
    public function forOccupation(CatalogOccupation|string $choice): self
    {
        $occupation = is_string($choice) ? CatalogOccupation::find($choice) : $choice;

        return $this->state(fn (array $attributes) => [
            'data' => array_replace($attributes['data'], [...$occupation->codes, 'position' => $occupation->name]),
        ]);
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->seeker(),
            'type' => 'work',
            'data' => [
                'position' => fake()->jobTitle(),
                'company' => fake()->company(),
                'starts_at' => now()->subYear()->toDateString(),
                'current' => true,
            ],
        ];
    }

    public function education(): static
    {
        return $this->state(fn (): array => [
            'type' => 'education',
            'data' => ['institution' => fake()->company(), 'specialty' => 'Information systems'],
        ]);
    }

    public function certificate(): static
    {
        return $this->state(fn (): array => [
            'type' => 'certificate',
            'data' => ['name' => fake()->words(3, true), 'issuer' => fake()->company(), 'does_not_expire' => true],
        ]);
    }

    public function language(string $code, string $name, string $proficiency = 'B2'): static
    {
        return $this->state([
            'type' => 'language',
            'unique_key' => $code,
            'data' => ['language' => $name, 'language_code' => $code, 'proficiency' => $proficiency],
        ]);
    }

    public function skill(Skill $skill): static
    {
        return $this->state([
            'type' => 'skill',
            'unique_key' => (string) $skill->id,
            'data' => ['skill_id' => $skill->id],
        ])->afterCreating(static function (ProfileEntry $entry) use ($skill): void {
            $entry->user->skills()->syncWithoutDetaching([$skill->id]);
        });
    }

    public function portfolio(): static
    {
        return $this->state(fn (): array => [
            'type' => 'portfolio',
            'data' => ['title' => fake()->words(3, true), 'visibility' => 'private'],
        ]);
    }
}
