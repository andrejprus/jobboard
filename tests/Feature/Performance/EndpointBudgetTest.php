<?php

namespace Tests\Feature\Performance;

use App\Models\Conversation;
use App\Models\JobListing;
use App\Models\Skill;
use App\Models\User;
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
        $baseline = $this->inboxQueries(1);
        $addThreads(24);
        $this->assertLessThanOrEqual($baseline + 2, $this->inboxQueries(25));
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
        $this->assertMatchesRegularExpression('/SEARCH skill_user USING (?:COVERING )?INDEX skill_user_candidate_skill/', $plan);
        $this->assertMatchesRegularExpression('/SEARCH applications USING (?:COVERING )?INDEX applications_candidate_job/', $plan);
    }

    private function inboxQueries(int $count): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->getJson('/api/v1/employer/messages')->assertOk()->assertJsonCount($count);

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
