<?php

namespace Database\Factories\Companies;

use App\Enums\Companies\CompanyContactKind;
use App\Enums\Companies\CompanyContactMethod;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyContact> */
final class CompanyContactFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'kind' => CompanyContactKind::RecruitmentEmail,
            'value' => 'careers@example.test',
            'preferred_contact_method' => CompanyContactMethod::Email,
            'is_public' => false,
        ];
    }

    public function published(): self
    {
        return $this->state(fn () => ['is_public' => true]);
    }
}
