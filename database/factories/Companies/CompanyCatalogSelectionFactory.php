<?php

namespace Database\Factories\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyCatalogSelection;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyCatalogSelection> */
final class CompanyCatalogSelectionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'reference_id' => fn () => $this->reference('benefits', 'professional-training', 'Professional training')->getKey(),
            'kind' => 'benefits',
            'is_public' => true,
        ];
    }

    public function withReference(ReferenceEntry $reference): self
    {
        return $this->state(fn () => ['reference_id' => $reference->getKey(), 'kind' => $reference->kind]);
    }

    private function reference(string $kind, string $code, string $label): ReferenceEntry
    {
        return ReferenceEntry::unguarded(fn () => ReferenceEntry::query()->firstOrCreate(
            ['kind' => $kind, 'code' => $code], ['name' => $label, 'active' => true],
        ));
    }
}
