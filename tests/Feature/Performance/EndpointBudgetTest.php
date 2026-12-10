<?php

namespace Tests\Feature\Performance;

use App\Models\Applications\Application;
use App\Models\CandidateProfiles\Profile;
use App\Models\Messaging\Conversation;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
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
        Sanctum::actingAs($this->employer());
        $skill = Skill::create(['name' => 'Candidate search fixture']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->getJson('/api/v1/employer/candidate-search?'.http_build_query(['skills' => [$skill->id]]))->assertOk();
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $count = collect($queries)->first(fn (array $statement) => str_contains($statement['query'], 'candidate_profile_reviews')
            && str_contains($statement['query'], 'skill_user') && str_starts_with($statement['query'], 'select count'));
        $this->assertNotNull($count);
        $plan = implode("\n", array_column(DB::select('EXPLAIN QUERY PLAN '.$count['query'], $count['bindings']), 'detail'));
        $this->assertMatchesRegularExpression('/SEARCH skill_user USING (?:COVERING )?INDEX skill_user_(?:candidate_skill|skill_candidate)/', $plan);
        $this->assertMatchesRegularExpression('/SEARCH applications USING (?:COVERING )?INDEX applications_candidate_job/', $plan);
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
        $history = collect($queries)->first(fn (array $statement) => str_contains($statement['query'], 'from "applications"')
            && str_contains($statement['query'], 'order by'));
        $this->assertNotNull($history);
        $plan = implode("\n", array_column(DB::select('EXPLAIN QUERY PLAN '.$history['query'], $history['bindings']), 'detail'));

        $this->assertStringContainsString('applications_candidate_created_id', $plan);
        $this->assertStringNotContainsString('TEMP B-TREE', $plan);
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
