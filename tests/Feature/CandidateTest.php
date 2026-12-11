<?php

namespace Tests\Feature;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CandidateTest extends TestCase
{
    use RefreshDatabase;

    /** @var Collection<string, Skill> */
    private Collection $skills;

    /** @var array<string, User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->skills = collect(['PHP', 'Laravel', 'WordPress', 'Vue', 'React', 'Tailwind CSS', 'Tailwind', 'CSS'])
            ->mapWithKeys(fn (string $name) => [$name => Skill::factory()->create(['name' => $name])]);

        $this->person('alice', 'Alice Adams', ['PHP', 'Laravel']);
        $this->person('bob', 'Bob Brown', ['PHP', 'WordPress']);
        $this->person('carol', 'Carol Clark', ['Vue']);
        $this->person('dan', 'Dan Davis', ['React']);
        $this->person('erin', 'Erin Evans', ['Tailwind CSS']);
        $this->person('frank', 'Frank Fox', ['Tailwind', 'CSS']);
        $this->person('gina', 'Gina 100% Green', []);
        $this->person('hank', 'Hank 100 Hill', []);
    }

    private function person(string $key, string $name, array $skills): void
    {
        $user = $this->seeker(['name' => $name, 'email' => "{$key}@example.com"]);
        $user->skills()->attach($this->skills->only($skills)->pluck('id'));
        $this->people[$key] = $user;
    }

    /**
     * @return list<string> the keys of the people returned by the search, sorted
     */
    private function search(string $query): array
    {
        $ids = collect($this->getJson('/api/candidates?'.http_build_query(['search' => $query]))->assertOk()->json('data'))->pluck('id');

        return collect($this->people)->filter(fn (User $u) => $ids->contains($u->id))->keys()->sort()->values()->all();
    }

    public function test_index_lists_seekers_with_their_skills_only(): void
    {
        $employer = $this->employer();
        $employer->skills()->attach($this->skills['PHP']);
        Sanctum::actingAs($employer);

        $response = $this->getJson('/api/candidates')->assertOk();

        $response->assertJsonPath('total', 8)
            ->assertJsonPath('per_page', 15)
            ->assertJsonPath('data.0.name', 'Alice Adams')
            ->assertJsonPath('data.0.skills.0.name', 'PHP');
        $this->assertNotContains($employer->id, collect($response->json('data'))->pluck('id'));
        $this->assertSame(['seeker'], collect($response->json('data'))->pluck('role')->unique()->values()->all());
    }

    public function test_regression_candidate_search_supports_boolean_queries(): void
    {
        Sanctum::actingAs($this->employer());

        $this->assertSame(['alice'], $this->search('PHP AND Laravel'));
        $this->assertSame(['carol', 'dan'], $this->search('Vue OR React'));
        $this->assertSame(['alice'], $this->search('PHP NOT WordPress'));
        $this->assertSame(['alice'], $this->search('PHP -WordPress'));
        $this->assertSame(['erin'], $this->search('"Tailwind CSS"'));
        $this->assertSame(['erin', 'frank'], $this->search('Tailwind CSS'));
        $this->assertSame(['alice', 'bob'], $this->search('php'));
    }

    public function test_search_matches_name_opted_in_email_and_skill_names(): void
    {
        Sanctum::actingAs($this->employer());

        $this->assertSame(['bob'], $this->search('Brown'));
        $this->assertSame([], $this->search('carol@example'));
        $this->people['carol']->settings()->create(['data' => ['show_contact_to_employers' => true]]);
        $this->assertSame(['carol'], $this->search('carol@example'));
        $this->assertSame(['dan'], $this->search('react'));
        $this->assertSame(['alice', 'dan'], $this->search('Alice OR React'));
        $this->assertSame(['bob'], $this->search('PHP -Laravel'));
    }

