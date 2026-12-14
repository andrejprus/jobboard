<?php

namespace Tests\Feature\Media;

use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\Identity\DeviceTokenAbility;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\JobOffers\OfferStatus;
use App\Enums\Jobs\JobStatus;
use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Enums\Moderation\ModerationStatus;
use App\Http\Resources\Media\RecruitmentDocumentResource;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use App\Models\Media\RecruitmentDocument;
use App\Models\Settings\UserSetting;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\Users\User;
use App\Queries\Media\MediaAudit;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Queries\Media\Recruitment\RecruitmentDocuments;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Media\Recruitment\DocumentContent;
use Database\Seeders\LpkCatalogSeeder;
use Database\Seeders\RecruitmentDocumentsSeeder;
use Database\Seeders\Support\MediaFiles;
use Database\Seeders\Support\RecruitmentSamples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

final class RecruitmentDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $employer;

    private JobListing $job;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->employer = User::factory()->employer()->create(['email' => 'employer@example.com']);
        $this->company = Company::factory()->for($this->employer)->create();
        $this->job = JobListing::factory()->for($this->company)->published()->create(['title' => 'Product designer']);
    }

    private function endpoint(string $action, DocumentSubject $subject, int $owner, ?int $document = null): string
    {
        return route('auth.recruitment-documents.'.$action, array_filter(['subject' => $subject->value,
            'owner' => $owner, 'document' => $document]), false);
    }

    private function upload(string $url, DocumentPurpose $purpose, string $bytes, string $name = 'Portfolio review'): array
    {
        return $this->postJson($url, ['name' => $name, 'purpose' => $purpose->value,
            'file' => UploadedFile::fake()->createWithContent('portfolio.pdf', $bytes)])
            ->assertCreated()->assertJsonPath('data.name', $name)->assertJsonMissingPath('data.path')
            ->assertJsonMissingPath('data.subject_type')->assertJsonMissingPath('data.uploaded_by')
            ->assertJsonMissingPath('data.is_sample')->assertJsonPath('data.can_update', true)
            ->assertJsonPath('data.can_delete', true)->json('data');
    }

    public function test_private_crud_uses_a_bounded_list_and_protects_the_subject_on_each_download(): void
    {
        $url = $this->endpoint('index', DocumentSubject::Job, $this->job->id);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->employer)->getJson($url)->assertOk()->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.purposes', ['job_description', 'test_assignment', 'screening_questions']);
        $bytes = MediaFiles::pdf('Test', 'Product designer', 'Review the portfolio.');
        $data = $this->upload($url, DocumentPurpose::JobDescription, $bytes);
        $this->assertSame($data['id'], $this->upload($url, DocumentPurpose::JobDescription, $bytes)['id']);
        $document = $this->job->recruitmentDocuments()->sole();
        $this->assertTrue($document->subject->is($this->job));
        $this->assertSame($this->employer->id, $document->uploader->id);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $document->id)->assertJsonPath('meta.per_page', 12);
        $this->assertSame($bytes, $this->get($data['download_url'])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDownload('Portfolio review.pdf')->streamedContent());
        $other = JobListing::factory()->for($this->company)->published()->create();
        $this->getJson($this->endpoint('download', DocumentSubject::Job, $other->id, $document->id))->assertNotFound();
        $this->patchJson($url.'/'.$document->id, ['name' => 'Revised brief'])->assertOk()->assertJsonPath('data.name', 'Revised brief');
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.name', 'Revised brief');
        $this->actingAs(User::factory()->employer()->create())->getJson($data['download_url'])->assertForbidden();
        $this->deleteJson($url.'/'.$document->id)->assertForbidden();
        $this->actingAs($this->employer)->deleteJson($url.'/'.$document->id)->assertNoContent();
        $this->getJson($data['download_url'])->assertNotFound();
        $this->assertDatabaseCount(RecruitmentDocument::class, 0);
        Storage::disk('local')->assertMissing($document->path);
    }

    public function test_document_migration_can_be_reversed_and_reapplied_without_changing_existing_owners(): void
    {
        $migration = require database_path('migrations/2026_12_28_000015_create_recruitment_documents.php');
        $migration->down();
        $this->assertFalse(Schema::hasTable((new RecruitmentDocument)->getTable()));
        $this->assertSame($this->company->id, $this->job->refresh()->company_id);
        $migration->up();
        $this->assertTrue(Schema::hasTable((new RecruitmentDocument)->getTable()));
        $this->assertSame($this->employer->id, $this->company->refresh()->user_id);
        $this->assertCount(0, $this->job->recruitmentDocuments);
    }

    public function test_policy_works_through_laravel_gate_without_a_preloaded_list_and_checks_the_original_binding(): void
    {
        $description = RecruitmentDocument::factory()->forJob($this->job)->create();
        $internal = RecruitmentDocument::factory()->forJob($this->job)->create(['purpose' => DocumentPurpose::ScreeningQuestions]);
        $other = User::factory()->employer()->create();
        $this->assertTrue(Gate::forUser(null)->allows('view', $description));
        $this->assertFalse(Gate::forUser(null)->allows('view', $internal));
        $this->assertTrue($this->employer->can('update', $internal));
        $this->assertFalse($other->can('view', $internal));
        $this->assertFalse($other->can('delete', $internal));
        $this->job->forceFill(['status' => JobStatus::Closed])->save();
        $this->assertFalse(Gate::forUser(null)->allows('view', $description));
        $description->forceFill(['job_id' => null])->save();
        $this->assertFalse($this->employer->can('view', $description));
        $this->actingAs($this->employer)->getJson($this->endpoint('download', DocumentSubject::Job, $this->job->id, $description->id))->assertNotFound();
    }

    public function test_public_index_and_direct_urls_only_survive_while_the_job_is_published_and_active(): void
    {
        $description = RecruitmentDocument::factory()->forJob($this->job)->create();
        $test = RecruitmentDocument::factory()->forJob($this->job)->create(['purpose' => DocumentPurpose::TestAssignment]);
        $internal = RecruitmentDocument::factory()->forJob($this->job)->create(['purpose' => DocumentPurpose::ScreeningQuestions]);
        $public = route('audience.public.recruitment-documents.index', ['owner' => $this->job->id], false);
        $page = $this->getJson($public)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $test->id)->assertJsonPath('data.1.id', $description->id)
            ->assertJsonPath('meta.purposes', [])->assertJsonPath('data.0.can_update', false)
            ->assertJsonPath('data.0.can_delete', false)->assertJsonMissingPath('data.0.company_id')
            ->assertJsonMissingPath('data.0.path')->assertJsonMissingPath('data.0.sha256');
        $download = $page->json('data.1.download_url');
        $this->get($download)->assertOk();
        $this->getJson($public.'/'.$internal->id.'/download')->assertNotFound();
        $this->getJson($public.'?include=subject')->assertUnprocessable();
        foreach ([
            ['is_draft' => true], ['status' => JobStatus::Closed], ['published_at' => null],
            ['published_at' => now()->addDay()], ['closed_at' => now()], ['paused_at' => now()],
            ['archived_at' => now()], ['expires_at' => now()->subSecond()], ['moderation_status' => ModerationStatus::Hidden],
        ] as $override) {
            $original = $this->job->only(array_keys($override));
            $this->job->forceFill($override)->save();
            $this->getJson($public)->assertNotFound();
            $this->getJson($download)->assertNotFound();
            $this->job->forceFill($original)->save();
        }
        $this->get($download)->assertOk();
        $this->job->jobFormDetails()->create(['data' => ['conditions' => ['application_deadline' => now()->subDay()->toIso8601String()]]]);
        $this->getJson($download)->assertNotFound();
        $this->job->jobFormDetails()->delete();
        $this->employer->forceFill(['blocked_at' => now()])->save();
        $this->getJson($public)->assertNotFound();
        $this->getJson($download)->assertNotFound();
    }

    public function test_new_upload_rejects_mime_spoofs_active_content_invalid_metadata_and_purpose_changes(): void
    {
        $url = $this->endpoint('store', DocumentSubject::Job, $this->job->id);
        $this->actingAs($this->employer);
        $pdf = MediaFiles::pdf('Test', 'Sample', 'Brief');
        $name = ['name' => 'Brief', 'purpose' => DocumentPurpose::JobDescription->value];
        foreach ([
            UploadedFile::fake()->createWithContent('job.pdf', '<html>Not a PDF</html>'),
            UploadedFile::fake()->createWithContent('job.pdf', "%PDF-1.6\n%%EOF"),
            UploadedFile::fake()->createWithContent('job.pdf', str_replace('%%EOF', "/OpenAction\n%%EOF", $pdf)),
            UploadedFile::fake()->createWithContent('job.json', $pdf),
            UploadedFile::fake()->create('job.pdf', 5121, 'application/pdf'),
        ] as $file) {
            $this->postJson($url, [...$name, 'file' => $file])->assertUnprocessable()->assertJsonValidationErrors('file');
        }
        $payload = [...$name, 'file' => UploadedFile::fake()->createWithContent('job.pdf', $pdf)];
        $this->postJson($url, [...$payload, 'name' => '../new', 'path' => 'outside', 'is_sample' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'path', 'is_sample']);
        $this->postJson($url, [...$payload, 'purpose' => 'cover_letter'])->assertForbidden();
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $item = $this->upload($url, DocumentPurpose::JobDescription, $pdf);
        $this->patchJson($url.'/'.$item['id'], ['name' => 'New', 'purpose' => 'screening_questions', 'file' => $payload['file']])
            ->assertUnprocessable()->assertJsonValidationErrors(['purpose', 'file']);
        $this->postJson($url, [...$payload, 'name' => 'Different name'])->assertConflict();
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $document = RecruitmentDocument::query()->sole();
        Storage::disk('local')->put($document->path, str_repeat('x', $document->size_bytes));
        $this->getJson($item['download_url'])->assertNotFound();
        Storage::disk('local')->put('outside.pdf', $pdf);
        $document->forceFill(['path' => 'outside.pdf'])->save();
        $this->getJson($item['download_url'])->assertNotFound();
        $this->deleteJson($url.'/'.$item['id'])->assertNoContent();
        Storage::disk('local')->assertExists('outside.pdf');
    }

    public function test_candidate_owns_application_documents_but_cannot_read_other_applications_or_internal_work(): void
    {
        $candidate = User::factory()->seeker()->create();
        $application = Application::factory()->for($candidate)->for($this->job, 'job')->create();
        $url = $this->endpoint('store', DocumentSubject::Application, $application->id);
        $this->actingAs($candidate);
        $letter = $this->upload($url, DocumentPurpose::CoverLetter, MediaFiles::pdf('Test', 'Cover letter', 'Application'));
        $this->getJson($url)->assertOk()->assertJsonPath('meta.purposes', ['cover_letter', 'screening_answers']);
        $this->getJson($letter['download_url'])->assertOk();
        $this->getJson($url.'?company_id='.$this->company->id)->assertForbidden();
        $this->actingAs(User::factory()->seeker()->create())->getJson($letter['download_url'])->assertNotFound();
        $this->actingAs($this->employer)->getJson($url)->assertOk()->assertJsonPath('meta.purposes', [])
            ->assertJsonPath('data.0.can_delete', false)->assertJsonMissingPath('data.0.resume_path');
        $this->getJson($letter['download_url'])->assertOk();
        $this->patchJson($url.'/'.$letter['id'], ['name' => 'Edited'])->assertForbidden();
        $this->deleteJson($url.'/'.$letter['id'])->assertForbidden();
        $application->forceFill(['withdrawn_at' => now()])->save();
        $this->getJson($letter['download_url'])->assertNotFound();
        $this->actingAs($candidate)->getJson($url)->assertOk()->assertJsonPath('meta.purposes', []);
        $this->patchJson($url.'/'.$letter['id'], ['name' => 'Edited'])->assertForbidden();
    }

    public function test_interviews_offers_and_internal_documents_are_rechecked_for_both_sides(): void
    {
        $candidate = User::factory()->seeker()->create(['email' => 'seeker@example.com']);
        $application = Application::factory()->for($candidate)->for($this->job, 'job')->create();
        $interview = RecruitmentInterview::factory()->for($application)->create();
        $offer = RecruitmentOffer::factory()->for($application)->create();
        $this->seed(RecruitmentDocumentsSeeder::class);
        $interviewUrl = $this->endpoint('index', DocumentSubject::Interview, $interview->id);
        $offerUrl = $this->endpoint('index', DocumentSubject::Offer, $offer->id);
        $this->actingAs($this->employer)->getJson($interviewUrl)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($offerUrl)->assertOk()->assertJsonCount(1, 'data');
        $internal = $interview->recruitmentDocuments()->where('purpose', DocumentPurpose::InterviewPrep)->sole();
        $this->actingAs($candidate);
        $instructions = $this->getJson($interviewUrl)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.purpose', 'interview_instructions')->assertJsonPath('meta.purposes', [])
            ->json('data.0.download_url');
        $this->getJson($instructions)->assertOk();
        $this->getJson($interviewUrl.'/'.$internal->id.'/download')->assertNotFound();
        $this->getJson($offerUrl)->assertNotFound();
        $offer->forceFill(['status' => OfferStatus::Sent, 'sent_at' => now()])->save();
        $sent = $this->getJson($offerUrl)->assertOk()->assertJsonPath('data.0.can_update', false)->json('data.0.download_url');
        $this->getJson($sent)->assertOk();
        $this->actingAs(User::factory()->seeker()->create())->getJson($sent)->assertNotFound();
        $this->getJson($instructions)->assertNotFound();
        $this->actingAs($candidate);
        $interview->forceFill(['status' => InterviewStatus::Cancelled])->save();
        $this->getJson($instructions)->assertNotFound();
        foreach ([DocumentSubject::Task, DocumentSubject::Scorecard, DocumentSubject::TalentEntry, DocumentSubject::Report] as $subject) {
            $document = RecruitmentDocument::query()->where('purpose', $subject->purposes()[0])->firstOrFail();
            $url = $this->endpoint('download', $subject, $document->subject_id, $document->id);
            $this->getJson($url)->assertForbidden();
            $this->actingAs($this->employer)->getJson($url)->assertOk();
            $this->actingAs($candidate);
        }
        $application->forceFill(['withdrawn_at' => now()])->save();
        $this->getJson($sent)->assertNotFound();
        $this->actingAs($this->employer)->getJson($sent)->assertNotFound();
        $this->getJson($interviewUrl)->assertNotFound();
    }

    public function test_team_assignment_token_abilities_and_membership_are_required_for_downloads_and_edits(): void
    {
        $document = RecruitmentDocument::factory()->forJob($this->job)->create(['purpose' => DocumentPurpose::ScreeningQuestions]);
        $url = $this->endpoint('index', DocumentSubject::Job, $this->job->id);
        $download = $url.'/'.$document->id.'/download';
        $token = $this->employer->createToken('Read only', [DeviceTokenAbility::EmployerRead->value])->plainTextToken;
        $this->withToken($token)->getJson($download)->assertOk();
        $this->withToken($token)->patchJson($url.'/'.$document->id, ['name' => 'Denied'])->assertForbidden();
        $this->withoutToken();
        $recruiter = User::factory()->employer()->create();
        $member = CompanyMember::factory()->for($this->company)->for($recruiter)->create(['role' => TeamMemberRole::Recruiter]);
        $this->actingAs($recruiter)->getJson($download)->assertNotFound();
        $member->jobs()->attach($this->job);
        $this->getJson($download)->assertOk();
        $this->patchJson($url.'/'.$document->id, ['name' => 'Approved'])->assertOk();
        $other = Company::factory()->for($recruiter)->create();
        $this->getJson($download.'?company_id='.$other->id)->assertNotFound();
        $selected = $download.'?company_id='.$this->company->id;
        $member->update(['role' => TeamMemberRole::Viewer]);
        $this->getJson($selected)->assertNotFound();
        $this->getJson($url.'?company_id='.$this->company->id)->assertOk()->assertJsonPath('meta.purposes', []);
        $member->update(['role' => TeamMemberRole::Recruiter]);
        $this->getJson($selected)->assertOk();
        $member->update(['membership_status' => CompanyMembershipStatus::Suspended]);
        $this->getJson($selected)->assertForbidden();
        $this->deleteJson($url.'/'.$document->id.'?company_id='.$this->company->id)->assertForbidden();
        $this->assertSame('Approved', $document->refresh()->name);
    }

    public function test_talent_notes_do_not_expose_resume_paths_and_respect_visibility_and_retention(): void
    {
        $candidate = User::factory()->seeker()->create(['email' => 'seeker@example.com']);
        $application = Application::factory()->for($candidate)->for($this->job, 'job')->create();
        $this->seed(RecruitmentDocumentsSeeder::class);
        $entry = RecruitmentTalentEntry::query()->whereBelongsTo($application)->sole();
        $url = $this->endpoint('index', DocumentSubject::TalentEntry, $entry->id);
        $download = $this->actingAs($this->employer)->getJson($url)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.resume_path')->assertJsonMissingPath('data.0.application_id')
            ->assertJsonMissingPath('data.0.candidate_id')->assertJsonMissingPath('data.0.subject')->json('data.0.download_url');
        $this->getJson($download)->assertOk();
        $settings = UserSetting::factory()->for($candidate)->create(['data' => ['profile_visibility' => false]]);
        $this->getJson($download)->assertNotFound();
        $settings->forceFill(['data' => ['profile_visibility' => true]])->save();
        $this->getJson($download)->assertOk();
        $entry->forceFill(['retain_until' => now()->subMinute()])->save();
        $this->getJson($download)->assertNotFound();
        $this->getJson($url)->assertNotFound();
    }

    public function test_paginated_documents_are_scoped_before_serialisation_and_never_query_from_resources(): void
    {
        $url = $this->endpoint('index', DocumentSubject::Job, $this->job->id);
        $this->actingAs($this->employer);
        $bytes = MediaFiles::pdf('Test', 'Product designer', 'Review the portfolio.');
        foreach (range(1, 13) as $index) {
            $this->upload($url, DocumentPurpose::JobDescription, $bytes.str_repeat("\n", $index), 'Review '.$index);
        }
        $this->getJson($url)->assertOk()->assertJsonCount(12, 'data')
            ->assertJsonPath('data.0.name', 'Review 13')->assertJsonPath('meta.total', 13)->assertJsonPath('meta.last_page', 2);
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Review 1');
        $this->getJson($url.'?page=0')->assertUnprocessable();
        $scope = app(DocumentAccess::class)->resolve($this->employer, DocumentSubject::Job, $this->job->id, $this->company->id);
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $page = app(RecruitmentDocuments::class)->page($this->employer, $scope, 1);
        $this->assertSame(2, $queries);
        $queries = 0;
        RecruitmentDocumentResource::collection($page)->response()->getContent();
        $this->assertSame(0, $queries);
    }

    public function test_reseed_repairs_a_missing_sample_and_preserves_user_edits_and_deletions(): void
    {
        $this->seed(RecruitmentDocumentsSeeder::class);
        $jobUrl = $this->endpoint('index', DocumentSubject::Job, $this->job->id);
        $rows = $this->job->recruitmentDocuments()->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->actingAs($this->employer);
        $this->patchJson($jobUrl.'/'.$rows[0]->id, ['name' => 'Employer edit'])->assertOk();
        $this->deleteJson($jobUrl.'/'.$rows[1]->id)->assertNoContent();
        $disk = Storage::disk('local');
        $disk->delete($rows[2]->path);
        $this->seed(RecruitmentDocumentsSeeder::class);
        $this->getJson($jobUrl)->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame('Employer edit', $rows[0]->refresh()->name);
        $this->assertSoftDeleted($rows[1]);
        $disk->assertMissing($rows[1]->path);
        $disk->assertExists($rows[2]->refresh()->path);
        $this->assertSame($rows[2]->sha256, hash_file('sha256', $disk->path($rows[2]->path)));
        $this->assertCount(6, $disk->allFiles());
    }

    public function test_production_blocks_forced_seeding_and_honours_the_same_access_for_both_documents(): void
    {
        $sample = RecruitmentDocument::factory()->forJob($this->job)->create();
        $url = $this->endpoint('store', DocumentSubject::Job, $this->job->id);
        $public = route('audience.public.recruitment-documents.index', ['owner' => $this->job->id], false);
        $this->actingAs($this->employer);
        $normal = $this->upload($url, DocumentPurpose::TestAssignment, MediaFiles::pdf('Test', 'Exercise', 'Complete the exercise.'));
        $this->app->detectEnvironment(static fn () => 'production');
        $this->artisan('db:seed', ['--class' => RecruitmentDocumentsSeeder::class, '--force' => true])->assertSuccessful();
        $this->assertDatabaseCount(RecruitmentDocument::class, 2);
        $this->assertCount(2, Storage::disk('local')->allFiles());
        foreach ([$url, $public] as $base) {
            $this->getJson($base)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.id', $normal['id']);
            $this->getJson($base.'/'.$sample->id.'/download')->assertOk();
            $this->getJson($base.'/'.$normal['id'].'/download')->assertOk();
        }
    }

    public function test_sample_content_prefers_the_current_profession_branch_and_only_marks_source_occupations_as_lpk(): void
    {
        $this->seed(LpkCatalogSeeder::class);
        $profession = ReferenceEntry::query()->fromLpk()->where('code', '251203')->sole();
        $details = $this->job->jobFormDetails()->create(['data' => [
            'profession_id' => $profession->id, 'subcategory_id' => $profession->parent_id,
        ]]);
        $load = fn () => RecruitmentSamples::occupation(JobListing::query()->with(RecruitmentSamples::relations())->findOrFail($this->job->id));
        [$label, $category] = $load();
        $this->assertSame('technology', $category);
        $this->assertStringContainsString('LPK 251203', $label);
        $custom = app(ReferenceCatalog::class)->write('professions', null, ['name' => 'Interface research lead', 'parent_id' => $profession->parent_id]);
        $details->update(['data' => ['profession_id' => $custom->id, 'subcategory_id' => $profession->parent_id]]);
        [$label, $category] = $load();
        $this->assertSame('technology', $category);
        $this->assertStringContainsString('Interface research lead', $label);
        $this->assertStringNotContainsString('LPK', $label);
        $details->update(['data' => []]);
        [$label] = $load();
        $this->assertStringContainsString($this->job->title, $label);
    }

    public function test_unified_audit_detects_lost_invalid_exposed_and_misbound_documents_without_disclosing_contents(): void
    {
        Storage::fake('public');
        $item = RecruitmentDocument::factory()->forJob($this->job)->create();
        $check = fn (): array => app(MediaAudit::class)->inspect();
        $report = $check();
        $this->assertSame(1, $report['counts']['recruitment_document'] ?? 0);
        $this->assertSame([], $report['invalid']);
        $this->assertSame(0, $report['relationships']['orphans']);
        $this->assertArrayHasKey('avatars', $report);
        $this->artisan('media:audit')->assertSuccessful();
        $this->artisan('media:validate')->assertSuccessful();
        $id = ['type' => 'recruitment_document', 'id' => $item->id];
        $disk = Storage::disk('local');
        Storage::disk('public')->put($item->path, 'Unrelated public file with matching path');
        $report = $check();
        $this->assertSame([$id], $report['non_private']);
        $this->assertStringNotContainsString($item->path, json_encode($report, JSON_THROW_ON_ERROR));
        $this->artisan('media:permissions')->assertFailed();
        Storage::disk('public')->delete($item->path);
        $disk->put($item->path, 'Invalid file');
        $this->assertSame([$id], $check()['invalid']);
        $this->artisan('media:validate')->assertFailed();
        $disk->delete($item->path);
        $this->assertSame([$id], $check()['missing']);
        $this->artisan('media:missing')->assertFailed();
        $item->forceFill(['subject_id' => JobListing::factory()->published()->create()->id])->save();
        $this->assertSame(1, $check()['relationships']['orphans']);
        $this->artisan('media:relationships')->assertFailed();
        $item->delete();
        $this->artisan('media:audit')->assertSuccessful();
    }

    public function test_seed_samples_bind_to_real_objects_are_private_and_replay_without_changes(): void
    {
        $candidate = User::factory()->seeker()->create(['email' => 'seeker@example.com']);
        $application = Application::factory()->for($candidate)->for($this->job, 'job')->create();
        RecruitmentInterview::factory()->for($application)->create();
        RecruitmentOffer::factory()->for($application)->create();
        $real = JobListing::factory()->published()->create();
        Application::factory()->for($this->job, 'job')->create();
        $this->seed(RecruitmentDocumentsSeeder::class);
        $rows = RecruitmentDocument::query()->with('subject')->orderBy('id')->get();
        $this->assertCount(15, $rows);
        $this->assertCount(0, $real->recruitmentDocuments);
        $this->assertSame([$candidate->id], $rows->pluck('candidate_id')->filter()->unique()->values()->all());
        $this->assertEqualsCanonicalizing(DocumentPurpose::cases(), $rows->pluck('purpose')->uniqueStrict()->values()->all());
        $disk = Storage::disk('local');
        $this->assertCount(15, $disk->allFiles());
        $report = app(MediaAudit::class)->inspect();
        $this->assertSame(15, $report['counts']['recruitment_document'] ?? 0);
        $this->assertSame([], $report['invalid']);
        $this->assertSame(0, $report['relationships']['orphans']);
        foreach ($rows as $item) {
            $this->assertNotNull($item->subject);
            $this->assertStringContainsString('RECRUITMENT', $item->name);
            $this->assertSame($item->size_bytes, $disk->size($item->path));
            $this->assertSame($item->sha256, hash_file('sha256', $disk->path($item->path)));
            $bytes = $disk->get($item->path);
            switch ($item->mime) {
                case DocumentContent::PDF:
                    $this->assertStringStartsWith('%PDF-', $bytes);
                    break;
                case DocumentContent::CSV:
                    $this->assertStringContainsString('RECRUITMENT', $bytes);
                    $this->assertStringContainsString('applications",2', $bytes);
                    break;
                case DocumentContent::JSON:
                    $this->assertSame('RECRUITMENT', json_decode($bytes, true, flags: JSON_THROW_ON_ERROR)['document']);
                    break;
                case DocumentContent::XLSX:
                    $archive = new ZipArchive;
                    $this->assertTrue($archive->open($disk->path($item->path), ZipArchive::CHECKCONS | ZipArchive::RDONLY));
                    $this->assertStringContainsString('RECRUITMENT', $archive->getFromName('xl/worksheets/sheet1.xml'));
                    $archive->close();
                    break;
                default:
                    $this->fail('Unexpected MIME');
            }
        }
        $this->seed(RecruitmentDocumentsSeeder::class);
        $this->assertSame($rows->pluck('sha256', 'id')->all(), RecruitmentDocument::query()->orderBy('id')->pluck('sha256', 'id')->all());
        $this->assertCount(15, $disk->allFiles());
        $this->assertSame($application->resume_path, $application->refresh()->resume_path);
    }
}
