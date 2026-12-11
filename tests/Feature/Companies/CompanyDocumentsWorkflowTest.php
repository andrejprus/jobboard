<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyDocumentsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_registration_documents_cannot_be_published_or_read_across_companies(): void
    {
        Storage::fake('local');
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $path = '/api/v1/employer/company/documents';
        Sanctum::actingAs($owner);

        $data = ['title' => 'Demo registration', 'type' => 'registration_document', 'visibility' => 'public'];
        $this->post($path, [...$data, 'file' => $this->pdf()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('visibility');
        foreach (['registration_document', 'business_license', 'tax_registration_document', 'verification_document'] as $type) {
            $this->post($path, [...$data, 'type' => $type, 'visibility' => 'company_members', 'file' => $this->pdf()], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonValidationErrors('visibility');
        }

        $created = $this->post($path, [...$data, 'visibility' => 'private', 'file' => $this->pdf(),
            'translations' => ['lt' => 'Registracija', 'en' => 'Registration'],
        ], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonMissingPath('data.path');
        $id = $created->json('data.id');
        $file = CompanyDocument::query()->findOrFail($id);
        Storage::disk('local')->assertExists($file->path);
        $this->get($created->json('data.download_url'))->assertDownload('demo.pdf');
        $this->getJson("/api/v1/public/companies/{$company->slug}/documents/{$id}")->assertNotFound();

        Sanctum::actingAs($this->employer());
        $this->getJson($created->json('data.download_url'))->assertForbidden();
        $this->deleteJson("{$path}/{$id}")->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson("{$path}/{$id}", [...$data, 'title' => 'Updated', 'visibility' => 'private', 'translations' => ['lt' => null]])
            ->assertOk()->assertJsonPath('data.title', 'Updated')
            ->assertJsonMissingPath('data.translations.lt')->assertJsonPath('data.translations.en', 'Registration');
        $this->deleteJson("{$path}/{$id}")->assertNoContent();
        $this->assertModelMissing($file);
    }

    public function test_public_documents_follow_company_visibility_and_document_visibility(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $profile = $company->publicProfile()->create();
        $doc = $company->documents()->create([
            'title' => 'Demo presentation', 'filename' => 'presentation.pdf', 'path' => 'company-documents/presentation.pdf',
            'type' => CompanyDocumentType::Presentation, 'visibility' => CompanyDocumentVisibility::Public,
            'mime' => 'application/pdf', 'size_bytes' => 6,
        ]);
        Storage::disk('local')->put($doc->path, '%PDF-1');
        $url = "/api/v1/public/companies/{$company->slug}/documents/{$doc->id}";
        $this->get($url)->assertDownload('presentation.pdf');
        $profile->update(['privacy' => ['business_information' => false]]);
        $this->get($url)->assertNotFound();
        $profile->update(['privacy' => [], 'profile_visibility' => 'private']);
        $this->get($url)->assertNotFound();
    }

    public function test_admin_download_requires_company_privilege_and_records_the_justification(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $document = CompanyDocument::factory()->for($company)->create([
            'type' => CompanyDocumentType::Registration, 'visibility' => CompanyDocumentVisibility::Administrators,
        ]);
        Storage::disk('local')->put($document->path, '%PDF-1');
        $url = "/api/v1/admin/companies/{$company->id}/documents/{$document->id}";
        $reason = ['justification' => 'Review the submitted company registration'];

        Sanctum::actingAs($this->admin('moderator'));
        $this->postJson($url, $reason)->assertForbidden();

        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $foreign = Company::factory()->create();
        $this->postJson("/api/v1/admin/companies/{$foreign->id}/documents/{$document->id}", $reason)->assertNotFound();
        $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('justification');
        $this->postJson($url, $reason)->assertDownload($document->filename);
        $audit = AuditLog::query()->where('action', 'company.document_downloaded')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($reason['justification'], $audit->meta['justification']);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('demo.pdf', "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\n%%EOF");
    }
}
