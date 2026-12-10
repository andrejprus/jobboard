<?php

namespace Tests\Feature\Jobs;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_counts_and_ranks_only_available_jobs(): void
    {
        $category = Category::factory()->create(['name' => 'Engineering']);
        $older = JobListing::factory()->for($category)->create([
            'title' => 'Older vacancy', 'country' => 'LT', 'city' => 'Vilnius', 'published_at' => now()->subDays(3),
        ]);
        $latest = JobListing::factory()->for($category)->create([
            'title' => 'Latest vacancy', 'company_id' => $older->company_id, 'country' => 'LT', 'city' => 'Vilnius',
            'created_at' => now()->subDays(7), 'published_at' => now()->subDay(),
            'description' => str_repeat('a', 2000),
        ]);
        JobListing::factory()->for($category)->create(['title' => 'Hidden vacancy', 'moderation_status' => 'hidden']);
        JobListing::factory()->for($category)->create(['title' => 'Expired vacancy', 'expires_at' => now()->subDay()]);

        $this->getJson('/api/v1/public/home')->assertOk()
            ->assertJsonPath('data.total_jobs', 2)
            ->assertJsonPath('data.total_hiring_companies', 1)
            ->assertJsonCount(2, 'data.latest_jobs')
            ->assertJsonPath('data.latest_jobs.0.id', $latest->id)
            ->assertJsonPath('data.latest_jobs.0.description', str_repeat('a', 1000))
            ->assertJsonMissingPath('data.latest_jobs.0.screening_questions')
            ->assertJsonPath('data.categories.0.jobs_count', 2)
            ->assertJsonPath('data.companies.0.jobs_count', 2)
            ->assertJsonPath('data.cities.0.name', 'Vilnius')
            ->assertJsonPath('data.cities.0.jobs_count', 2)
            ->assertJsonMissing(['title' => 'Hidden vacancy'])
            ->assertJsonMissing(['title' => 'Expired vacancy']);
    }

    public function test_catalog_filters_home_search_and_preserves_legacy_terms(): void
    {
        $category = Category::factory()->create();
        $type = JobType::factory()->create();
        $matches = JobListing::factory()->for($category)->for($type, 'jobType')->create(['title' => 'Platform engineer']);
        $matches->jobFormDetails()->create(['data' => ['work_format' => 'onsite']]);
        $matches->skills()->attach(Skill::factory()->create(['name' => 'Pipeline Telemetry Fixture'])->id);
        $remote = JobListing::factory()->for($category)->for($type, 'jobType')->create(['title' => 'Platform tester']);
        $remote->jobFormDetails()->create(['data' => ['work_format' => 'remote']]);

        $this->getJson('/api/v1/public/jobs?'.http_build_query([
            'q' => 'Platform', 'category_id' => $category->id, 'employment_type' => $type->id, 'work_mode' => 'office',
        ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matches->id);
        $this->getJson('/api/jobs?search=Platform')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/public/jobs?'.http_build_query(['q' => 'Pipeline Telemetry Fixture']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $matches->id);
        $this->getJson('/api/v1/public/jobs?'.http_build_query([
            'q' => str_repeat('x', 151), 'category_id' => 99999, 'employment_type' => 99999, 'work_mode' => 'unknown',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['q', 'category_id', 'employment_type', 'work_mode']);
    }

    public function test_home_returns_empty_counts_when_nothing_can_be_published(): void
    {
        JobListing::factory()->create(['moderation_status' => 'hidden']);
        JobListing::factory()->create(['expires_at' => now()->subDay()]);

        $this->getJson('/api/v1/public/home')->assertOk()
            ->assertJsonPath('data.total_jobs', 0)
            ->assertJsonPath('data.total_hiring_companies', 0)
            ->assertJsonCount(0, 'data.latest_jobs')
            ->assertJsonCount(0, 'data.categories')
            ->assertJsonCount(0, 'data.companies')
            ->assertJsonCount(0, 'data.cities');
    }
}
