<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Resumes\ResumeTemplate;
use App\Models\Applications\Application;
use App\Models\Audit\AuditLog;
use App\Models\Companies\CompanyAdminReview;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Settings\UserSetting;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CabinetIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitted_file_is_private_and_access_requires_the_specific_application(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        $candidate = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();

        Sanctum::actingAs($candidate);
        $id = $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", [
            'resume' => UploadedFile::fake()->createWithContent('cv.pdf', ResumeDocument::toPdf(['name' => 'Candidate'], ResumeTemplate::Classic)),
        ])->assertCreated()->assertJsonMissingPath('application.resume_path')->json('application.id');

        $application = Application::findOrFail($id);
        Storage::disk('local')->assertExists($application->resume_path);
        Storage::disk('public')->assertMissing($application->resume_path);
        $this->get("/api/v1/candidate/applications/{$id}/resume")->assertDownload();

        Sanctum::actingAs($this->seeker());
        $this->getJson("/api/v1/candidate/applications/{$id}/resume")->assertForbidden();

        Sanctum::actingAs($this->employer());
        $this->getJson("/api/v1/employer/applications/{$id}/resume")->assertForbidden();

        Sanctum::actingAs($employer);
        $this->get("/api/v1/employer/applications/{$id}/resume")->assertDownload();
        $this->getJson('/api/employer/applications')->assertJsonMissingPath('0.applications.0.resume_path');
    }

    public function test_legacy_directory_respects_privacy_in_search_and_serialization(): void
    {
        $employer = $this->employer();
        $private = $this->seeker(['name' => 'Private Candidate']);
        $public = $this->seeker(['name' => 'Discoverable', 'email' => 'opted-in@example.test']);
        $anonymous = $this->seeker(['name' => 'Default', 'email' => 'hidden-contact@example.test']);
        $admin = $this->admin();
        $private->settings()->create(['data' => ['profile_audience' => 'private']]);
        UserSetting::store($public, ['show_contact_to_employers' => true]);

        Sanctum::actingAs($employer);
        $response = $this->getJson('/api/candidates')->assertOk()->assertJsonCount(2, 'data');
        $rows = collect($response->json('data'))->keyBy('id');
        $this->assertArrayNotHasKey($private->id, $rows->all());
        $this->assertArrayNotHasKey($admin->id, $rows->all());
        $this->assertArrayNotHasKey('email', $rows[$anonymous->id]);
        $this->assertSame('opted-in@example.test', $rows[$public->id]['email']);
        $this->getJson('/api/candidates?search=hidden-contact')->assertJsonCount(0, 'data');
        $this->getJson('/api/candidates?search=opted-in')->assertJsonPath('data.0.id', $public->id);
    }

    public function test_public_api_has_an_allowlisted_company_projection(): void
    {
        $company = $this->employer()->company;
        $job = JobListing::factory()->for($company)->create();

        $this->getJson("/api/v1/public/jobs/{$job->slug}")
            ->assertOk()->assertJsonPath('data.id', $job->id)
            ->assertJsonMissingPath('data.company.user_id')
            ->assertJsonMissingPath('data.moderation_note');

        $this->getJson("/api/v1/public/companies/{$company->slug}")
            ->assertOk()->assertJsonPath('data.id', $company->id)
            ->assertJsonMissingPath('data.user_id')->assertJsonMissingPath('data.verified_by');
    }

    public function test_admin_resume_review_requires_permission_reason_and_audit(): void
    {
        Storage::fake('local');
        $job = JobListing::factory()->create();
        $application = Application::factory()->for($job, 'job')->create(['resume_path' => 'resumes/review.pdf']);
        Storage::disk('local')->put($application->resume_path, 'Authorized review only');
        $url = "/api/v1/admin/applications/{$application->id}/resume";

        Sanctum::actingAs($this->admin('moderator'));
        $this->postJson($url, ['justification' => 'Candidate asked to review the submitted document.'])->assertForbidden();

        $owner = $this->admin();
        Sanctum::actingAs($owner);
        $this->postJson($url)->assertUnprocessable();
        $this->postJson($url, ['justification' => 'Candidate asked to review the submitted document.'])->assertDownload();
        $this->assertDatabaseHas(AuditLog::class, [
            'actor_id' => $owner->id, 'action' => 'applications.resume.downloaded', 'subject_id' => $application->id,
        ]);
        $this->assertDatabaseCount(CandidateActivityEvent::class, 0);
    }

    public function test_legacy_resume_is_relocated_in_place_and_can_be_downloaded_without_the_public_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $applicant = $this->seeker();
        $application = Application::factory()->for($applicant)->create(['resume_path' => 'resumes/legacy.pdf']);
        Storage::disk('public')->put($application->resume_path, 'Legacy fixture CV');

        $this->artisan('resumes:privatize')->expectsOutput('Moved 1 public document(s).')->assertSuccessful();
        $this->artisan('resumes:privatize')->expectsOutput('Moved 0 public document(s).')->assertSuccessful();
        Storage::disk('public')->assertMissing($application->resume_path);
        $this->assertSame('Legacy fixture CV', Storage::disk('local')->get($application->resume_path));

        Sanctum::actingAs($applicant);
        $this->get("/api/v1/candidate/applications/{$application->id}/resume")->assertDownload();
    }

    public function test_privatization_checks_and_rewrites_legacy_urls_in_both_document_references(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $applicant = $this->seeker();
        $file = 'resumes/legacy-link.pdf';
        $url = '/storage/'.$file;
        $resume = Resume::factory()->for($applicant, 'owner')->create();
        $version = ResumeVersion::factory()->for($resume)->create(['path' => $url]);
        $application = Application::factory()->for($applicant)->create(['resume_path' => $url, 'resume_version_id' => $version->id]);
        Storage::disk('public')->put($file, 'Legacy fixture CV');

        $this->artisan('resumes:privatize', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('public')->assertExists($file);
        Storage::disk('local')->assertMissing($file);
        $this->assertSame($url, $version->fresh()->path);
        $this->artisan('resumes:privatize')->assertSuccessful();
        Storage::disk('public')->assertMissing($file);
        $this->assertSame('Legacy fixture CV', Storage::disk('local')->get($file));
        $this->assertSame($file, $version->fresh()->path);
        $this->assertSame($file, $application->fresh()->resume_path);
        $this->artisan('resumes:privatize')->expectsOutput('Moved 0 public document(s).')->assertSuccessful();

        Sanctum::actingAs($applicant);
        $this->get("/api/v1/candidate/applications/{$application->id}/resume")->assertDownload();
        $this->get("/api/v1/candidate/resumes/{$resume->id}/versions/{$version->id}")->assertDownload();
    }

    public function test_matching_reports_unknown_evidence_without_counting_it_as_failure(): void
    {
        $employer = $this->employer();
        $person = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create([
            'matching_requirements' => ['minimum_experience_years' => 5, 'language' => 'English', 'language_level' => 'B2'],
        ]);
        $person->careerProfile()->create(['data' => ['experience_years' => 7]]);

        Sanctum::actingAs($employer);
        $this->getJson("/api/v1/employer/jobs/{$job->id}/matches")->assertOk()
            ->assertJsonPath('candidates.data.0.id', $person->id)
            ->assertJsonPath('candidates.data.0.matching.percent', 100)
            ->assertJsonPath('candidates.data.0.matching.configured_criteria', 2)
            ->assertJsonPath('candidates.data.0.matching.measured_criteria', 1)
            ->assertJsonPath('candidates.data.0.matching.criteria.language.score', null);
    }

    public function test_a_hidden_company_cannot_find_the_candidate_even_after_a_prior_application(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create();
        Application::factory()->for($candidate)->for($job, 'job')->create();
        $candidate->settings()->create(['data' => ['profile_audience' => 'applied', 'hidden_company_ids' => [$employer->company->id]]]);

        Sanctum::actingAs($employer);
        $this->getJson("/api/v1/employer/candidates/{$candidate->id}")->assertNotFound();
        $this->getJson('/api/v1/employer/candidate-search')->assertOk()->assertJsonCount(0, 'data');
        $candidate->settings()->update(['data' => ['profile_audience' => 'applied']]);
        $this->getJson("/api/v1/employer/candidates/{$candidate->id}")->assertOk()
            ->assertJsonPath('data.interactions.0.job_id', $job->id);
    }

    public function test_job_copy_stays_private_and_a_restricted_company_cannot_publish_it(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();

        Sanctum::actingAs($employer);
        $copy = $this->postJson("/api/v1/employer/jobs/{$job->id}/actions", ['action' => 'copy'])
            ->assertCreated()->assertJsonPath('data.lifecycle', 'draft')->json('data');
        $this->getJson("/api/v1/public/jobs/{$copy['slug']}")->assertNotFound();

        CompanyAdminReview::query()->insert([
            'company_id' => $employer->company->id, 'status' => 'pending', 'publishing_restricted' => true,
        ]);
        $this->postJson("/api/v1/employer/jobs/{$copy['id']}/actions", ['action' => 'publish'])->assertForbidden();
        CompanyAdminReview::query()->where('company_id', $employer->company->id)->update(['publishing_restricted' => false]);
        $this->postJson("/api/v1/employer/jobs/{$copy['id']}/actions", ['action' => 'publish'])->assertOk()
            ->assertJsonPath('data.lifecycle', 'active');
        $this->getJson("/api/v1/public/jobs/{$copy['slug']}")->assertOk();
    }
}
