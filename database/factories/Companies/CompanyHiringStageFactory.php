<?php

namespace Database\Factories\Companies;

use App\Enums\Companies\HiringStageDurationUnit;
use App\Enums\Interviews\InterviewFormat;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyHiringStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CompanyHiringStage> */
final class CompanyHiringStageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Recruiter interview',
            'description' => 'A brief conversation to discuss the role and working arrangements.',
            'translations' => ['lt' => ['name' => 'Pokalbis su atrankos specialistu']],
            'interview_format' => InterviewFormat::Remote,
            'estimated_duration' => 45,
            'duration_unit' => HiringStageDurationUnit::Minutes,
            'is_public' => true,
            'sort_order' => 10,
        ];
    }
}
