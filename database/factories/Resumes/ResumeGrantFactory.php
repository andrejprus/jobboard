<?php

namespace Database\Factories\Resumes;

use App\Models\Companies\Company;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ResumeGrant> */
final class ResumeGrantFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'resume_version_id' => ResumeVersion::factory()->for(Resume::factory()->discoverable()),
            'company_id' => Company::factory(),
        ];
    }
}
