<?php

namespace Tests\Feature\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Models\CompanyTeams\CompanyMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyDocumentsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_title_only_patch_preserves_document_metadata_and_requires_company_management(): void
    {
        Storage::fake('local');
        $owner = $this->employer();
        $company = $owner->company()->firstOrFail();
        $document = CompanyDocument::factory()->for($company)->create([
            'type' => CompanyDocumentType::Registration,
            'visibility' => CompanyDocumentVisibility::Administrators,
            'translations' => ['lt' => 'Registracija', 'en' => 'Registration'],
        ]);
        $parameters = ['document' => $document->id, 'company_id' => $company->id];
        $url = route('audience.employer.company.documents.update', $parameters, false);
        $rename = ['title' => '  Registration certificate  '];
        Sanctum::actingAs($this->employer());
        $this->patchJson($url, $rename)->assertForbidden();
        $this->patchJson(route('audience.employer.company.documents.update', $document->id, false), $rename)->assertNotFound();
        $viewer = $this->employer();
        CompanyMember::factory()->for($company)->for($viewer, 'user')->create(['role' => TeamMemberRole::Viewer]);
        Sanctum::actingAs($viewer);
        $this->patchJson($url, $rename)->assertForbidden();

        Sanctum::actingAs($owner);
        $this->postJson(route('audience.employer.company.documents.store', [], false), $rename)
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'visibility', 'file']);
        foreach ([' ', str_repeat('a', 201)] as $title) {
            $this->patchJson($url, ['title' => $title])->assertUnprocessable()->assertJsonValidationErrors('title');
        }
        $this->patchJson($url, $rename + ['visibility' => 'public'])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->patchJson($url, $rename + ['type' => 'presentation'])->assertUnprocessable()->assertJsonValidationErrors('visibility');
        $this->patchJson($url, $rename + ['translations' => ['lt' => null]])
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'visibility']);
        $this->assertSame($document->title, $company->documents()->findOrFail($document->id)->title);

        $this->patchJson($url, $rename)->assertOk()->assertJsonPath('data.title', 'Registration certificate')
            ->assertJsonPath('data.visibility', $document->visibility->value)
            ->assertJsonPath('data.type', $document->type->value)
            ->assertJsonPath('data.translations', $document->translations)
            ->assertJsonMissingPath('data.path');
        $saved = $company->documents()->findOrFail($document->id);
        $this->assertSame('Registration certificate', $saved->title);
        $unchanged = ['type', 'visibility', 'translations', 'path', 'filename', 'uploaded_by', 'mime', 'size_bytes'];
        $this->assertSame($document->only($unchanged), $saved->only($unchanged));
        $this->getJson(route('audience.employer.company.documents.index', ['company_id' => $company->id], false))
            ->assertOk()->assertJsonPath('data.0.title', $saved->title);
        $this->get(route('audience.employer.company.documents.download', $parameters, false))->assertDownload($document->filename);
    }

    public function test_manager_cannot_rename_another_members_private_document(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $document = CompanyDocument::factory()->for($company)->create(['visibility' => CompanyDocumentVisibility::Private]);
        $manager = $this->employer();
        CompanyMember::factory()->for($company)->for($manager, 'user')->create(['role' => TeamMemberRole::CompanyAdministrator]);
        Sanctum::actingAs($manager);
        $parameters = ['document' => $document->id, 'company_id' => $company->id];
        $url = route('audience.employer.company.documents.update', $parameters, false);
        $this->patchJson($url, ['title' => 'New title'])->assertForbidden();
        $this->assertSame($document->title, $company->documents()->findOrFail($document->id)->title);

        $document->update(['visibility' => CompanyDocumentVisibility::Administrators]);
        $this->patchJson($url, ['title' => 'New title'])->assertOk()->assertJsonPath('data.title', 'New title');
    }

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
        $this->assertNotNull($audit->meta);
        $this->assertSame($reason['justification'], $audit->meta['justification']);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('demo.pdf', "%PDF-1.4\n1 0 obj<< /Type /Catalog >>endobj\n%%EOF");
    }
}
