<?php

namespace Tests\Feature\HttpValidation\Leaf112;

use App\Models\Notifications\CandidateActivityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PeopleRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_lists_reject_malformed_pages_and_use_the_validated_page(): void
    {
        Sanctum::actingAs($this->seeker());

        foreach (['jobs', 'recommendations', 'favorites', 'saved-searches', 'profile/entries', 'privacy/requests'] as $path) {
            $endpoint = '/api/v1/candidate/'.$path;
            $this->getJson($endpoint.'?page=-1')->assertUnprocessable()->assertJsonValidationErrors('page');
            $this->getJson($endpoint.'?page[]=2')->assertUnprocessable()->assertJsonValidationErrors('page');
            $this->getJson($endpoint.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        }
    }

    public function test_versioned_candidate_search_rejects_malformed_skill_filters_without_broadening_results(): void
    {
        Sanctum::actingAs($this->employer());

        $endpoint = '/api/v1/employer/candidate-search';
        $this->getJson($endpoint.'?skills=garbage')->assertUnprocessable()->assertJsonValidationErrors('skills.0');
        $this->getJson($endpoint.'?skills[]=0')->assertUnprocessable()->assertJsonValidationErrors('skills.0');
        $this->getJson($endpoint.'?page=broken')->assertUnprocessable()->assertJsonValidationErrors('page');

        $this->getJson('/api/candidates?skills=garbage')->assertOk();
    }

    public function test_admin_catalog_rejects_unsupported_sort_and_status_instead_of_returning_default_results(): void
    {
        Sanctum::actingAs($this->admin());

        foreach (['users', 'candidates'] as $path) {
            $endpoint = '/api/v1/admin/'.$path;
            $this->getJson($endpoint.'?status=unknown&sort=title')
                ->assertUnprocessable()->assertJsonValidationErrors(['status', 'sort']);
            $this->getJson($endpoint.'?sort=name&direction=asc&page=2&per_page=1')
                ->assertOk()->assertJsonPath('meta.current_page', 2)->assertJsonPath('meta.per_page', 1);
        }
    }

    public function test_profile_entry_json_requires_an_object_with_a_field_error_for_the_upload_form(): void
    {
        Sanctum::actingAs($this->seeker());

        $this->postJson('/api/v1/candidate/profile/entries', ['type' => 'work', 'data_json' => '[1]'])
            ->assertUnprocessable()->assertJsonValidationErrors('data_json');
    }

    public function test_preference_options_use_one_grouped_catalog_lookup(): void
    {
        Sanctum::actingAs($this->seeker());

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->patchJson('/api/v1/candidate/preferences', [
                'preferred_work_modes' => ['unknown-a', 'unknown-b', 'unknown-c'],
            ])->assertUnprocessable()->assertJsonValidationErrors(['preferred_work_modes.0', 'preferred_work_modes.1', 'preferred_work_modes.2']);
            $lookups = array_filter(DB::getQueryLog(), fn (array $statement): bool => str_contains($statement['query'], '"reference_entries"'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(1, $lookups);
    }

    public function test_resume_preview_parameter_is_validated_without_changing_content_disposition(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $version = $this->postJson('/api/v1/candidate/resumes', [
            'title' => 'CV', 'language' => 'en', 'template' => 'classic',
            'content' => ['name' => 'Test Candidate'],
        ])->assertCreated()->json('data.versions.0');

        $download = $version['download_url'];
        $this->getJson($download.'?preview[]=true')->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->getJson($download.'?preview=not-a-boolean')->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->get($download.'?preview=true')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $this->get($download.'?preview=0')->assertDownload();
    }

    public function test_resume_grant_rejects_an_invalid_preview_before_recording_access(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($owner);

        $resume = $this->postJson('/api/v1/candidate/resumes', [
            'title' => 'CV', 'language' => 'en', 'template' => 'classic', 'visibility' => 'discoverable',
            'content' => ['name' => 'Test Candidate'],
        ])->assertCreated()->json('data');
        $version = $resume['versions'][0]['id'];
        $grant = $this->postJson('/api/v1/candidate/resumes/'.$resume['id'].'/grants', [
            'company_id' => $employer->company->id, 'version_id' => $version,
        ])->assertCreated()->json('data.id');
        $endpoint = "/api/v1/employer/resume-grants/{$grant}/download";

        Sanctum::actingAs($this->employer());
        $this->get($endpoint.'?preview=1')->assertNotFound();

        Sanctum::actingAs($employer);
        $this->getJson($endpoint.'?preview[]=true')->assertUnprocessable()->assertJsonValidationErrors('preview');
        $this->assertDatabaseCount(CandidateActivityEvent::class, 0);
        $this->get($endpoint.'?preview=1')->assertOk()->assertHeader('Content-Type', 'text/html; charset=UTF-8');
        $this->assertDatabaseHas(CandidateActivityEvent::class, [
            'actor_id' => $employer->id, 'subject_id' => $version, 'kind' => 'resume_view',
        ]);
        $this->get($endpoint)->assertDownload();

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/candidate/statistics')->assertOk()
            ->assertJsonPath('data.resume_views', 1)->assertJsonPath('data.resume_downloads', 1);
        $this->getJson('/api/v1/candidate/dashboard')->assertOk()
            ->assertJsonPath('data.stats.resume_views', 1)->assertJsonPath('data.stats.resume_downloads', 1);
    }
}
