<?php

namespace Tests\Feature;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Notifications\Applications\JobAppliedMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    private User $employer;

    private JobListing $job;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();

        $this->employer = $this->employer(['email' => 'boss@example.com']);
        $this->job = JobListing::factory()->for($this->employer->company)->create(['title' => 'PHP Developer']);
    }

    private function resume(string $name = 'resume.pdf', int $kilobytes = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    public function test_a_seeker_applies_with_a_resume_and_the_employer_is_emailed(): void
    {
        $seeker = $this->seeker();
        Sanctum::actingAs($seeker);

        $response = $this->postJson("/api/jobs/{$this->job->id}/apply", [
            'resume' => $this->resume(),
            'cover_letter' => 'I love PHP.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Application submitted successfully!')
            ->assertJsonPath('application.job_id', $this->job->id)
            ->assertJsonPath('application.user_id', $seeker->id)
            ->assertJsonPath('application.status', 'pending')
            ->assertJsonPath('application.cover_letter', 'I love PHP.');

        $response->assertJsonMissingPath('application.resume_path');
        $path = Application::findOrFail($response->json('application.id'))->resume_path;
        $this->assertStringStartsWith('resumes/', $path);
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertDatabaseHas(Application::class, ['job_id' => $this->job->id, 'user_id' => $seeker->id, 'resume_path' => $path]);

        Mail::assertSent(JobAppliedMail::class, function (JobAppliedMail $mail) use ($seeker) {
            return $mail->hasTo('boss@example.com') && $mail->application->user_id === $seeker->id;
        });
    }

    public function test_cover_letter_is_optional_and_word_documents_are_accepted(): void
    {
        Sanctum::actingAs($this->seeker());

        $this->postJson("/api/jobs/{$this->job->id}/apply", [
            'resume' => UploadedFile::fake()->create('cv.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])
            ->assertCreated()
            ->assertJsonPath('application.cover_letter', null);
    }

    public function test_regression_employers_cannot_apply_and_closed_jobs_reject_applications(): void
    {
        Sanctum::actingAs($this->employer());
        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume()])
            ->assertForbidden()
            ->assertExactJson(['message' => 'This action is only available to seekers.']);

        $closed = JobListing::factory()->for($this->employer->company)->create(['status' => 'closed']);
        Sanctum::actingAs($this->seeker());
        $this->postJson("/api/jobs/{$closed->id}/apply", ['resume' => $this->resume()])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'This job is no longer accepting applications.']);

        $this->assertDatabaseCount(Application::class, 0);
        Mail::assertNothingSent();
    }

    public function test_regression_applying_twice_returns_409(): void
    {
        $seeker = $this->seeker();
        Application::factory()->for($seeker)->for($this->job, 'job')->create();
        Sanctum::actingAs($seeker);

        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume()])
            ->assertStatus(409)
            ->assertExactJson(['message' => 'You have already applied for this job.']);

        $this->assertSame(1, Application::count());
        Mail::assertNothingSent();
    }

    public function test_apply_validates_the_resume(): void
    {
        Sanctum::actingAs($this->seeker());

        $this->postJson("/api/jobs/{$this->job->id}/apply", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resume']);

        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => UploadedFile::fake()->image('me.png')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resume']);

        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume('big.pdf', 2049)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['resume']);

        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume(), 'cover_letter' => ['not', 'a', 'string']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cover_letter']);

        $this->assertDatabaseCount(Application::class, 0);
    }

    public function test_apply_requires_authentication_and_an_existing_job(): void
    {
        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume()])->assertUnauthorized();

        Sanctum::actingAs($this->seeker());
        $this->postJson('/api/jobs/999/apply', ['resume' => $this->resume()])->assertNotFound();
    }

    public function test_a_mail_failure_is_logged_and_the_application_still_succeeds(): void
    {
        Mail::shouldReceive('to')->once()->with('boss@example.com')->andThrow(new RuntimeException('SMTP down'));
        Log::spy();
        Sanctum::actingAs($this->seeker());

        $this->postJson("/api/jobs/{$this->job->id}/apply", ['resume' => $this->resume()])->assertCreated();

        $this->assertDatabaseCount(Application::class, 1);
        Log::shouldHaveReceived('error')->once()->with('Failed to send job application email: SMTP down');
    }

    public function test_seeker_applications_lists_own_applications_newest_first_with_job_and_company(): void
    {
        $seeker = $this->seeker();
        $otherJob = JobListing::factory()->create();
        $older = Application::factory()->for($seeker)->for($this->job, 'job')->create(['created_at' => now()->subDay()]);
        $newer = Application::factory()->for($seeker)->for($otherJob, 'job')->create(['status' => 'reviewed']);
        Application::factory()->for($this->job, 'job')->create(); // someone else's
        Sanctum::actingAs($seeker);

        $this->getJson('/api/seeker/applications')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $newer->id)
            ->assertJsonPath('0.status', 'reviewed')
            ->assertJsonPath('0.job.id', $otherJob->id)
            ->assertJsonPath('0.job.company.id', $otherJob->company_id)
            ->assertJsonPath('1.id', $older->id)
            ->assertJsonPath('1.job.title', 'PHP Developer')
            ->assertJsonPath('1.job.company.name', $this->employer->company->name)
            ->assertJsonStructure([['id', 'job_id', 'status', 'cover_letter', 'resume_version_id', 'created_at', 'job' => ['id', 'title', 'slug', 'location', 'company' => ['id', 'name', 'slug']]]]);
    }

    public function test_seeker_applications_is_for_seekers_only(): void
    {
        $this->getJson('/api/seeker/applications')->assertUnauthorized();

        Sanctum::actingAs($this->employer);
        $this->getJson('/api/seeker/applications')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_employer_applications_lists_the_companys_jobs_with_applicants(): void
    {
        $seeker = $this->seeker(['name' => 'Applicant One']);
        Application::factory()->for($seeker)->for($this->job, 'job')->create();
        $quiet = JobListing::factory()->for($this->employer->company)->create(['created_at' => now()->subWeek()]);
        Application::factory()->for(JobListing::factory(), 'job')->create(); // another company's job
        Sanctum::actingAs($this->employer);

        $this->getJson('/api/employer/applications')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $this->job->id)
            ->assertJsonCount(1, '0.applications')
            ->assertJsonPath('0.applications.0.user.name', 'Applicant One')
            ->assertJsonPath('1.id', $quiet->id)
            ->assertJsonPath('1.applications', []);
    }

    public function test_employer_applications_requires_a_company_and_the_employer_role(): void
    {
        Sanctum::actingAs($this->employerWithoutCompany());
        $this->getJson('/api/employer/applications')
            ->assertForbidden()
            ->assertExactJson(['message' => 'User does not have a company profile.']);

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/employer/applications')->assertForbidden();
    }
}
