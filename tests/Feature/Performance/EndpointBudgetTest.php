<?php

namespace Tests\Feature\Performance;

use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Queries\Applications\CandidateApplications;
use App\Queries\Candidates\CandidateDirectory;
use App\Services\Localization\ManagedLanguage;
use App\Support\SystemHealth\SqliteQueryPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EndpointBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_employer_inbox_query_count_does_not_scale_with_threads(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $addThreads = function (int $count) use ($employer, $job): void {
            User::factory()->count($count)->create(['role' => 'seeker'])->each(function (User $candidate) use ($employer, $job): void {
                $thread = Conversation::create([
                    'employer_id' => $employer->id, 'seeker_id' => $candidate->id, 'job_listing_id' => $job->id,
                    'company_id' => $employer->company->id, 'company_bound' => true,
                ]);
                $thread->messages()->create(['sender_id' => $candidate->id, 'content' => 'A question about the vacancy']);
            });
        };
        $addThreads(1);
        Sanctum::actingAs($employer);
        $baseline = $this->queryCount(fn () => $this->getJson('/api/v1/employer/messages')->assertOk()->assertJsonCount(1));
        $addThreads(24);
        $this->assertLessThanOrEqual($baseline + 2, $this->queryCount(
            fn () => $this->getJson('/api/v1/employer/messages')->assertOk()->assertJsonCount(25),
        ));
    }

    public function test_candidate_search_uses_indexed_privacy_and_skill_lookups(): void
    {
        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $skill = Skill::create(['name' => 'Candidate search fixture']);
        $this->seeker()->skills()->attach($skill);
        $filters = ['skills' => [$skill->id]];
        $uri = '/api/v1/employer/candidate-search?'.http_build_query($filters);
        $queries = $this->queries(fn () => $this->getJson($uri)->assertOk());
        $query = app(CandidateDirectory::class)->filtered($employer->company, $filters, [])->forPage(1, 15);

        $this->assertContains($query->toSql(), array_column($queries, 'query'));
        $indexes = array_column(SqliteQueryPlan::inspect($query)['indexes'], 'index');
        $this->assertNotEmpty(array_intersect(['skill_user_candidate_skill', 'skill_user_skill_candidate'], $indexes));
        $this->assertContains('applications_candidate_job', $indexes);
    }

    public function test_matching_preference_evidence_does_not_add_queries_per_candidate(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create([
            'matching_requirements' => ['work_format' => 'remote'],
        ]);
        JobFormDetails::create(['job_id' => $job->id, 'data' => ['work_format' => 'remote']]);
        $addCandidates = function (int $count): void {
            User::factory()->count($count)->create(['role' => 'seeker'])->each(fn (User $candidate) => Profile::query()->create([
                'user_id' => $candidate->id, 'data' => ['job_preferences' => ['preferred_work_modes' => ['remote']]],
            ]));
        };
        $url = "/api/v1/employer/jobs/{$job->id}/matches";
        $addCandidates(1);
        Sanctum::actingAs($employer);
        app(ManagedLanguage::class)->clearFallbackCache();
        $this->getJson($url)->assertOk();
        $baseline = $this->queryCount(fn () => $this->getJson($url)->assertOk()->assertJsonCount(1, 'candidates.data'));
        $addCandidates(14);

        $this->assertSame($baseline, $this->queryCount(fn () => $this->getJson($url)->assertOk()->assertJsonCount(15, 'candidates.data')));
    }

    public function test_application_lookup_without_a_result_skips_document_and_conversation_queries(): void
    {
        Sanctum::actingAs($this->seeker());
        $job = JobListing::factory()->create();

        $queries = $this->queries(fn () => $this->getJson("/api/v1/candidate/applications?job_id={$job->id}")
            ->assertOk()->assertJsonCount(0, 'data'));

        foreach (array_column($queries, 'query') as $query) {
            $this->assertStringNotContainsString('"conversations"', $query);
            $this->assertStringNotContainsString('"resume_versions"', $query);
        }
    }

    public function test_candidate_application_history_reads_newest_first_without_sorting_the_whole_history(): void
    {
        $candidate = $this->seeker();
        Application::factory()->for($candidate)->create();
        Sanctum::actingAs($candidate);
        $queries = $this->queries(fn () => $this->getJson('/api/v1/candidate/applications')->assertOk());
        $query = app(CandidateApplications::class)->timeline($candidate)->forPage(1, 20);
        $this->assertContains($query->toSql(), array_column($queries, 'query'));
        $plan = SqliteQueryPlan::inspect($query);
        $this->assertContains('applications_candidate_created_id', array_column($plan['indexes'], 'index'));
        $this->assertFalse($plan['temporary_sort']);
    }

    private function queryCount(callable $request): int
    {
        return count($this->queries($request));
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
