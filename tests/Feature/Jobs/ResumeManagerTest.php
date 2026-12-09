<?php

namespace Tests\Feature\Jobs;

use App\Models\User;
use App\Support\Candidates\ResumeDocument;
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

        $realPdf = ResumeDocument::toPdf(['name' => 'Candidate'], 'classic');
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

    private static function docx(bool $macro = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'resume-test-docx-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>PHP &amp; Laravel</w:t></w:r></w:p></w:body></w:document>');
        if ($macro) {
            $zip->addFromString('word/vbaProject.bin', 'macro');
        }
        $zip->close();
        $content = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('cv.docx', $content);
    }
}
