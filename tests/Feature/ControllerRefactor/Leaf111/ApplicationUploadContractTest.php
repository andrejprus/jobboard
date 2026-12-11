<?php

namespace Tests\Feature\ControllerRefactor\Leaf111;

use App\Enums\Resumes\ResumeTemplate;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Notifications\Applications\JobAppliedMail;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ApplicationUploadContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_submission_cannot_store_a_second_file_or_send_a_second_email(): void
    {
        $disk = Storage::fake('local');
        Mail::fake();
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($this->seeker());

        $apply = route('audience.candidate.apply', ['id' => $job->id], false);
        $bytes = ResumeDocument::toPdf(['name' => 'Candidate'], ResumeTemplate::Classic);
        $applicationId = $this->postJson($apply, [
            'resume' => UploadedFile::fake()->createWithContent('cv.PDF', $bytes),
        ])->assertCreated()->json('application.id');

        $application = Application::findOrFail($applicationId);
        $this->assertMatchesRegularExpression('~^resumes/[a-f0-9-]{36}\.pdf$~', $application->resume_path);
        $this->postJson($apply, [
            'resume' => UploadedFile::fake()->createWithContent('duplicate.pdf', ResumeDocument::toPdf(['name' => 'Duplicate'], ResumeTemplate::Classic)),
        ])->assertConflict();

        $this->assertSame([$application->resume_path], $disk->allFiles('resumes'));
        $this->assertSame($bytes, $disk->get($application->resume_path));
        $this->assertDatabaseCount(Application::class, 1);
        Mail::assertSentCount(1);
        Mail::assertSent(JobAppliedMail::class, fn (JobAppliedMail $mail) => $mail->hasTo($owner->email));

        $this->get(route('audience.candidate.application-resume', ['application' => $applicationId], false))
            ->assertDownload("resume-{$applicationId}.pdf")
            ->assertHeader('Content-Length', (string) strlen($bytes))
            ->assertStreamedContent($bytes);
    }
}
