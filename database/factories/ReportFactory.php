<?php

namespace Database\Factories;

use App\Models\JobListing;
use App\Models\Report;
use App\Models\User;
use App\Support\Cabinets\ReportReason;
use App\Support\Cabinets\ReportStatus;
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
            'reportable_type' => JobListing::class,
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
