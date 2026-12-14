<?php

namespace Tests\Feature\VersionedApi\Idempotency;

use App\Enums\Resumes\ResumeTemplate;
use App\Models\Applications\Application;
use App\Models\Applications\ApplicationWriteRequest;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Notifications\Applications\JobAppliedMail;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ApplicationSubmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_independent_applications_persist_for_all_selected_vacancies(): void
    {
        Mail::fake();
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        foreach (range(1, 31) as $number) {
            $job = $this->jobWithOptionalResume();
            $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", [
                'confirmation' => true, 'job_id' => $job->id,
            ], ['Idempotency-Key' => 'application-series-'.$number])->assertCreated();
        }
        self::assertSame(31, Application::query()->where('user_id', $candidate->id)->count());
    }

    public function test_dialog_confirms_the_job_and_pins_an_owned_resume(): void
    {
        $candidate = $this->seeker();
        $job = $this->jobWithOptionalResume();
        $resume = Resume::create(['user_id' => $candidate->id, 'title' => 'Resume', 'language' => 'en', 'visibility' => 'private']);
        $version = $resume->versions()->create([
            'version' => 1, 'path' => 'resumes/first.pdf', 'original_name' => 'first.pdf', 'format' => 'pdf', 'size_bytes' => 100,
        ]);
        $foreign = Resume::create(['user_id' => $this->seeker()->id, 'title' => 'Other', 'language' => 'en', 'visibility' => 'private']);
        $foreignVersion = $foreign->versions()->create([
            'version' => 1, 'path' => 'resumes/foreign.pdf', 'original_name' => 'foreign.pdf', 'format' => 'pdf', 'size_bytes' => 100,
        ]);
        Sanctum::actingAs($candidate);
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $payload = ['job_id' => $job->id, 'resume_id' => $resume->id];

        $this->postJson($apply, $payload)->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->postJson($apply, [...$payload, 'confirmation' => true, 'job_id' => $job->id + 1])
            ->assertUnprocessable()->assertJsonValidationErrors('job_id');
        $this->postJson($apply, [...$payload, 'confirmation' => true, 'resume_id' => $foreign->id])->assertNotFound();
        $this->postJson($apply, [...$payload, 'confirmation' => true, 'resume_version_id' => $foreignVersion->id])->assertNotFound();
        $this->assertDatabaseCount(Application::class, 0);

        $headers = ['Idempotency-Key' => 'dialog-original'];
        $payload['confirmation'] = true;
        $id = $this->postJson($apply, $payload, $headers)->assertCreated()
            ->assertJsonPath('application.resume_version_id', $version->id)->json('application.id');
        $resume->versions()->create([
            'version' => 2, 'path' => 'resumes/second.pdf', 'original_name' => 'second.pdf', 'format' => 'pdf', 'size_bytes' => 100,
        ]);
        $this->postJson($apply, $payload, $headers)->assertCreated()->assertJsonPath('application.id', $id)
            ->assertJsonPath('application.resume_version_id', $version->id);
        $this->assertDatabaseCount(Application::class, 1);
    }

    public function test_vacancy_controls_upload_and_requires_only_its_configured_fields(): void
    {
        $disk = Storage::fake('local');
        $job = $this->jobWithOptionalResume();
        $job->jobFormDetails()->update(['data' => json_encode(['application' => [
            'resume_required' => false, 'resume_upload_allowed' => false, 'cover_letter_required' => true,
        ]], JSON_THROW_ON_ERROR)]);
        Sanctum::actingAs($this->seeker());
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $payload = ['job_id' => $job->id, 'confirmation' => '1'];
        $file = fn () => UploadedFile::fake()->createWithContent('cv.pdf', ResumeDocument::toPdf(['name' => 'CV'], ResumeTemplate::Classic));

        $this->post($apply, [...$payload, 'resume_file' => $file()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['resume_file', 'cover_letter']);
        $this->post($apply, [...$payload, 'resume' => $file()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('resume');
        $this->postJson($apply, [...$payload, 'cover_letter' => str_repeat('a', 10001)])
            ->assertUnprocessable()->assertJsonValidationErrors('cover_letter');
        $this->assertSame([], $disk->allFiles('resumes'));
        $this->postJson($apply, [...$payload, 'cover_letter' => str_repeat('a', 10000)])
            ->assertCreated()->assertJsonPath('application.resume_version_id', null);

        $nextJob = JobListing::factory()->create();
        $application = $this->post("/api/v1/candidate/jobs/{$nextJob->id}/apply", [
            'job_id' => $nextJob->id, 'confirmation' => 'yes', 'resume_file' => $file(),
        ], ['Accept' => 'application/json'])->assertCreated()->json('application.id');
        $this->assertSame([Application::findOrFail($application)->resume_path], $disk->allFiles('resumes'));
    }

    public function test_retry_returns_the_original_application_and_does_not_repeat_side_effects(): void
    {
        $disk = Storage::fake('local');
        Mail::fake();
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($this->seeker());
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $headers = ['Idempotency-Key' => 'retry:cv.1'];
        $bytes = ResumeDocument::toPdf(['name' => 'Sample document'], ResumeTemplate::Classic);
        $first = $this->postJson($apply, [
            'resume' => UploadedFile::fake()->createWithContent('cv.PDF', $bytes),
        ], $headers)->assertCreated()->json('application');

        $this->postJson($apply, [
            'resume' => UploadedFile::fake()->createWithContent('document.pdf', $bytes),
        ], $headers)->assertCreated()->assertJsonPath('application', $first);
        $this->postJson($apply, [
            'resume' => UploadedFile::fake()->createWithContent('cv.pdf', ResumeDocument::toPdf(['name' => 'Changed'], ResumeTemplate::Classic)),
        ], $headers)->assertConflict()->assertHeader('X-Error-Code', 'application_idempotency_conflict')
            ->assertJsonPath('message', __('api_errors.application_idempotency_conflict'));
        $this->postJson($apply, ['resume' => UploadedFile::fake()->createWithContent('cv.pdf', $bytes)])
            ->assertConflict()->assertJsonPath('message', __('jobboard_messages.application_duplicate'));
        $this->postJson($apply, ['resume' => UploadedFile::fake()->createWithContent('cv.pdf', $bytes)], [
            'Idempotency-Key' => 'different-key',
        ])->assertConflict()->assertJsonPath('message', __('jobboard_messages.application_duplicate'));

        $application = Application::findOrFail($first['id']);
        $this->assertSame([$application->resume_path], $disk->allFiles('resumes'));
        $this->assertSame($bytes, $disk->get($application->resume_path));
        $this->assertDatabaseCount(Application::class, 1);
        $this->assertDatabaseCount(ApplicationWriteRequest::class, 1);
        $this->assertDatabaseHas(ApplicationWriteRequest::class, [
            'application_id' => $first['id'], 'key_hash' => hash('sha256', $headers['Idempotency-Key']),
        ]);
        Mail::assertSentCount(1);
        Mail::assertSent(JobAppliedMail::class, fn (JobAppliedMail $mail) => $mail->hasTo($owner->email));
    }

    public function test_key_scope_is_candidate_and_job_and_moderation_can_revoke_access(): void
    {
        $candidate = $this->seeker();
        $job = $this->jobWithOptionalResume();
        $secondJob = $this->jobWithOptionalResume();
        $apply = "/api/jobs/{$job->id}/apply";
        $headers = ['Idempotency-Key' => 'same-key'];
        $payload = ['cover_letter' => 'Stable application'];
        Sanctum::actingAs($candidate);
        $id = $this->postJson($apply, $payload, $headers)->assertCreated()->json('application.id');
        $this->postJson($apply, $payload, $headers)->assertCreated()->assertJsonPath('application.id', $id);
        $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", $payload, $headers)
            ->assertCreated()->assertJsonPath('application.id', $id);
        $this->postJson("/api/jobs/{$secondJob->id}/apply", $payload, $headers)->assertCreated();
        Sanctum::actingAs($this->seeker());
        $this->assertNotSame($id, $this->postJson($apply, $payload, $headers)->assertCreated()->json('application.id'));

        Sanctum::actingAs($this->employer());
        $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", $payload, $headers)->assertForbidden();
        Sanctum::actingAs($candidate);
        $job->forceFill(['moderation_status' => 'hidden'])->save();
        $this->postJson($apply, $payload, $headers)->assertNotFound();
        $job->forceFill(['moderation_status' => 'approved'])->save();
        $candidate->forceFill(['blocked_at' => now()])->save();
        $this->postJson($apply, $payload, $headers)->assertForbidden();
        $this->assertDatabaseCount(Application::class, 3);
    }

    public function test_headers_are_validated_and_only_a_header_can_enable_replay(): void
    {
        $job = $this->jobWithOptionalResume();
        Sanctum::actingAs($this->seeker());
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";

        foreach (['', 'first,second', 'with whitespace', str_repeat('a', 129)] as $invalidKey) {
            $this->postJson($apply, [], ['Idempotency-Key' => $invalidKey])
                ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        }
        $this->assertDatabaseCount(Application::class, 0);

        $this->postJson($apply, ['idempotency_key' => 'body-only'])->assertCreated();
        $this->assertDatabaseCount(ApplicationWriteRequest::class, 0);
        $this->postJson($apply, [], ['Idempotency-Key' => 'body-only'])
            ->assertConflict()->assertJsonPath('message', __('jobboard_messages.application_duplicate'));

        $nextJob = $this->jobWithOptionalResume();
        $this->postJson("/api/v1/candidate/jobs/{$nextJob->id}/apply", [], ['Idempotency-Key' => str_repeat('a', 128)])
            ->assertCreated();
    }

    public function test_replay_normalizes_the_original_screening_schema_and_pins_the_resume_version(): void
    {
        $disk = Storage::fake('local');
        $candidate = $this->seeker();
        $resume = Resume::create(['user_id' => $candidate->id, 'title' => 'Resume', 'language' => 'en', 'visibility' => 'private']);
        $versions = [];
        foreach ([1, 2] as $number) {
            $versions[] = $resume->versions()->create([
                'version' => $number, 'path' => "resumes/snapshot-$number.pdf", 'original_name' => 'cv.pdf',
                'format' => 'pdf', 'size_bytes' => 100,
            ]);
        }
        $job = $this->jobWithOptionalResume();
        $job->update(['screening_questions' => [
            ['id' => 'available', 'label' => 'Available?', 'type' => 'boolean', 'required' => true],
            ['id' => 'years', 'label' => 'Years of experience?', 'type' => 'number', 'required' => true],
            ['id' => 'skills', 'label' => 'Skills?', 'type' => 'multiple', 'choices' => ['PHP', 'Vue']],
        ]]);
        Sanctum::actingAs($candidate);
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $headers = ['Idempotency-Key' => 'screening-v1'];
        $payload = [
            'resume_version_id' => $versions[0]->id,
            'screening_key' => $job->screeningKey(),
            'screening_answers' => ['available' => true, 'years' => 5, 'skills' => ['PHP', 'Vue']],
            'cover_letter_document' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello']],
            ]]],
        ];
        $first = $this->postJson($apply, $payload, $headers)->assertCreated()
            ->assertJsonPath('application.resume_version_id', $versions[0]->id)->json('application');

        $job->update(['screening_questions' => [], 'status' => 'closed']);
        $this->postJson($apply, [
            ...$payload, 'screening_answers' => ['skills' => ['Vue', 'PHP'], 'years' => '5.0', 'available' => '1'],
        ], $headers)->assertCreated()
            ->assertJsonPath('application.id', $first['id'])
            ->assertJsonPath('application.created_at', $first['created_at'])
            ->assertJsonPath('application.resume_version_id', $versions[0]->id)
            ->assertJsonPath('application.answers', $first['answers'])
            ->assertJsonPath('application.job.status', 'closed');
        $this->postJson($apply, [...$payload, 'resume_version_id' => $versions[1]->id], $headers)
            ->assertConflict()->assertJsonPath('message', __('api_errors.application_idempotency_conflict'));
        $this->postJson($apply, [
            ...$payload, 'screening_answers' => [...$payload['screening_answers'], 'years' => 6],
        ], $headers)->assertConflict()->assertJsonPath('message', __('api_errors.application_idempotency_conflict'));
        $this->postJson($apply, [
            ...$payload, 'cover_letter_document' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hello', 'marks' => [['type' => 'bold']]]],
            ]]],
        ], $headers)->assertConflict();
        $this->assertSame([], $disk->allFiles('resumes'));
        $this->assertDatabaseCount(Application::class, 1);
    }

    public function test_rollback_cleans_the_file_and_leaves_the_key_available_for_retry(): void
    {
        $disk = Storage::fake('local');
        Mail::fake();
        $job = JobListing::factory()->create();
        Sanctum::actingAs($this->seeker());
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $headers = ['Idempotency-Key' => 'retry-after-rollback'];
        $bytes = ResumeDocument::toPdf(['name' => 'CV'], ResumeTemplate::Classic);

        DB::beginTransaction();
        try {
            $id = $this->postJson($apply, ['resume' => UploadedFile::fake()->createWithContent('cv.pdf', $bytes)], $headers)
                ->assertCreated()->json('application.id');
            $disk->assertExists(Application::findOrFail($id)->resume_path);
            $this->assertDatabaseHas(ApplicationWriteRequest::class, ['application_id' => $id]);
            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseCount(Application::class, 0);
        $this->assertDatabaseCount(ApplicationWriteRequest::class, 0);
        $this->assertSame([], $disk->allFiles('resumes'));
        Mail::assertNothingSent();

        $throw = false;
        $this->postJson($apply, ['resume' => UploadedFile::fake()->createWithContent('cv.pdf', $bytes)], $headers)
            ->assertCreated();
        $this->assertCount(1, $disk->allFiles('resumes'));
        $this->assertDatabaseCount(Application::class, 1);
        Mail::assertSentCount(1);
    }

    private function jobWithOptionalResume(): JobListing
    {
        $job = JobListing::factory()->create();
        JobFormDetails::create(['job_id' => $job->id, 'data' => ['application' => ['resume_required' => false]]]);

        return $job;
    }
}