    public function test_employer_can_filter_canonical_career_codes_and_legacy_labels_with_the_same_catalog_choice(): void
    {
        foreach (['professions' => ['aero_engineer', 'Aerospace engineer'],
            'experience_levels' => ['advanced', 'Advanced'],
            'education_levels' => ['masters', 'Master’s degree'],
            'languages' => ['sv', 'Swedish']] as $kind => [$code, $label]) {
            ReferenceEntry::query()->insertOrIgnore(['kind' => $kind, 'code' => $code, 'name' => $label, 'active' => true]);
        }
        $alice = $this->people['alice'];
        $bob = $this->people['bob'];
        $carol = $this->people['carol'];
        $alice->careerProfile()->create(['data' => ['additional_profession_codes' => ['aero_engineer'], 'experience_level_code' => 'advanced']]);
        $bob->careerProfile()->create(['data' => ['profession' => 'Aerospace engineer', 'qualification' => 'Advanced']]);
        $carol->careerProfile()->create(['data' => ['profession_code' => 'different', 'profession' => 'Aerospace engineer', 'qualification' => 'Advanced']]);
        $alice->careerEntries()->create(['type' => 'language', 'data' => ['language_code' => 'sv']]);
        $alice->careerEntries()->create(['type' => 'education', 'data' => ['education_level_code' => 'masters']]);
        $bob->careerEntries()->create(['type' => 'language', 'data' => ['language' => 'Swedish']]);
        $bob->careerEntries()->create(['type' => 'education', 'data' => ['education_level' => 'masters']]);
        $carol->careerEntries()->create(['type' => 'language', 'data' => ['language_code' => 'sv']]);
        $carol->careerEntries()->create(['type' => 'education', 'data' => ['education_level_code' => 'masters']]);

        Sanctum::actingAs($this->employer());
        $url = '/api/v1/employer/candidate-search';
        $filters = ['profession_code' => 'aero_engineer', 'experience_level_code' => 'advanced', 'education_level_code' => 'masters', 'language_code' => 'sv'];
        $response = $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([$alice->id, $bob->id], collect($response->json('data'))->pluck('id')->all());

        $bob->settings()->create(['data' => ['profile_audience' => 'private']]);
        $this->getJson($url.'?'.http_build_query($filters))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alice->id);
        $this->getJson($url.'?language_code=unknown')->assertUnprocessable()->assertJsonValidationErrors('language_code');
        $this->getJson('/api/candidates?profession=Aerospace+engineer')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $carol->id);
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        Sanctum::actingAs($this->employer());

        $this->assertSame(['gina'], $this->search('100%'));
        $this->assertSame(['gina', 'hank'], $this->search('100'));
        $this->assertSame([], $this->search('_'));
    }

    public function test_search_rejects_non_string_queries(): void
    {
        Sanctum::actingAs($this->employer());

        $this->getJson('/api/candidates?search[]=php')->assertUnprocessable()->assertJsonValidationErrors(['search']);
        $this->getJson('/api/candidates?search=%20%20')->assertOk()->assertJsonPath('total', 8);
    }

    public function test_regression_skills_filter_accepts_arrays_and_comma_separated_ids_and_ranks_by_matches(): void
    {
        Sanctum::actingAs($this->employer());
        $php = $this->skills['PHP']->id;
        $laravel = $this->skills['Laravel']->id;

        $byArray = $this->getJson('/api/candidates?'.http_build_query(['skills' => [$php, $laravel]]))->assertOk();
        $byArray->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $this->people['alice']->id)
            ->assertJsonPath('data.0.skills_count', 2)
            ->assertJsonPath('data.1.id', $this->people['bob']->id)
            ->assertJsonPath('data.1.skills_count', 1);

        $this->getJson("/api/candidates?skills={$laravel},{$php}")
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $this->people['alice']->id);

        // Junk ids are ignored; only the valid one filters.
        $this->getJson("/api/candidates?skills=abc,{$laravel},-1,0,1.5")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $this->people['alice']->id);

        $this->getJson('/api/candidates?'.http_build_query(['skills' => ['x', ['nested'], (string) $laravel]]))
            ->assertOk()
            ->assertJsonPath('total', 1);

        // Nothing usable means no skills filter at all.
        $this->getJson('/api/candidates?skills=abc')
            ->assertOk()
            ->assertJsonPath('total', 8)
            ->assertJsonMissingPath('data.0.skills_count');
    }

    public function test_search_and_skills_combine(): void
    {
        Sanctum::actingAs($this->employer());

        $this->getJson('/api/candidates?'.http_build_query(['search' => 'Bob', 'skills' => [$this->skills['PHP']->id]]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $this->people['bob']->id);
    }

    public function test_regression_candidate_routes_require_an_employer_and_job_ownership(): void
    {
        $this->getJson('/api/candidates')->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/candidates')
            ->assertForbidden()
            ->assertExactJson(['message' => 'This action is only available to employers.']);

        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $this->getJson("/api/jobs/{$job->id}/matches")->assertForbidden();

        Sanctum::actingAs($this->employer());
        $this->getJson("/api/jobs/{$job->id}/matches")
            ->assertForbidden()
            ->assertExactJson(['message' => 'You can only match candidates for your own jobs.']);

        Sanctum::actingAs($this->employerWithoutCompany());
        $this->getJson("/api/jobs/{$job->id}/matches")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->getJson("/api/jobs/{$job->id}/matches")->assertOk();
    }

    public function test_regression_match_always_returns_the_job_and_a_paginator(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['title' => 'No skills yet']);
        Sanctum::actingAs($owner);

        $this->getJson("/api/jobs/{$job->id}/matches")
            ->assertOk()
            ->assertExactJsonStructure([
                'job' => ['id', 'title', 'slug'],
                'criteria' => ['listed_skills', 'basis'],
                'candidates' => ['current_page', 'data', 'first_page_url', 'from', 'last_page', 'last_page_url', 'links', 'next_page_url', 'path', 'per_page', 'prev_page_url', 'to', 'total'],
            ])
            ->assertJsonPath('job', ['id' => $job->id, 'title' => 'No skills yet', 'slug' => $job->slug])
            ->assertJsonPath('candidates.data', [])
            ->assertJsonPath('candidates.total', 0);
    }

    public function test_regression_match_orders_seekers_by_matched_skill_count(): void
    {
        $owner = $this->employer();
        $owner->skills()->attach($this->skills['PHP']); // employers never match
        $job = JobListing::factory()->for($owner->company)->create();
        $job->skills()->attach($this->skills->only(['PHP', 'Laravel', 'Vue'])->pluck('id'));
        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/jobs/{$job->id}/matches")->assertOk();

        $response->assertJsonPath('job.id', $job->id)
            ->assertJsonPath('candidates.total', 3)
            ->assertJsonPath('candidates.data.0.id', $this->people['alice']->id)
            ->assertJsonPath('candidates.data.0.skills_count', 2)
            ->assertJsonCount(2, 'candidates.data.0.skills')
            ->assertJsonPath('candidates.data.1.skills_count', 1)
            ->assertJsonPath('candidates.data.2.skills_count', 1);
        $this->assertEqualsCanonicalizing(
            [$this->people['bob']->id, $this->people['carol']->id],
            [$response->json('candidates.data.1.id'), $response->json('candidates.data.2.id')],
        );
    }

    public function test_match_returns_404_for_a_missing_job(): void
    {
        Sanctum::actingAs($this->employer());

        $this->getJson('/api/jobs/999/matches')->assertNotFound()->assertJsonStructure(['message']);
    }
}
