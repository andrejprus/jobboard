<?php

namespace Tests\Feature\ApiPerformance;

use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\CandidatePrivacyRequest;
use App\Queries\Jobs\JobDiscovery;
use App\Queries\Resumes\CandidateResumes;
use App\Services\CompanyTeams\CompanyAccess;
use App\Support\SystemHealth\SqliteQueryPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class BatchedQueriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_permissions_do_not_load_membership_per_company_or_ability(): void
    {
        $actor = $this->employer();
        $owner = $this->employer();
        CompanyMember::create([
            'company_id' => $owner->company->id, 'user_id' => $actor->id, 'role' => 'recruiter', 'active' => true,
            'joined_at' => now(), 'permissions' => [CompanyAccess::COMPANY_MANAGE, CompanyAccess::SCORECARDS_WRITE],
        ]);
        Sanctum::actingAs($actor);
        $this->getJson('/api/v1/employer/companies')->assertOk();
        $baseline = $this->queries(fn () => $this->getJson('/api/v1/employer/companies')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('default_company_id', $actor->company->id));
        for ($i = 0; $i < 5; $i++) {
            CompanyMember::create([
                'company_id' => $this->employer()->company->id, 'user_id' => $actor->id,
                'role' => 'hr_manager', 'active' => true, 'joined_at' => now(), 'permissions' => [],
            ]);
        }

        $expanded = $this->queries(fn () => $this->getJson('/api/v1/employer/companies')
            ->assertOk()->assertJsonCount(7, 'data'));
        $this->assertSame(count($baseline), count($expanded));
        $teamQueries = array_filter($expanded, fn (array $statement) => str_starts_with($statement['query'], 'select * from "company_members"'));
        $this->assertSame([], array_values($teamQueries));
    }

    public function test_job_scope_in_the_company_permission_subquery_matches_existing_access(): void
    {
        // Verify read-side isolation even against a database from before the write constraints.
        $migration = require database_path('migrations/2026_12_24_000700_guard_company_relations.php');
        $migration->down();

        $recruiter = $this->employerWithoutCompany();
        $employer = $this->employer();
        $another = $this->employer();
        $allowed = JobListing::factory()->for($employer->company)->create();
        $unassigned = JobListing::factory()->for($employer->company)->create();
        $foreign = JobListing::factory()->for($another->company)->create();
        $member = CompanyMember::create([
            'company_id' => $employer->company->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'active' => true, 'joined_at' => now(), 'permissions' => [],
        ]);
        $member->jobs()->attach([$allowed->id, $foreign->id]);

        $ids = JobListing::query()->whereIn((new JobListing)->qualifyColumn('company_id'),
            CompanyAccess::permittedCompanyIds($recruiter, CompanyAccess::JOBS_VIEW, 'job_listings.id'))
            ->pluck('id')->all();
        $this->assertSame([$allowed->id], $ids);
        $this->assertNotContains($unassigned->id, $ids);
        $this->assertSame([], CompanyAccess::permittedCompanyIds($recruiter, CompanyAccess::JOBS_VIEW)->pluck('id')->all());
        $this->assertSame([$employer->company->id], CompanyAccess::permittedCompanyIds($recruiter, CompanyAccess::CANDIDATES_SEARCH)->pluck('id')->all());
    }

    public function test_saved_search_geography_queries_do_not_scale_with_filters(): void
    {
        $actor = $this->seeker();
        $region = $this->geographicRegion('LT', 'LT-batch', 'Batch region');
        $city = $this->geographicCity($region, 'Batch city');
        $filters = ['country_code' => 'lt', 'region_id' => $region->id, 'city_id' => $city->id];
        $saved = ['title' => 'Location fixture', 'user_id' => $actor->id, 'filters' => $filters];
        SavedSearch::create($saved);
        JobListing::factory()->create(['country' => 'LT', 'city' => $city->name]);

        $baseline = $this->queries(fn () => $this->assertSame(1, JobDiscovery::savedMatches($actor)->count()));
        for ($i = 0; $i < 9; $i++) {
            SavedSearch::create($saved);
        }
        $expanded = $this->queries(fn () => $this->assertSame(1, JobDiscovery::savedMatches($actor)->count()));
        $this->assertSame(count($baseline), count($expanded));

        $this->geographicCity($this->geographicRegion('LT', 'LT-other-batch', 'Other batch region'), $city->name);
        $this->assertSame(0, JobDiscovery::savedMatches($actor)->count());
    }

    public function test_account_export_reads_application_history_in_id_batches(): void
    {
        $actor = $this->seeker();
        $employer = $this->employer();
        $jobs = JobListing::factory()->for($employer->company)->for(Category::factory()->create())
            ->for(JobType::factory()->create())->count(205)->create();
        foreach ($jobs as $job) {
            Application::factory()->for($actor, 'user')->for($job, 'job')->create();
        }
        Sanctum::actingAs($actor);
        $url = '/api/v1/candidate/privacy/requests';
        $id = $this->postJson($url, ['kind' => 'export'])->assertCreated()->json('data.id');
        CandidatePrivacyRequest::query()->where('id', $id)->update(['status' => 'approved']);

        $initial = $this->queries(function () use ($url, $id, &$export): void {
            $export = $this->get("$url/$id/export")->assertDownload('jobboard-account.json');
        });
        $applications = fn (array $queries) => array_values(array_filter(
            $queries, fn (array $query) => str_starts_with($query['query'], 'select * from "applications"'),
        ));
        $this->assertSame([], $applications($initial));

        $streamed = $this->queries(function () use ($export): void {
            $payload = json_decode($export->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount(205, $payload['applications']);
            $this->assertTrue(array_is_list($payload['applications']));
            $this->assertEquals($payload['applications'][0]['id'] + 204, $payload['applications'][204]['id']);
        });
        $reads = $applications($streamed);
        $this->assertCount(2, $reads);
        foreach ($reads as $query) {
            $this->assertStringContainsString('limit 200', $query['query']);
        }
    }

    public function test_resume_library_bounds_results_and_keeps_owner_timeline_indexed(): void
    {
        $actor = $this->seeker();
        $now = now();
        Resume::query()->insert(array_map(fn (int $number) => [
            'user_id' => $actor->id, 'title' => 'Resume '.$number, 'language' => 'en',
            'visibility' => 'private', 'is_primary' => $number === 1,
            'created_at' => $now, 'updated_at' => $now,
        ], range(1, 23)));
        Sanctum::actingAs($actor);
        $url = '/api/v1/candidate/resumes';
        $queries = $this->queries(fn () => $this->getJson($url)->assertOk()
            ->assertJsonCount(20, 'data')->assertJsonPath('data.0.title', 'Resume 1')->assertJsonPath('meta.total', 23));
        $this->getJson("$url?page=2")->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('data.0.title', 'Resume 4');
        $this->getJson("$url?page=0")->assertUnprocessable()->assertJsonValidationErrors('page');

        $query = app(CandidateResumes::class)->timeline($actor)->forPage(1, 20);
        $this->assertContains($query->toSql(), array_column($queries, 'query'));
        $plan = SqliteQueryPlan::inspect($query);
        $this->assertContains('candidate_resumes_owner_timeline', array_column($plan['indexes'], 'index'));
        $this->assertFalse($plan['temporary_sort']);
    }

    public function test_legacy_application_page_preserves_the_unwrapped_list_and_link(): void
    {
        $actor = $this->seeker();
        Application::factory()->for($actor, 'user')->count(3)->create();
        Sanctum::actingAs($actor);
        $url = '/api/seeker/applications';

        $first = $this->getJson("$url?per_page=2")->assertOk()->assertJsonCount(2)->assertHeader('Link');
        $this->getJson("$url?per_page=2&page=2")->assertOk()->assertJsonCount(1)
            ->assertJsonMissing(['id' => $first->json('0.id')])->assertHeaderMissing('Link');
        $this->getJson("$url?per_page=51")->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    private function queries(callable $request): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $request();

            return DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
