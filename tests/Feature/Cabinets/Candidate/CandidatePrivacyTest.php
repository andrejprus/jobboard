<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Enums\Resumes\ResumeTemplate;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidatePrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_fields_are_scoped_in_profiles_and_direct_file_routes(): void
    {
        $this->withoutVite();

        Storage::fake('local')->put('career-avatars/avatar.png', 'image fixture');
        $candidate = $this->seeker();
        $employer = $this->employer();
        $employer->company->forceFill(['verified_at' => now()])->save();
        $foreign = $this->employer();
        $candidate->careerProfile()->create(['data' => [
            'avatar_path' => 'career-avatars/avatar.png', 'avatar_mime' => 'image/png',
            'phone' => '+37060000000', 'contact_email' => 'portfolio-contact@example.test',
            'experience_years' => 12, 'job_preferences' => ['job_search_status' => 'active_search'],
        ]]);
        $candidate->careerEntries()->create(['type' => 'education', 'data' => ['institution' => 'Private Academy']]);
        $candidate->careerEntries()->create(['type' => 'work', 'data' => ['company' => 'Hidden Workplace']]);
        $asset = '67088fb2-3f36-4f34-8a71-23d3242ec4a9';
        Storage::disk('local')->put('career-portfolio/item.png', 'portfolio fixture');
        $portfolio = $candidate->careerEntries()->create(['type' => 'portfolio', 'data' => [
            'title' => 'Portfolio project', 'visibility' => 'public',
            'attachment_files' => [['id' => $asset, 'path' => 'career-portfolio/item.png', 'kind' => 'image', 'mime' => 'image/png', 'name' => 'project.png']],
        ]]);

        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', [
            'profile_audience' => 'public',
            'field_visibility' => [
                'avatar' => 'verified_employers', 'phone' => 'applications_only', 'email' => 'public',
                'work_history' => 'private', 'education' => 'private', 'portfolio' => 'private',
                'job_search_status' => 'verified_employers',
            ],
            'hidden_company_ids' => [$foreign->company->id],
            'marketing_opt_in' => true,
        ])->assertOk()->assertJsonPath('data.field_visibility.avatar', 'verified_employers')
            ->assertJsonPath('data.marketing_opt_in', true);
        $this->assertDatabaseHas(User::class, ['id' => $candidate->id, 'marketing_opt_in' => true]);
        $this->patchJson('/api/v1/candidate/privacy', ['field_visibility' => ['avatar' => 'everyone']])
            ->assertUnprocessable()->assertJsonValidationErrors('field_visibility.avatar');
        $this->patchJson('/api/v1/candidate/privacy', ['marketing_opt_in' => false])
            ->assertOk()->assertJsonPath('data.marketing_opt_in', false)->assertJsonPath('data.field_visibility.avatar', 'verified_employers');

        $public = "/api/v1/public/candidates/{$candidate->id}";
        $companyView = "/api/v1/employer/candidates/{$candidate->id}";
        $this->getJson($public)->assertOk()->assertJsonMissingPath('data.profile.avatar')
            ->assertJsonPath('data.email', 'portfolio-contact@example.test')->assertJsonMissingPath('data.contacts.phone')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('Hidden Workplace')->assertDontSee('Private Academy');
        $this->get($public.'/avatar')->assertNotFound();
        $assetUrl = $public.'/portfolio/'.$portfolio->id.'/assets/'.$asset;
        $this->get($assetUrl)->assertNotFound();
        $this->patchJson('/api/v1/candidate/privacy', ['field_visibility' => ['portfolio' => 'public']])->assertOk();
        $this->get($assetUrl)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/candidates/'.$candidate->id)->assertOk()->assertSee('noindex, nofollow');

        Sanctum::actingAs($foreign);
        $this->getJson($companyView)->assertNotFound();
        $this->getJson($public)->assertNotFound();

        Sanctum::actingAs($employer);
        $this->getJson($companyView)->assertOk()->assertJsonPath('data.job_search_status', 'active_search')
            ->assertJsonMissingPath('data.contacts.phone')->assertJsonMissingPath('data.profile.experience_years');
        $this->get($companyView.'/avatar')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $job = JobListing::factory()->for($employer->company)->create();
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create();
        $this->getJson($companyView)->assertOk()->assertJsonPath('data.contacts.phone', '+37060000000');
        $application->forceFill(['withdrawn_at' => now()])->save();
        $this->getJson($companyView)->assertOk()->assertJsonMissingPath('data.contacts.phone');

        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', ['profile_audience' => 'verified_employers'])->assertOk();
        $this->getJson($public)->assertNotFound();
        Sanctum::actingAs($employer);
        $this->getJson($companyView)->assertOk();
        $employer->company->forceFill(['verified_at' => null])->save();
        $this->getJson($companyView)->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', ['profile_audience' => 'applications_only'])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson($companyView)->assertNotFound();
        $application->forceFill(['withdrawn_at' => null])->save();
        $this->getJson($companyView)->assertOk();
    }

    public function test_private_resume_setting_hides_grants_and_preserves_a_submitted_version(): void
    {
        Storage::fake('local');
        $candidate = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        Sanctum::actingAs($candidate);
        $resume = $this->postJson('/api/v1/candidate/resumes', [
            'title' => 'Design résumé', 'language' => 'en', 'visibility' => 'discoverable',
            'file' => UploadedFile::fake()->createWithContent('applied.pdf', ResumeDocument::toPdf(['name' => 'Candidate'], ResumeTemplate::Classic)),
        ])->assertCreated()->json('data');
        $version = $resume['versions'][0]['id'];
        $grantRoute = '/api/v1/candidate/resumes/'.$resume['id'].'/grants';
        $grant = $this->postJson($grantRoute, ['version_id' => $version, 'company_id' => $employer->company->id])
            ->assertCreated()->json('data.id');
        $application = $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", [
            'job_id' => $job->id, 'confirmation' => true, 'resume_version_id' => $version,
        ])->assertCreated()->json('application.id');

        Sanctum::actingAs($employer);
        $this->get("/api/v1/employer/resume-grants/$grant/download")->assertDownload('applied.pdf');
        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', ['field_visibility' => ['resume' => 'private']])->assertOk();
        $this->postJson($grantRoute, ['version_id' => $version, 'company_id' => $employer->company->id])->assertConflict();
        Sanctum::actingAs($employer);
        $this->getJson("/api/v1/employer/candidates/{$candidate->id}/resumes")->assertExactJson(['data' => []]);
        $this->get("/api/v1/employer/resume-grants/$grant/download")->assertNotFound();
        $this->get("/api/v1/employer/applications/$application/resume")->assertDownload('applied.pdf');
    }

    public function test_private_fields_cannot_be_inferred_through_filters_or_matching(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create(['matching_requirements' => [
            'maximum_salary' => 4000, 'salary_currency' => 'EUR', 'salary_period' => 'month',
            'minimum_experience_years' => 5, 'education_level' => 'masters',
        ]]);
        $candidate->careerProfile()->create(['data' => [
            'experience_years' => 12, 'contact_email' => 'private-portfolio@example.test',
            'job_preferences' => ['expected_salary_min' => 2200, 'expected_salary_currency' => 'EUR', 'expected_salary_period' => 'month'],
        ]]);
        $candidate->careerEntries()->create(['type' => 'education', 'data' => ['education_level' => 'masters']]);
        Sanctum::actingAs($candidate);
        $this->patchJson('/api/v1/candidate/privacy', [
            'show_contact_to_employers' => true,
            'field_visibility' => ['salary_expectations' => 'private', 'education' => 'private', 'work_history' => 'private', 'email' => 'private'],
        ])->assertOk();

        Sanctum::actingAs($employer);
        $detail = "/api/v1/employer/candidates/{$candidate->id}";
        $this->getJson($detail)->assertOk()->assertJsonMissingPath('data.preferences.minimum_salary')
            ->assertJsonMissingPath('data.email');
        $base = '/api/v1/employer/candidate-search';
        foreach (['salary_max=4000&currency=EUR', 'experience=10', 'education=masters', 'search=private-portfolio%40example.test'] as $filter) {
            $this->getJson("$base?$filter")->assertOk()->assertJsonCount(0, 'data');
        }
        $this->getJson("/api/v1/employer/jobs/{$job->id}/matches")->assertOk()
            ->assertJsonPath('candidates.data.0.id', $candidate->id)
            ->assertJsonPath('candidates.data.0.matching.percent', null)
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.salary')
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.education')
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.experience');
    }
}
