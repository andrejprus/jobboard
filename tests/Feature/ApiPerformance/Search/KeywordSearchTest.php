<?php

namespace Tests\Feature\ApiPerformance\Search;

use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class KeywordSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_search_finds_titles_synonyms_transliteration_and_current_skills(): void
    {
        $software = JobListing::factory()->create(['title' => 'Software Engineer', 'description' => 'Build useful services.']);
        $developer = JobListing::factory()->create(['title' => 'Разработчик платформы', 'description' => 'Внутренние инструменты.']);
        $database = JobListing::factory()->create(['title' => 'Database Specialist', 'description' => 'Support the product.']);
        $skill = Skill::factory()->create(['name' => 'Elasticsearch']);
        $database->skills()->attach($skill);

        $this->assertEqualsCanonicalizing([$software->id, $developer->id], $this->jobIds('programmer'));
        $this->assertContains($developer->id, $this->jobIds('razrabotchik'));
        $this->assertSame([$database->id], $this->jobIds('Elasticsearch'));

        $skill->update(['name' => 'Search Infrastructure']);
        $this->assertSame([], $this->jobIds('Elasticsearch'));
        $this->assertSame([$database->id], $this->jobIds('Search Infrastructure'));

        Sanctum::actingAs($this->seeker());
        $response = $this->getJson('/api/v1/candidate/jobs?search=programmer')->assertOk();
        $this->assertEqualsCanonicalizing([$software->id, $developer->id], array_column($response->json('data'), 'id'));
    }

    public function test_public_search_keeps_literal_substrings_and_updates_the_index_on_writes(): void
    {
        $job = JobListing::factory()->create(['title' => 'Media Role', 'description' => 'A 100% remote "Video" role.']);
        JobListing::factory()->create(['title' => 'Onsite Role', 'description' => 'A 100X remote Video role.']);
        $short = JobListing::factory()->create(['title' => 'C Developer', 'description' => 'C expertise and an R background.']);

        $this->assertSame([$job->id], $this->jobIds('100%'));
        $this->assertSame([$job->id], $this->jobIds('"Video"'));
        $this->assertContains($short->id, $this->jobIds('C'));

        $job->update(['description' => 'Anywhere.']);
        $this->assertSame([], $this->jobIds('100%'));
        $this->assertSame([$job->id], $this->jobIds('Anywhere'));

        $job->forceFill(['moderation_status' => 'hidden'])->save();
        $this->assertSame([], $this->jobIds('Anywhere'));
        if (Schema::hasTable('job_listing_search')) {
            $this->assertSame([], $this->indexIds('Anywhere'));
        }

        $job->forceFill(['moderation_status' => 'approved'])->save();
        $this->assertSame([$job->id], $this->jobIds('Anywhere'));

        $job->update(['expires_at' => now()->subMinute()]);
        $this->assertSame([], $this->jobIds('Anywhere'));
        $job->update(['expires_at' => now()->addHour()]);
        $this->assertSame([$job->id], $this->jobIds('Anywhere'));

        $job->delete();
        $this->assertSame([], $this->jobIds('Anywhere'));
        if (Schema::hasTable('job_listing_search')) {
            $this->assertSame([], $this->indexIds('Anywhere'));
        }
    }

    public function test_candidate_boolean_search_expands_professional_titles_without_exposing_hidden_profiles(): void
    {
        $developer = $this->seeker(['name' => 'Candidate One']);
        $manual = $this->seeker(['name' => 'Candidate Two']);
        $hidden = $this->seeker(['name' => 'Candidate Three']);
        Profile::query()->create(['user_id' => $developer->id, 'data' => ['additional_professions' => ['Software Engineer']]]);
        Profile::query()->create(['user_id' => $manual->id, 'data' => ['headline' => 'Разработчик ручных решений Manual']]);
        Profile::query()->create(['user_id' => $hidden->id, 'data' => ['headline' => 'Software Engineer']]);
        $hidden->settings()->create(['data' => ['profile_audience' => 'private']]);

        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $query = http_build_query(['search' => 'programmer NOT manual']);
        $this->getJson('/api/v1/employer/candidate-search?'.$query)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $developer->id);

        $developer->settings()->create(['data' => ['hidden_company_ids' => [$employer->company->id]]]);
        $this->getJson('/api/v1/employer/candidate-search?'.$query)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_job_search_uses_the_virtual_table_plan_where_supported(): void
    {
        if (! Schema::hasTable('job_listing_search')) {
            $this->markTestSkipped('SQLite FTS5 trigram support is unavailable.');
        }

        $job = JobListing::factory()->create(['title' => 'Greenhouse automation']);
        DB::enableQueryLog();
        try {
            $this->assertSame([$job->id], $this->jobIds('enhouse'));
            $statement = collect(DB::getQueryLog())->first(fn (array $query) => str_contains($query['query'], 'job_listing_search MATCH'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertNotNull($statement);
        $plan = DB::select('EXPLAIN QUERY PLAN '.$statement['query'], $statement['bindings']);
        $plan = implode("\n", array_column($plan, 'detail'));
        $this->assertStringContainsString('job_listing_search VIRTUAL TABLE INDEX', $plan);
        $this->assertStringContainsString('SEARCH job_skill USING COVERING INDEX job_skill_skill_listing', $plan);
    }

    public function test_candidate_keyword_search_uses_the_reverse_skill_index(): void
    {
        Sanctum::actingAs($this->employer());
        DB::enableQueryLog();
        try {
            $this->getJson('/api/v1/employer/candidate-search?search=Laravel')->assertOk();
            $statement = collect(DB::getQueryLog())->first(fn (array $query) => str_contains($query['query'], '"skill_user"')
                && str_starts_with($query['query'], 'select count'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertNotNull($statement);
        $plan = DB::select('EXPLAIN QUERY PLAN '.$statement['query'], $statement['bindings']);
        $this->assertStringContainsString('SEARCH skill_user USING COVERING INDEX skill_user_skill_candidate', implode("\n", array_column($plan, 'detail')));
    }

    public function test_search_remains_functional_when_the_fts_migration_cannot_add_an_index(): void
    {
        $migration = require database_path('migrations/2026_12_24_000100_add_search_index.php');
        $migration->down();
        $job = JobListing::factory()->create(['title' => 'Фронтенд разработчик']);

        $this->assertFalse(Schema::hasTable('job_listing_search'));
        $this->assertSame([$job->id], $this->jobIds('frontend developer'));
    }

    private function jobIds(string $search): array
    {
        $response = $this->getJson('/api/v1/public/jobs?'.http_build_query(['search' => $search]))->assertOk();

        return array_column($response->json('data'), 'id');
    }

    private function indexIds(string $term): array
    {
        return DB::table('job_listing_search')->whereRaw('job_listing_search MATCH ?', [$term])->pluck('rowid')->all();
    }
}
