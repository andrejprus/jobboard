<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Enums\Notifications\CandidateActivityKind;
use App\Models\Applications\Application;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Skills\Skill;
use App\Models\Users\CandidatePrivacyRequest;
use App\Services\Notifications\CandidateActivity;
use App\Services\Reports\ReportFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CareerWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_public_candidate_profile_honors_existing_hidden_company_identifiers(): void
    {
        $hiddenEmployer = $this->employer();
        $otherEmployer = $this->employer();
        $candidate = $this->seeker();
        $candidate->settings()->create(['data' => [
            'profile_audience' => 'public',
            'hidden_company_ids' => ['000'.$hiddenEmployer->company->id],
        ]]);
        $path = '/api/v1/public/candidates/'.$candidate->id;

        Sanctum::actingAs($hiddenEmployer);
        $this->getJson($path)->assertNotFound();
        Sanctum::actingAs($otherEmployer);
        $this->getJson($path)->assertOk()->assertJsonPath('data.id', $candidate->id);
    }

    public function test_applications_can_be_filtered_by_a_single_vacancy_for_the_signed_in_candidate(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $application = Application::factory()->for($candidate)->for($job, 'job')->create();
        Application::factory()->for($candidate)->create();
        Application::factory()->for($other)->for($job, 'job')->create();
        $foreign = Application::factory()->for($other)->create();

        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/applications?job_id='.$job->id)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $application->id)
            ->assertJsonPath('meta.total', 1);
        $this->getJson(self::API.'/applications?job_id='.$foreign->job_id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/applications?job_id[]=1')->assertUnprocessable()->assertJsonValidationErrors('job_id');
    }

    public function test_profile_and_timeline_are_only_visible_to_their_owner(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $this->getJson(self::API.'/profile')->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson(self::API.'/profile')->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/profile', [
            'first_name' => 'Ana', 'headline' => 'Backend engineer', 'phone' => '+37060000000',
            'preferences' => ['cities' => ['Vilnius'], 'minimum_salary' => 3200],
            'forbidden_field' => 'do not persist',
        ])->assertOk()->assertJsonPath('data.profile.headline', 'Backend engineer')
            ->assertJsonMissingPath('data.profile.forbidden_field');

        $id = $this->postJson(self::API.'/profile/entries', [
            'type' => 'work', 'data' => ['position' => 'Developer', 'company' => 'Orbit', 'starts_at' => '2023-02-01', 'current' => true],
        ])->assertCreated()->json('data.id');
        $this->getJson(self::API.'/profile/entries?type=work')
            ->assertOk()->assertJsonPath('data.0.details.company', 'Orbit');
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['position' => 'Lead developer']])
            ->assertOk()->assertJsonPath('data.details.position', 'Lead developer');

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonMissing(['phone' => '+37060000000']);
        $this->deleteJson(self::API.'/profile/entries/'.$id)->assertNotFound();
    }

    public function test_profile_summary_reflects_work_search_status_even_when_it_is_private(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonPath('data.job_search_status', null);

        $this->patchJson(self::API.'/preferences', ['job_search_status' => 'open_to_offers'])->assertOk();
        $this->patchJson(self::API.'/privacy', [
            'profile_audience' => 'public',
            'field_visibility' => ['job_search_status' => 'private'],
        ])->assertOk();
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonPath('data.job_search_status', 'open_to_offers');

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()->assertJsonMissingPath('data.job_search_status');
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonPath('data.job_search_status', null);
    }

    public function test_resume_versions_are_private_and_previous_versions_remain_available(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $created = $this->postJson(self::API.'/resumes', [
            'title' => 'First resume', 'language' => 'en', 'file' => $this->pdfUpload('ana.pdf'),
        ])->assertCreated()->assertJsonMissingPath('data.versions.0.path')->json('data');
        $resumeId = $created['id'];
        $versionId = $created['versions'][0]['id'];
        $this->get(self::API.'/resumes/'.$resumeId.'/versions/'.$versionId)->assertDownload('ana.pdf');
        $this->assertCount(1, Storage::disk('local')->allFiles('resumes'));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->postJson(self::API.'/resumes/'.$resumeId.'/versions', [
            'file' => $this->pdfUpload('revised.pdf'),
        ])->assertCreated()->assertJsonPath('data.versions.0.version', 2);
        $this->get(self::API.'/resumes/'.$resumeId.'/versions/'.$versionId)->assertDownload('ana.pdf');

        Sanctum::actingAs($this->seeker());
        $this->get(self::API.'/resumes/'.$resumeId.'/versions/'.$versionId)->assertNotFound();
        $this->getJson(self::API.'/resumes')->assertExactJson(['data' => []]);
    }

    public function test_resume_language_supports_existing_metadata_and_checks_known_catalog_values(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $upload = ['title' => 'Resume', 'file' => $this->pdfUpload('resume.pdf')];
        $id = $this->postJson(self::API.'/resumes', $upload + ['language' => 'en-GB'])
            ->assertCreated()->assertJsonPath('data.language', 'en-GB')->json('data.id');

        ReferenceEntry::query()->where(['kind' => 'languages', 'code' => 'en'])->update(['active' => false]);
        $this->patchJson(self::API.'/resumes/'.$id, ['title' => 'Updated resume', 'language' => 'en-GB'])
            ->assertOk()->assertJsonPath('data.language', 'en-GB');
        $this->postJson(self::API.'/resumes', $upload + ['language' => 'en-GB'])
            ->assertUnprocessable()->assertJsonValidationErrors(['language']);
        $this->patchJson(self::API.'/resumes/'.$id, ['language' => 'en'])
            ->assertUnprocessable()->assertJsonValidationErrors(['language']);
        $this->postJson(self::API.'/resumes', $upload + ['language' => 'ja-JP'])
            ->assertCreated()->assertJsonPath('data.language', 'ja-JP');
    }

    public function test_dashboard_and_withdrawal_use_only_the_signed_in_candidates_records(): void
    {
        $job = JobListing::factory()->create();
        $candidate = $this->seeker();
        $own = Application::factory()->for($candidate)->for($job, 'job')->create(['status' => 'reviewed']);
        $foreign = Application::factory()->for($this->seeker())->for($job, 'job')->create();
        Sanctum::actingAs($candidate);
        $this->putJson(self::API.'/favorites/'.$job->id)->assertOk();

        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.stats.applications', 1)->assertJsonPath('data.stats.favorites', 1)
            ->assertJsonPath('data.stats.profile_views', 0)
            ->assertJsonPath('data.latest_applications.0.id', $own->id);
        $this->getJson(self::API.'/applications')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.resume_path')->assertJsonMissingPath('data.0.internal_notes');
        $this->patchJson(self::API.'/applications/'.$foreign->id.'/withdraw')->assertNotFound();
        $this->patchJson(self::API.'/applications/'.$own->id.'/withdraw')->assertOk()
            ->assertJsonPath('data.status', 'withdrawn');
        $this->assertNotNull($own->fresh()->withdrawn_at);
        $this->assertNull($foreign->fresh()->withdrawn_at);
    }

    public function test_privacy_keeps_company_blocks_and_contact_controls_separate(): void
    {
        $company = $this->employer()->company;
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/privacy', [
            'profile_audience' => 'verified',
            'hidden_company_ids' => [$company->id],
            'visible_contacts' => ['portfolio'],
            'show_work_history' => false,
        ])->assertOk()
            ->assertJsonPath('data.profile_audience', 'verified')
            ->assertJsonPath('data.hidden_company_ids.0', $company->id)
            ->assertJsonPath('data.show_contact_to_employers', false);
        $this->patchJson(self::API.'/settings', ['notify_messages' => false])->assertOk();
        $this->getJson(self::API.'/privacy')->assertOk()
            ->assertJsonPath('data.hidden_company_ids.0', $company->id)
            ->assertJsonPath('data.visible_contacts', ['portfolio'])
            ->assertJsonPath('data.show_work_history', false);
        $this->patchJson(self::API.'/privacy', ['visible_contacts' => ['password']])->assertUnprocessable();
    }

    public function test_built_resume_preview_is_escaped_and_a_submitted_version_survives_a_revision(): void
    {
        Storage::fake('local');
        Mail::fake();
        $candidate = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create([
            'screening_questions' => ['Relevant experience?'],
        ]);
        Sanctum::actingAs($candidate);
        $resume = $this->postJson(self::API.'/resumes', [
            'title' => 'Built CV',
            'language' => 'en',
            'content' => ['name' => '<script>alert(1)</script>', 'headline' => 'Backend engineer'],
            'template' => 'modern',
        ])->assertCreated()->json('data');
        $version = $resume['versions'][0];
        $preview = $this->get($version['preview_url'])->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox");
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $preview->streamedContent());
        $application = $this->postJson(self::API.'/jobs/'.$job->id.'/apply', [
            'resume_version_id' => $version['id'],
            'screening_answers' => ['Five years'],
            'screening_key' => $job->screeningKey(),
        ])->assertCreated()->json('application.id');

        Sanctum::actingAs($employer);
        $this->get('/api/v1/employer/applications/'.$application.'/resume')->assertDownload('resume.html');
        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/resumes')->assertOk()->assertJsonPath('data.0.versions.0.downloads', 1)
            ->assertJsonPath('data.0.versions.0.access_history.0.company', $employer->company->name)
            ->assertJsonMissingPath('data.0.versions.0.access_history.0.actor_id');

        $this->postJson(self::API.'/resumes/'.$resume['id'].'/versions', [
            'content' => ['name' => 'Ana', 'headline' => 'New headline'], 'template' => 'classic',
        ])->assertCreated()->assertJsonPath('data.versions.0.version', 2);
        $this->deleteJson(self::API.'/resumes/'.$resume['id'])->assertNoContent();

        $this->assertSame($version['id'], Application::findOrFail($application)->resume_version_id);
        $this->getJson(self::API.'/applications')->assertJsonPath('data.0.resume.version', 1)
            ->assertJsonPath('data.0.answers.0.question', 'Relevant experience?')
            ->assertJsonPath('data.0.answers.0.answer', 'Five years');
        $this->get(self::API.'/applications/'.$application.'/resume')->assertDownload('resume.html');
        $this->get($version['preview_url'])->assertNotFound();
    }

    public function test_recommendations_and_activity_only_use_visible_vacancies_and_recorded_events(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $employer = $this->employer();
        $skill = Skill::factory()->create();
        $candidate->skills()->attach($skill);
        $job = JobListing::factory()->for($employer->company)->create(['title' => 'Backend engineer']);
        $job->skills()->attach($skill);
        $closed = JobListing::factory()->create(['title' => 'Backend opportunity', 'status' => 'closed']);
        $closed->skills()->attach($skill);
        foreach ([$candidate, $candidate, $other] as $user) {
            CandidateActivity::record($user, CandidateActivityKind::ProfileView, $employer, $employer->company);
        }
        CandidateActivity::record($candidate, CandidateActivityKind::ApplicationInvite, $employer, $employer->company, $job->id);
        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $job->id);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.stats.profile_views', 1)
            ->assertJsonPath('data.stats.companies_invited', 1)
            ->assertJsonPath('data.application_invitations.0.id', $job->id);
        $this->patchJson(self::API.'/privacy', ['recommendations_enabled' => false])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_saved_searches_and_reviewed_privacy_requests_remain_account_scoped(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        Sanctum::actingAs($candidate);
        $search = $this->postJson(self::API.'/saved-searches', ['title' => 'Remote', 'search' => 'Laravel'])
            ->assertCreated()->assertJsonPath('data.filters.search', 'Laravel')->json('data.id');
        $url = self::API.'/saved-searches/'.$search;
        $this->patchJson($url, ['title' => '  '])->assertJsonValidationErrors('title');
        $this->patchJson($url, ['title' => str_repeat('a', 101)])->assertJsonValidationErrors('title');
        $this->patchJson($url, ['title' => '  New name  ', 'search' => 'ignored'])
            ->assertOk()->assertJsonPath('data.title', 'New name')->assertJsonPath('data.filters.search', 'Laravel');
        $this->getJson(self::API.'/saved-searches')->assertOk()->assertJsonPath('data.0.title', 'New name');
        $this->patchJson(self::API.'/company-searches/'.$search, ['title' => 'Other kind'])->assertNotFound();
        JobListing::factory()->create(['title' => 'Laravel engineer', 'created_at' => now()->addSecond()]);
        $this->getJson(self::API.'/dashboard')->assertOk()->assertJsonPath('data.stats.saved_matches', 1);

        $request = $this->postJson(self::API.'/privacy/requests', ['kind' => 'export'])->assertCreated()->json('data.id');
        $this->postJson(self::API.'/privacy/requests', ['kind' => 'export'])->assertOk()->assertJsonPath('data.id', $request);
        $this->get(self::API.'/privacy/requests/'.$request.'/export')->assertNotFound();
        $this->patchJson(self::API.'/privacy', [
            'profile_audience' => 'private', 'field_visibility' => ['avatar' => 'private'], 'marketing_opt_in' => true,
        ])->assertOk();
        CandidatePrivacyRequest::query()->where('id', $request)->update(['status' => 'approved']);
        $download = $this->get(self::API.'/privacy/requests/'.$request.'/export')->assertDownload('jobboard-account.json')
            ->assertHeader('Cache-Control', 'no-store, private');
        $archive = json_decode($download->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('private', $archive['privacy']['field_visibility']['avatar']);
        $this->assertTrue($archive['privacy']['marketing_opt_in']);

        Sanctum::actingAs($other);
        $this->get(self::API.'/privacy/requests/'.$request.'/export')->assertNotFound();
        $this->getJson(self::API.'/saved-searches')->assertOk()->assertJsonPath('meta.total', 0);
        $this->patchJson(self::API.'/saved-searches/'.$search, ['title' => 'Forbidden'])->assertNotFound();
        $this->deleteJson(self::API.'/saved-searches/'.$search)->assertNotFound();
    }

    public function test_privacy_export_streams_sent_messages_in_bounded_batches(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $thread = Conversation::factory()->create(['seeker_id' => $candidate->id, 'employer_id' => $employer->id]);
        $thread->messages()->create(['sender_id' => $employer->id, 'content' => 'Received message']);
        Message::query()->insert(array_map(fn (int $number) => [
            'conversation_id' => $thread->id, 'sender_id' => $candidate->id,
            'content' => "Sent message $number", 'created_at' => now(), 'updated_at' => now(),
        ], range(1, 205)));

        Sanctum::actingAs($candidate);
        $request = $this->postJson(self::API.'/privacy/requests', ['kind' => 'export'])->assertCreated()->json('data.id');
        CandidatePrivacyRequest::query()->where('id', $request)->update(['status' => 'approved']);
        $messageQueries = fn () => collect(DB::getQueryLog())->pluck('query')->filter(
            fn (string $query) => str_contains($query, 'from "messages"'),
        );

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $export = $this->get(self::API."/privacy/requests/$request/export")->assertDownload('jobboard-account.json');
            $this->assertCount(0, $messageQueries());
            $payload = json_decode($export->streamedContent(), true, flags: JSON_THROW_ON_ERROR);
            $queries = $messageQueries();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(205, $payload['messages_sent']);
        $this->assertSame('Sent message 1', $payload['messages_sent'][0]['content']);
        $this->assertSame('Sent message 205', $payload['messages_sent'][204]['content']);
        $this->assertSame(['conversation_id', 'content', 'created_at'], array_keys($payload['messages_sent'][0]));
        $this->assertCount(2, $queries);
        foreach ($queries as $query) {
            $this->assertStringContainsString('limit 200', $query);
        }
    }

    public function test_a_resume_grant_is_version_pinned_company_scoped_and_revocable(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        $employer = $this->employer();
        $foreign = $this->employer();
        Sanctum::actingAs($owner);
        $resume = $this->postJson(self::API.'/resumes', [
            'title' => 'Private CV', 'language' => 'en', 'visibility' => 'shared',
            'file' => $this->pdfUpload('granted.pdf'),
        ])->assertCreated()->json('data');
        $version = $resume['versions'][0]['id'];
        $grantUrl = self::API.'/resumes/'.$resume['id'].'/grants';
        $grant = $this->postJson($grantUrl, ['version_id' => $version, 'company_id' => $employer->company->id])
            ->assertCreated()->json('data.id');
        $this->postJson($grantUrl, ['version_id' => $version, 'company_id' => $employer->company->id])
            ->assertOk()->assertJsonPath('data.id', $grant);
        $this->postJson(self::API.'/resumes/'.$resume['id'].'/versions', [
            'file' => $this->pdfUpload('new.pdf'),
        ])->assertCreated();
        $list = '/api/v1/employer/candidates/'.$owner->id.'/resumes';
        $download = '/api/v1/employer/resume-grants/'.$grant.'/download';

        Sanctum::actingAs($foreign);
        $this->getJson($list)->assertExactJson(['data' => []]);
        $this->getJson($list.'?company_id='.$employer->company->id)->assertForbidden();
        $this->get($download)->assertNotFound();

        Sanctum::actingAs($employer);
        $this->getJson($list)->assertOk()->assertJsonPath('data.0.version', 1)->assertJsonMissingPath('data.0.path');
        $this->get($download)->assertDownload('granted.pdf');

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/privacy', ['hidden_company_ids' => [$employer->company->id]])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson($list)->assertExactJson(['data' => []]);
        $this->get($download)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/privacy', ['hidden_company_ids' => []])->assertOk();
        $this->deleteJson($grantUrl.'/'.$grant)->assertNoContent();
        Sanctum::actingAs($employer);
        $this->get($download)->assertNotFound();
    }

    public function test_employer_resume_grants_are_paged_after_company_and_candidate_restrictions(): void
    {
        $owner = $this->seeker();
        $other = $this->seeker();
        $employer = $this->employer();
        $foreign = $this->employer();
        $makeResume = fn ($candidate) => Resume::query()->create([
            'user_id' => $candidate->id, 'title' => 'Granted CV', 'language' => 'en', 'visibility' => 'discoverable',
        ]);
        $resume = $makeResume($owner);
        $ids = [];

        foreach (range(1, 51) as $number) {
            $version = $resume->versions()->create([
                'version' => $number, 'path' => 'fixture.pdf', 'original_name' => 'fixture.pdf', 'format' => 'pdf', 'size_bytes' => 100,
            ]);
            $ids[] = ResumeGrant::query()->create(['resume_version_id' => $version->id, 'company_id' => $employer->company->id])->id;
        }

        $otherVersion = $makeResume($other)->versions()->create([
            'version' => 1, 'path' => 'other.pdf', 'original_name' => 'other.pdf', 'format' => 'pdf', 'size_bytes' => 100,
        ]);
        ResumeGrant::query()->create(['resume_version_id' => $otherVersion->id, 'company_id' => $employer->company->id]);
        ResumeGrant::query()->create(['resume_version_id' => $version->id, 'company_id' => $foreign->company->id]);

        Sanctum::actingAs($employer);
        $list = '/api/v1/employer/candidates/'.$owner->id.'/resumes?company_id='.$employer->company->id;
        $first = $this->getJson($list)->assertOk()->assertJsonCount(50, 'data')->assertJsonMissingPath('meta');
        $this->assertSame(array_slice(array_reverse($ids), 0, 50), array_column($first->json('data'), 'id'));
        $this->assertStringContainsString('company_id='.$employer->company->id.'&page=2>; rel="next"', (string) $first->headers->get('Link'));
        $this->getJson($list.'&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids[0])->assertHeaderMissing('Link');
        $this->getJson($list.'&page=-1')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    private function pdfUpload(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, ReportFile::pdf([['Generated resume version', $name]]));
    }
}
