<?php

namespace Tests\Feature\Content;

use App\Models\Applications\Application;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Services\Reports\ReportFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ApplicationsRichTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_multipart_cover_letter_satisfies_a_required_letter_and_stays_private(): void
    {
        Storage::fake('local');
        $employer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create();
        JobFormDetails::create(['job_id' => $job->id, 'data' => ['application' => [
            'method' => 'internal', 'resume_required' => true, 'cover_letter_required' => true,
        ]]]);
        $apply = "/api/v1/candidate/jobs/{$job->id}/apply";
        $letter = $this->document('my portfolio');
        $resume = UploadedFile::fake()->createWithContent('cv.pdf', ReportFile::pdf([['Private CV']]));
        $headers = ['Accept' => 'application/json'];

        Sanctum::actingAs($candidate);
        $this->post($apply, ['resume' => $resume, 'cover_letter_document' => '{'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('cover_letter_document');
        $this->postJson($apply, ['cover_letter_document' => ['type' => 'doc']])
            ->assertUnprocessable()->assertJsonValidationErrors(['cover_letter', 'resume']);
        $this->postJson($apply, ['cover_letter_document' => [
            'type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => "\u{00a0}"],
            ]]],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['cover_letter', 'resume']);
        $id = $this->post($apply, [
            'resume' => $resume, 'cover_letter_document' => json_encode($letter, JSON_THROW_ON_ERROR),
        ], $headers)->assertCreated()->assertJsonPath('application.cover_letter', 'Please see my portfolio.')
            ->json('application.id');
        $this->postJson($apply, ['cover_letter_document' => $letter])->assertConflict();
        $this->getJson('/api/v1/candidate/applications')->assertOk()
            ->assertJsonPath('data.0.cover_letter_document', $letter)
            ->assertJsonPath('data.0.resume.download_url', "/api/v1/candidate/applications/$id/resume");
        $this->getJson('/api/v1/candidate/dashboard')->assertOk()
            ->assertJsonMissingPath('data.latest_applications.0.cover_letter_document');

        $detail = "/api/v1/employer/applications/$id";
        Sanctum::actingAs($employer);
        $this->getJson($detail)->assertOk()
            ->assertJsonPath('data.cover_letter', 'Please see my portfolio.')
            ->assertJsonPath('data.cover_letter_document', $letter);
        $this->getJson('/api/v1/employer/applications')->assertOk()->assertJsonMissingPath('data.0.cover_letter_document');
        Sanctum::actingAs($this->employer());
        $this->getJson($detail)->assertNotFound();
        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_required_legacy_cover_letter_and_an_omitted_optional_letter_still_work(): void
    {
        Sanctum::actingAs($this->seeker());
        foreach ([true, false] as $required) {
            $job = JobListing::factory()->create();
            JobFormDetails::create(['job_id' => $job->id, 'data' => ['application' => [
                'method' => 'internal', 'resume_required' => false, 'cover_letter_required' => $required,
            ]]]);
            $letter = $required ? 'Literally <b>text</b> with line breaks.' : null;
            $id = $this->postJson("/api/v1/candidate/jobs/{$job->id}/apply", $required ? ['cover_letter' => $letter] : [])
                ->assertCreated()->assertJsonPath('application.cover_letter', $letter)->json('application.id');
            $this->assertDatabaseHas(Application::class, ['id' => $id, 'cover_letter_document' => null]);
        }
    }

    public function test_internal_note_and_rating_documents_follow_existing_recruitment_permissions(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $detail = "/api/v1/employer/applications/{$application->id}";
        $note = $this->document('the internal assessment');
        $comment = $this->document('the criterion feedback');

        Sanctum::actingAs($employer);
        $this->postJson("$detail/notes", ['body_document' => ['type' => 'doc']])
            ->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson("$detail/notes", ['body' => 'Previous note'])->assertCreated();
        $this->postJson("$detail/notes", ['body_document' => $note])->assertCreated();
        $this->getJson($detail)->assertOk()
            ->assertJsonPath('data.notes.0.body', 'Please see the internal assessment.')
            ->assertJsonPath('data.notes.0.body_document', $note)
            ->assertJsonPath('data.notes.1.body', 'Previous note');

        $template = $this->postJson('/api/v1/employer/scorecards/templates', [
            'name' => 'Interview rubric', 'criteria' => ['Communication'],
        ])->assertCreated()->json('data.id');
        $rating = ['criterion' => 'Communication', 'score' => 4];
        $this->putJson("$detail/scorecards", ['template_id' => $template, 'ratings' => [
            [...$rating, 'comment_document' => $this->document(str_repeat('a', 2001))],
        ]])->assertUnprocessable()->assertJsonValidationErrors('ratings.0.comment_document');
        $this->putJson("$detail/scorecards", ['template_id' => $template, 'ratings' => [
            [...$rating, 'comment_document' => $comment],
        ]])->assertOk()->assertJsonPath('data.0.ratings.0.comment', 'Please see the criterion feedback.')
            ->assertJsonPath('data.0.ratings.0.comment_document', $comment);
        $this->getJson("$detail/scorecards")->assertOk()
            ->assertJsonPath('data.0.ratings.0.comment_document', $comment);
        $otherApplication = Application::factory()->for($job, 'job')->create();
        $query = http_build_query(['template_id' => $template, 'application_ids' => [$application->id, $otherApplication->id]]);
        $this->getJson("/api/v1/employer/scorecards/compare?$query")->assertOk()
            ->assertJsonPath('data.0.ratings.0.comment', 'Please see the criterion feedback.')
            ->assertJsonMissingPath('data.0.ratings.0.comment_document');

        $interviewer = $this->employerWithoutCompany();
        $token = $this->postJson('/api/v1/employer/team', [
            'email' => $interviewer->email, 'role' => 'interviewer', 'job_ids' => [$job->id],
        ])->assertCreated()->json('data.token');
        Sanctum::actingAs($interviewer);
        $this->postJson('/api/v1/employer/team/invitations/accept', ['token' => $token])->assertCreated();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.notes', []);
        $this->postJson("$detail/notes", ['body_document' => $note])->assertForbidden();
        $this->getJson("$detail/scorecards")->assertOk()->assertJsonPath('data', []);

        Sanctum::actingAs($this->employer());
        $this->postJson("$detail/notes", ['body_document' => $note])->assertNotFound();
        $this->getJson("$detail/scorecards")->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertJsonMissingPath('data.0.notes')
            ->assertJsonMissingPath('data.0.ratings');
    }

    private function document(string $bold): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Please see '],
            ['type' => 'text', 'text' => $bold, 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => '.'],
        ]]]];
    }
}
