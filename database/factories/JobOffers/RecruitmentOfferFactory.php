<?php

namespace Database\Factories\JobOffers;

use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RecruitmentOffer> */
class RecruitmentOfferFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'application_id' => Application::factory(),
            'company_id' => fn (array $attributes) => JobListing::query()
                ->whereHas('applications', fn ($query) => $query->whereKey($attributes['application_id']))
                ->firstOrFail(['company_id'])->company_id,
            'version' => 1,
            'revision' => 1,
            'status' => OfferStatus::Draft,
            'title' => $this->faker->sentence(3),
            'terms' => $this->faker->paragraph(),
            'expires_on' => now()->addWeeks(2)->toDateString(),
        ];
    }
}
