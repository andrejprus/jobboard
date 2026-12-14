<?php

namespace Tests\Feature\Jobs;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Resumes\ResumeTemplate;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Services\JobCategories\LpkDataset;
use App\Services\Notifications\CandidateActivity;
use App\Services\Reports\ReportFile;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class ResumeManagerTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/resumes';

    public function test_independent_resumes_persist_beyond_a_page_of_results(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        Sanctum::actingAs($owner);
        foreach (range(1, 31) as $number) {
            $this->postJson(self::API, [
                'title' => 'Profile '.$number, 'language' => 'en', 'template' => 'classic',
                'content' => ['name' => 'Test candidate', 'summary' => 'Specialisation '.$number],
            ])->assertCreated()->assertJsonPath('data.title', 'Profile '.$number);
        }
        self::assertSame(31, Resume::query()->where('user_id', $owner->id)->has('versions')->count());
    }

    public function test_candidate_can_preview_an_unsaved_pdf_with_languages_and_certifications(): void
    {
        Storage::fake('local');
        $draft = [
            'language' => 'lt', 'template' => 'classic',
            'content' => ['name' => 'Aistė Petrauskė', 'languages' => 'English C1', 'certifications' => 'Accessibility certificate'],
        ];
        $this->postJson(self::API.'/preview', $draft)->assertUnauthorized();
        Sanctum::actingAs($this->seeker());

        $preview = $this->postJson(self::API.'/preview', $draft)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'inline; filename="resume.pdf"');
        $this->assertStringStartsWith('%PDF-', $preview->getContent());
        $this->assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        $this->assertDatabaseCount(Resume::class, 0);
        Storage::disk('local')->assertDirectoryEmpty('/');
        $this->postJson(self::API.'/preview', ['content' => ['name' => 'Aistė', 'languages' => str_repeat('a', 4001)]] + $draft)
            ->assertUnprocessable()->assertJsonValidationErrors(['content.languages']);
        $this->postJson(self::API.'/preview', ['language' => 'zzz'] + $draft)
            ->assertUnprocessable()->assertJsonValidationErrors(['language']);
        $this->postJson(self::API, ['title' => 'Research CV', 'language' => 'zzz'] + $draft)
            ->assertUnprocessable()->assertJsonValidationErrors(['language']);

        $saved = $this->postJson(self::API, ['title' => 'Research CV'] + $draft)->assertCreated()
            ->assertJsonPath('data.versions.0.content.languages', 'English C1')
            ->assertJsonPath('data.versions.0.content.certifications', 'Accessibility certificate')->json('data');
        $html = $this->get($saved['versions'][0]['preview_url'])->assertOk()->streamedContent();
        $this->assertStringContainsString('English C1', $html);
        $this->assertStringContainsString('Accessibility certificate', $html);
    }

    public function test_owner_can_export_a_builder_version_and_replace_the_default(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Sanctum::actingAs(User::factory()->create(['role' => 'seeker']));

        $built = $this->postJson(self::API, [
            'title' => 'Backend Developer', 'language' => 'en', 'template' => 'compact',
            'content' => ['name' => 'Анна Simonaitė', 'summary' => 'PHP and Laravel'],
        ])->assertCreated()->assertJsonPath('data.is_default', true)->json('data');
        $pdf = $this->get($built['versions'][0]['pdf_url'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload('resume.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $document = $this->post(self::API, [
            'title' => str_repeat('A', 150), 'language' => 'en', 'visibility' => 'applications_only', 'is_default' => true,
            'file' => UploadedFile::fake()->createWithContent('cv.pdf', $pdf->getContent()),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.is_default', true)
            ->assertJsonPath('data.visibility', 'applications_only')->json('data');
        Storage::disk('public')->assertDirectoryEmpty('/');
        $this->getJson(self::API)->assertJsonPath('data.1.is_default', false);
        $this->deleteJson(self::API.'/'.$document['id'])->assertNoContent();
        $this->getJson(self::API)->assertJsonPath('data.0.is_default', true);

        Sanctum::actingAs(User::factory()->create(['role' => 'seeker']));
        $this->get($built['versions'][0]['pdf_url'])->assertNotFound();
    }

    public function test_built_versions_keep_their_document_language_after_metadata_changes(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $built = $this->postJson(self::API, [
            'title' => 'Tyrėja', 'language' => 'lt', 'template' => 'classic',
            'content' => ['name' => 'Aistė Petrauskė', 'summary' => 'Sistemų tyrimai'],
        ])->assertCreated()->assertJsonPath('data.versions.0.language', 'lt')->json('data');
        $version = $built['versions'][0];
        $this->patchJson(self::API.'/'.$built['id'], ['language' => 'en'])->assertOk();
        $html = $this->get($version['preview_url'])->assertOk()->streamedContent();
        $this->assertStringContainsString('lang="lt"', $html);
        $this->assertStringContainsString('<h2>Profilis</h2>', $html);
        $this->get($version['pdf_url'])->assertDownload('resume.pdf');

        $next = $this->postJson(self::API.'/'.$built['id'].'/versions', [
            'content' => ['name' => 'Aistė Petrauskė', 'summary' => 'Research'], 'template' => 'compact',
        ])->assertCreated()->assertJsonPath('data.versions.0.language', 'en')->json('data.versions.0');
        $this->assertStringContainsString('<h2>Profile</h2>', $this->get($next['preview_url'])->assertOk()->streamedContent());
    }

    public function test_access_history_pages_are_owner_scoped_and_do_not_expose_actor_ids(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($owner);
        $resume = $this->postJson(self::API, [
            'title' => 'Engineer', 'language' => 'en', 'template' => 'classic', 'content' => ['name' => 'Engineer'],
        ])->assertCreated()->json('data');
        $version = $resume['versions'][0]['id'];
        for ($entry = 0; $entry < 24; $entry++) {
            CandidateActivity::record($owner, $entry % 2 === 0 ? CandidateActivityKind::ResumeDownload : CandidateActivityKind::ResumeView, $employer, $employer->company, $version);
        }
        CandidateActivity::record($owner, CandidateActivityKind::ProfileView, $employer, $employer->company, $version);
        $path = self::API.'/'.$resume['id'].'/versions/'.$version.'/access-history';
        $first = $this->getJson($path)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(20, 'data')->assertJsonPath('data.0.company', $employer->company->name)
            ->assertJsonPath('data.0.kind', 'resume_view')->assertJsonMissingPath('data.0.actor_id');
        $next = $this->getJson($path.'?cursor='.$first->json('next_cursor'))->assertOk()
            ->assertJsonCount(4, 'data')->assertJsonPath('next_cursor', null);
        $this->assertGreaterThan($next->json('data.0.id'), $first->json('data.19.id'));
        $this->getJson($path.'?cursor=invalid')->assertUnprocessable();
        Sanctum::actingAs($this->seeker());
        $this->getJson($path)->assertNotFound();
    }

    public function test_real_docx_is_text_previewed_while_invalid_documents_are_refused(): void
    {
        Storage::fake('local');
        Sanctum::actingAs(User::factory()->create(['role' => 'seeker']));
        $metadata = ['title' => 'Document', 'language' => 'en'];
        $headers = ['Accept' => 'application/json'];

        $file = self::docx();
        $uploaded = $this->post(self::API, [...$metadata, 'file' => $file], $headers)
            ->assertCreated()->assertJsonPath('data.versions.0.format', 'docx')->json('data');
        $this->get($uploaded['versions'][0]['preview_url'])->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertSee('PHP & Laravel');
        $this->get($uploaded['versions'][0]['download_url'])->assertDownload('cv.docx');

        $realPdf = ResumeDocument::toPdf(['name' => 'Candidate'], ResumeTemplate::Classic);
        $this->post(self::API, [...$metadata, 'file' => UploadedFile::fake()
            ->createWithContent('cv.pdf', ReportFile::pdf([['PHP/JS and SQL']]))], $headers)->assertCreated();
        foreach ([
            UploadedFile::fake()->createWithContent('cv.pdf', "%PDF-1.7\nFake content"),
            UploadedFile::fake()->createWithContent('cv.docx', $realPdf),
            UploadedFile::fake()->createWithContent('cv.pdf', str_replace('%%EOF', '/OpenAction 1 0 R %%EOF', $realPdf)),
            self::docx(true),
        ] as $invalid) {
            $this->post(self::API, [...$metadata, 'file' => $invalid], $headers)
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }
    }

    public function test_a_docx_version_can_add_a_profession_without_changing_the_original_file_or_legacy_version(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $headers = ['Accept' => 'application/json'];
        $original = self::docx();
        $originalBytes = $original->get();
        $legacy = $this->post(self::API, ['title' => 'Existing CV', 'language' => 'lt', 'file' => $original], $headers)
            ->assertCreated()->json('data');
        app(ImportLpkCatalog::class)->run(LpkDataset::read(['lt', 'en', 'ru']));
        $file = self::docx();
        $bytes = $file->get();
        $version = $this->post(self::API.'/'.$legacy['id'].'/versions', ['file' => $file, 'profession_code' => '251203'], $headers)
            ->assertCreated()->assertJsonPath('data.versions.0.subcategory_code', '2512')
            ->assertJsonPath('data.versions.0.occupation_label', 'Software developer')
            ->assertJsonPath('data.versions.0.content', null)->assertJsonPath('data.versions.0.pdf_url', null)
            ->assertJsonPath('data.versions.1.id', $legacy['versions'][0]['id'])
            ->assertJsonPath('data.versions.1.profession_code', null)->json('data.versions.0');
        $this->get($version['preview_url'])->assertOk()->assertSee('PHP & Laravel')->assertDontSee('251203');
        self::assertSame($bytes, $this->get($version['download_url'])->assertDownload('cv.docx')->streamedContent());
        self::assertSame($originalBytes, $this->get($legacy['versions'][0]['download_url'])->assertDownload('cv.docx')->streamedContent());
    }

    public function test_application_contract_preserves_answers_without_inventing_a_resume(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'seeker']));
        $job = JobListing::factory()->create([
            'screening_questions' => [
                ['id' => 'weekends', 'label' => 'Can you work on weekends?', 'type' => 'boolean', 'required' => true],
                ['id' => 'tools', 'label' => 'Which tools have you used?', 'type' => 'multiple', 'required' => true, 'choices' => ['PHP', 'SQLite']],
            ],
        ]);
        $details = JobFormDetails::create(['job_id' => $job->id, 'data' => [
            'application' => ['method' => 'internal', 'resume_required' => false, 'cover_letter_required' => true],
        ]]);
        $url = '/api/v1/candidate/jobs/'.$job->id.'/apply';
        $answers = ['weekends' => false, 'tools' => ['SQLite', 'PHP']];

        $this->getJson('/api/v1/public/jobs/'.$job->slug)
            ->assertOk()->assertJsonPath('data.form.application.resume_required', false)
            ->assertJsonPath('data.screening_questions.0.type', 'boolean');

        $this->postJson($url, ['screening_key' => $job->screeningKey(), 'screening_answers' => $answers])
            ->assertUnprocessable()->assertJsonValidationErrors('cover_letter');
        $this->postJson($url, ['cover_letter' => 'Available in February', 'screening_key' => $job->screeningKey(),
            'screening_answers' => ['weekends' => 'maybe', 'tools' => ['PHP', 'Unsupported']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['screening_answers.weekends', 'screening_answers.tools']);

        $sent = $this->postJson($url, ['cover_letter' => 'Available in February', 'screening_key' => $job->screeningKey(), 'screening_answers' => $answers])
            ->assertCreated()->assertJsonPath('application.answers.0.answer', false)
            ->assertJsonPath('application.answers.1.answer', ['SQLite', 'PHP'])->json('application.id');
        $this->get('/api/v1/candidate/applications/'.$sent.'/resume')->assertNotFound();

        $candidate = auth()->user();
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/applications')->assertOk()->assertJsonPath('data.0.has_resume', false);
        Sanctum::actingAs($candidate);
        $details->update(['data' => ['application' => ['method' => 'external', 'external_url' => 'https://example.test/jobs/123']]]);
        $this->postJson($url)->assertUnprocessable()->assertJsonPath('message', 'This vacancy accepts applications on the employer’s website.');
    }

    public function test_extending_a_structured_vacancy_updates_the_deadline_and_restores_applications(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create(['expires_at' => now()->subDay()]);
        JobFormDetails::create(['job_id' => $job->id, 'data' => [
            'conditions' => ['application_deadline' => now()->subDay()->toDateString()],
            'application' => ['method' => 'internal', 'resume_required' => false],
        ]]);
        $url = '/api/v1/candidate/jobs/'.$job->id.'/apply';

        Sanctum::actingAs($candidate);
        $this->postJson($url)->assertUnprocessable();
        Sanctum::actingAs($employer);
        $expiry = now()->addDays(3);
        $this->postJson('/api/v1/employer/jobs/'.$job->id.'/actions', ['action' => 'extend', 'expires_at' => $expiry->toISOString()])
            ->assertOk();
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/public/jobs/'.$job->slug)
            ->assertOk()->assertJsonPath('data.form.conditions.application_deadline', $expiry->toDateString());
        $this->postJson($url)->assertCreated();
    }

    private static function docx(bool $macro = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'resume-test-docx-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>PHP &amp; Laravel</w:t></w:r></w:p></w:body></w:document>');
        $zip->addFromString('word/_rels/document.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink" Target="mailto:resume@example.test" TargetMode="External"/></Relationships>');
        if ($macro) {
            $zip->addFromString('word/vbaProject.bin', 'macro');
        }
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('cv.docx', $content);
    }
}
