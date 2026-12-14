<?php

namespace Database\Factories\Resumes;

use App\Enums\Resumes\ResumeFormat;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ResumeVersion> */
final class ResumeVersionFactory extends Factory
{
    public function forOccupation(CatalogOccupation|string $choice): self
    {
        $occupation = is_string($choice) ? CatalogOccupation::find($choice) : $choice;

        return $this->state(['content' => $occupation->codes]);
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'resume_id' => Resume::factory(),
            'version' => 1,
            'path' => 'resumes/'.Str::uuid().'.pdf',
            'original_name' => 'resume.pdf',
            'format' => ResumeFormat::Pdf,
            'size_bytes' => 1024,
        ];
    }
}
