<?php

namespace Database\Factories\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyCertification;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyCertification> */
final class CompanyCertificationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'certification_type_id' => fn () => ReferenceEntry::unguarded(fn () => ReferenceEntry::query()->firstOrCreate(
                ['kind' => 'company_certification_types', 'code' => 'professional-accreditation'],
                ['name' => 'Professional accreditation', 'active' => true],
            ))->getKey(),
            'title' => 'DEMO · Evidence exercise',
            'issuer' => 'Demonstration certification programme',
            'description' => 'This fictional example certifies no organisation or qualification.',
            'issued_at' => now()->subMonth()->toDateString(),
            'does_not_expire' => true,
            'is_public' => false,
        ];
    }
}
