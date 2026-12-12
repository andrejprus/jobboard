<?php

namespace Database\Factories\JobCategories;

use App\Models\Companies\Company;
use App\Models\JobCategories\ProfessionSuggestion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProfessionSuggestion> */
class ProfessionSuggestionFactory extends Factory
{
    public function definition(): array
    {
        $path = CatalogOccupation::find('251203')->ids;

        return [
            'company_id' => Company::factory(),
            'author_id' => static fn (array $data) => Company::query()->findOrFail($data['company_id'])->user_id,
            'category_id' => $path['category_id'], 'subcategory_id' => $path['subcategory_id'],
            'profession_name' => 'Optical simulation developer',
            'description' => 'Develops optical sensor simulations.',
            'alternative_names' => ['Optical simulation programmer'],
            'suggested_skills' => ['Optics', 'Programming'],
            'locale' => 'en',
            'justification' => 'A role combining optical modelling and software development.',
            'submission_hash' => hash('sha256', (string) Str::uuid()),
            'possible_duplicate_ids' => [],
        ];
    }
}
