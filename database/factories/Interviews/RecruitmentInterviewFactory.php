<?php

namespace Database\Factories\Interviews;

use App\Enums\Interviews\InterviewFormat;
use App\Enums\Interviews\InterviewStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/** @extends Factory<RecruitmentInterview> */
class RecruitmentInterviewFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'company_id' => fn (array $attributes) => JobListing::query()
                ->whereHas('applications', fn ($query) => $query->whereKey($attributes['application_id']))
                ->firstOrFail(['company_id'])->company_id,
            'organizer_id' => fn (array $attributes) => Company::query()->findOrFail($attributes['company_id'], ['user_id'])->user_id,
            'starts_at' => now()->addWeek()->startOfHour(),
            'ends_at' => fn (array $attributes) => Carbon::parse($attributes['starts_at'])->addHour(),
            'timezone' => 'UTC',
            'format' => InterviewFormat::Remote->value,
            'status' => InterviewStatus::Invited->value,
        ];
    }
}
