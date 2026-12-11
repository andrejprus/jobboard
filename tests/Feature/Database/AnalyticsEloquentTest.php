<?php

namespace Tests\Feature\Database;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\SystemHealth\ApiRequestMetric;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AnalyticsEloquentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_facets_keep_combined_labels_and_the_unrestricted_registration_window(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-01-15'));
        $company = Company::query()->whereBelongsTo($this->employer(), 'user')->sole();
        $first = Category::factory()->create(['name' => 'Engineering']);
        $second = Category::factory()->create(['name' => 'Engineering']);
        $job = JobListing::factory()->for($company)->for($first)->create(['country' => 'LT', 'city' => 'Vilnius']);
        JobListing::factory()->for($company)->for($second)->create(['country' => 'LT', 'city' => 'Vilnius']);
        $historical = $this->seeker(['created_at' => now()->subYears(2)]);
        Profile::factory()->for($historical, 'user')->create(['data' => ['locale' => 'lt']]);
        Application::factory()->for($job, 'job')->for($historical, 'user')->create();

        $other = Company::query()->whereBelongsTo($this->employer(), 'user')->sole();
        JobListing::factory()->for($other)->for($second)->create(['country' => 'LT', 'city' => 'Vilnius']);

        Sanctum::actingAs($this->admin('analyst'));
        $this->getJson('/api/v1/admin/dashboard?company='.$company->id)->assertOk()
            ->assertJsonPath('data.metrics.users', 2)
            ->assertJsonPath('data.occupations', [['label' => 'Engineering', 'value' => 2]])
            ->assertJsonPath('data.countries', [['label' => 'LT', 'value' => 2]])
            ->assertJsonPath('data.cities', [['label' => 'Vilnius', 'value' => 2]])
            ->assertJsonPath('data.languages', [['label' => 'lt', 'value' => 1]])
            ->assertJsonPath('data.registrations.year', 1)
            ->assertJsonPath('data.registration_trend.5.value', 1);
    }

    public function test_analytics_duration_uses_first_each_hire_and_counts_the_configured_openings(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00'));
        $owner = $this->employer();
        $company = Company::query()->whereBelongsTo($owner, 'user')->sole();
        $job = JobListing::factory()->for($company)->create(['published_at' => '2026-10-30 00:00:00']);
        $job->recruitmentDetail()->create(['company_id' => $company->id, 'openings' => 2]);
        $first = Application::factory()->for($job, 'job')->create(['created_at' => '2026-11-01 00:00:00', 'status' => ApplicationStatus::Hired]);
        $second = Application::factory()->for($job, 'job')->create(['created_at' => '2026-11-02 00:00:00', 'status' => ApplicationStatus::Hired]);
        $addTransition = fn (Application $application, ApplicationStatus $status, string $date) => $application->stageTransitions()->create([
            'company_id' => $company->id, 'actor_id' => $owner->id, 'public_status' => $status,
            'from_stage' => 'reviewing', 'to_stage' => $status->value, 'created_at' => $date,
        ]);
        $addTransition($first, ApplicationStatus::Viewed, '2026-11-01 01:00:00');
        $addTransition($first, ApplicationStatus::Hired, '2026-11-03 00:00:00');
        $addTransition($first, ApplicationStatus::Hired, '2026-11-12 00:00:00');
        $addTransition($second, ApplicationStatus::Hired, '2026-11-07 00:00:00');

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/employer/analytics')->assertOk()
            ->assertJsonPath('data.metrics.time_to_hire_days', 3.5)
            ->assertJsonPath('data.metrics.time_to_fill_days', 8)
            ->assertJsonPath('data.metrics.response_hours', 60.5)
            ->assertJsonPath('data.trend.0.applications', 2)
            ->assertJsonPath('data.recruiter_activity.0.changes', 4);
        $this->getJson('/api/v1/employer/dashboard')->assertOk()
            ->assertJsonPath('data.insights.trend.4.hires', 2)
            ->assertJsonPath('data.insights.trend.5.hires', 0);

        Application::factory()->for($job, 'job')->create(['status' => ApplicationStatus::Pending]);
        $this->getJson('/api/v1/employer/analytics')->assertOk()
            ->assertJsonPath('data.metrics.application_response_rate', 66.7);
    }

    public function test_system_health_rolls_requests_up_by_hour_and_combines_route_buckets(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 21:00:00'));
        $route = 'GET api/v1/public/languages';
        ApiRequestMetric::query()->create([
            'hour' => now()->subHour(), 'route' => $route, 'status' => 500, 'requests' => 3,
            'duration_ms' => 150, 'sql_ms' => 30, 'slow_queries' => 1,
        ]);
        $this->getJson('/api/v1/public/languages')->assertOk();
        $this->getJson('/api/v1/public/languages')->assertOk();

        self::assertSame(2, ApiRequestMetric::query()->where('route', $route)->count());
        self::assertSame(2, ApiRequestMetric::query()->where('route', $route)->where('status', 200)->value('requests'));

        Sanctum::actingAs($this->admin('technical'));
        $this->getJson('/api/v1/admin/monitoring')->assertOk()
            ->assertJsonPath('data.database.status', 'ok')
            ->assertJsonPath('data.api.requests', 5)
            ->assertJsonPath('data.api.error_requests', 3)
            ->assertJsonPath('data.api.slow_queries', 1)
            ->assertJsonPath('data.api.routes', [['route' => $route, 'requests' => 5]]);
    }
}
