<?php

namespace Database\Factories\Moderation;

use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'reportable_type' => (new JobListing)->getMorphClass(),
            'reportable_id' => JobListing::factory(),
            'reason' => fake()->randomElement(ReportReason::cases()),
            'details' => fake()->sentence(),
            'status' => ReportStatus::Open,
        ];
    }

    /**
     * A resolved report (resolution fields are guarded, so they are set here, not through mass assignment).
     */
    public function resolved(?User $by = null): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Resolved,
            'resolved_by' => $by?->getKey() ?? User::factory()->admin(),
            'resolved_at' => now(),
            'resolution_note' => 'Handled.',
        ]);
    }
}
