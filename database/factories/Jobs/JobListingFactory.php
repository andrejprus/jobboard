<?php

namespace Database\Factories\Jobs;

use App\Enums\Jobs\JobStatus;
use App\Enums\Moderation\ModerationStatus;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use Database\Factories\JobCategories\CatalogOccupation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JobListing>
 */
class JobListingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = $this->faker->jobTitle();

        return [
            'company_id' => Company::factory(),
            'category_id' => static fn () => Category::query()->visibleForDiscovery()->where('slug', 'technology')->value('id') ?? Category::factory(),
            'job_type_id' => JobType::factory(), // Will likely be overridden
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(6),
            'description' => $this->faker->paragraphs(3, true),
            'location' => $this->faker->city(),
            'salary_range' => '$'.$this->faker->numberBetween(50, 150).'k - $'.$this->faker->numberBetween(160, 250).'k',
            'status' => JobStatus::Active,
        ];
    }

    public function forOccupation(CatalogOccupation|string $choice, array $details = []): self
    {
        $occupation = is_string($choice) ? CatalogOccupation::find($choice) : $choice;

        return $this->state(['category_id' => $occupation->ids['category_id'], 'title' => $occupation->name])
            ->afterCreating(static function (JobListing $job) use ($occupation, $details): void {
                if ($job->category_id !== $occupation->ids['category_id']) {
                    throw new \InvalidArgumentException('LPK: '.$occupation->codes['profession_code']);
                }
                $job->jobFormDetails()->create(['data' => [...$details, ...$occupation->ids]]);
            });
    }

    public function published(): self
    {
        return $this->state(fn () => [
            'status' => JobStatus::Active, 'moderation_status' => ModerationStatus::Approved,
            'is_draft' => false, 'published_at' => now(), 'closed_at' => null, 'paused_at' => null, 'archived_at' => null,
        ]);
    }

    public function draft(): self
    {
        return $this->state(fn () => [
            'status' => JobStatus::Closed, 'is_draft' => true, 'published_at' => null,
            'closed_at' => null, 'paused_at' => null, 'archived_at' => null,
        ]);
    }

    public function archived(): self
    {
        return $this->state(fn () => ['status' => JobStatus::Closed, 'is_draft' => false, 'archived_at' => now(), 'closed_at' => now()]);
    }
}
