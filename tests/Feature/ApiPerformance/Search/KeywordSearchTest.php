<?php

namespace Tests\Feature\ApiPerformance\Search;

use App\Models\CandidateProfiles\Profile;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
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

    public function test_public_search_keeps_literal_substrings_and_tracks_current_visibility(): void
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

        $job->forceFill(['moderation_status' => 'approved'])->save();
        $this->assertSame([$job->id], $this->jobIds('Anywhere'));

        $job->update(['expires_at' => now()->subMinute()]);
        $this->assertSame([], $this->jobIds('Anywhere'));
        $job->update(['expires_at' => now()->addHour()]);
        $this->assertSame([$job->id], $this->jobIds('Anywhere'));

        $job->delete();
        $this->assertSame([], $this->jobIds('Anywhere'));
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

    public function test_public_keyword_search_uses_bounded_related_queries(): void
    {
        $job = JobListing::factory()->create(['title' => 'Greenhouse automation']);
        JobListing::factory()->count(40)->create();
        DB::enableQueryLog();
        try {
            $this->assertSame([$job->id], $this->jobIds('enhouse'));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertLessThan(17, count($queries));
        $this->assertFalse(collect($queries)->contains(fn (array $query) => str_contains($query['query'], 'job_listing_search')));
    }

    public function test_candidate_keyword_search_uses_skill_relationship_and_keeps_indexes(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker(['name' => 'Candidate with a matching skill']);
        $skill = Skill::factory()->create(['name' => 'Laravel']);
        $candidate->skills()->attach($skill);

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/candidate-search?search=Laravel')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id);

        $relation = (new User)->skills();
        $this->assertContains([$relation->getRelatedPivotKeyName(), $relation->getForeignPivotKeyName()],
            array_column(Schema::getIndexes($relation->getTable()), 'columns'));
    }

    private function jobIds(string $search): array
    {
        $response = $this->getJson('/api/v1/public/jobs?'.http_build_query(['search' => $search]))->assertOk();

        return array_column($response->json('data'), 'id');
    }
}
