<?php

namespace Tests\Feature\Validation;

use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Localization\TranslationVersion;
use App\Models\Moderation\Report;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_moderation_makes_the_note_conditional_and_rejects_untyped_payload(): void
    {
        $company = Company::factory()->create();
        $job = JobListing::factory()->for($company)->create();
        Sanctum::actingAs($this->admin('moderator'));

        $this->patchJson("/api/v1/admin/companies/{$company->id}", ['action' => 'reject', 'note' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->patchJson("/api/v1/admin/companies/{$company->id}", ['action' => 'verify', 'note' => null])
            ->assertOk()->assertJsonPath('data.verification_status', 'verified');
        $this->patchJson("/api/v1/admin/jobs/{$job->id}", ['action' => 'hide', 'note' => ['bad']])
            ->assertUnprocessable()->assertJsonValidationErrors(['note']);
        $this->patchJson("/api/v1/admin/jobs/{$job->id}", ['action' => 'approve', 'note' => ''])
            ->assertOk()->assertJsonPath('data.moderation_status', 'approved');
    }

    public function test_reference_update_accepts_a_partial_payload_and_bounds_labels(): void
    {
        $category = Category::factory()->create(['name' => 'Engineering']);
        Sanctum::actingAs($this->admin());

        $path = "/api/v1/admin/references/categories/{$category->id}";
        $this->patchJson($path, ['active' => false, 'native_id' => 999])
            ->assertOk()->assertJsonPath('data.id', $category->id)->assertJsonPath('data.active', false);
        $this->patchJson($path, ['name' => null, 'code' => 'a-new-slug'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'code']);
        $this->patchJson($path, ['labels' => ['invalid.locale' => 'Invalid']])
            ->assertUnprocessable()->assertJsonPath('errors.labels.0', 'Localized names must use language codes.');
        $this->patchJson($path, ['labels' => ['en' => ['name' => 'Invalid']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['labels.en']);
        $this->assertSame('Engineering', $category->fresh()->name);
        $this->getJson('/api/v1/public/references/categories?parent_id=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['parent_id']);
        $this->getJson('/api/v1/admin/references/categories?per_page=51')
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    }

    public function test_invalid_translation_version_is_rejected_before_it_writes_a_revision(): void
    {
        Sanctum::actingAs($this->admin());

        $this->putJson('/api/v1/admin/translations/en', [
            'version' => 0,
            'entries' => ['buttons.save' => 'Save'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['version']);

        $this->putJson('/api/v1/admin/translations/en', [
            'version' => 999,
            'entries' => ['buttons.save' => 'Save'],
        ])->assertNotFound();

        $this->assertDatabaseCount(TranslationVersion::class, 0);
        $this->assertDatabaseMissing(AuditLog::class, ['action' => 'language.imported']);
    }

    public function test_company_verification_upload_checks_company_access_and_real_file_type(): void
    {
        Storage::fake('local');
        $owner = $this->employer();
        $company = $owner->company;
        $path = "/api/v1/employer/companies/{$company->id}/verification-documents";

        Sanctum::actingAs($this->employer());
        $this->postJson($path, ['document' => null])->assertForbidden();

        Sanctum::actingAs($owner);
        $fixture = UploadedFile::fake()->createWithContent('proof.txt', 'Plain text only');
        $plainText = new UploadedFile($fixture->getPathname(), 'proof.pdf', 'application/pdf', test: true);
        $this->postJson($path, ['document' => $plainText])
            ->assertUnprocessable()->assertJsonValidationErrors(['document']);
        $fixture = UploadedFile::fake()->createWithContent('proof.pdf', '%PDF-1.4
%%EOF');
        $wrongExtension = new UploadedFile($fixture->getPathname(), 'proof.txt', 'application/pdf', test: true);
        $this->postJson($path, ['document' => $wrongExtension])
            ->assertUnprocessable()->assertJsonValidationErrors(['document']);
        $this->assertDatabaseCount(CompanyVerificationDocument::class, 0);

        $document = new UploadedFile($fixture->getPathname(), 'proof.pdf', 'application/pdf', test: true);
        $this->postJson($path, ['document' => $document])
            ->assertCreated()->assertJsonPath('data.name', 'proof.pdf')->assertJsonPath('data.mime_type', 'application/pdf');
        $this->assertDatabaseCount(CompanyVerificationDocument::class, 1);
    }

    public function test_report_assignment_resolves_the_active_admin_once(): void
    {
        $report = Report::factory()->create();
        $moderator = $this->admin('moderator');
        $blocked = $this->admin('moderator', ['blocked_at' => now()]);
        $analyst = $this->admin('analyst');
        Sanctum::actingAs($this->admin());

        $path = "/api/v1/admin/moderation/{$report->id}";
        $this->patchJson($path, ['assignee_id' => $blocked->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['assignee_id']);
        $this->patchJson($path, ['assignee_id' => $analyst->id])
            ->assertUnprocessable()->assertJsonPath('message', 'The assignee cannot moderate complaints.');

        DB::enableQueryLog();
        try {
            $this->patchJson($path, ['assignee_id' => $moderator->id])
                ->assertOk()->assertJsonPath('data.assignee_id', $moderator->id);
            $queries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_starts_with($query['query'], 'select')
                && str_contains($query['query'], 'from "users"')
                && in_array((string) $moderator->id, array_map(strval(...), $query['bindings']), true));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(1, $queries);
    }

    public function test_private_export_checks_access_before_validating_the_justification(): void
    {
        Sanctum::actingAs($this->admin('analyst'));
        $this->postJson('/api/v1/admin/users/export', ['justification' => []])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/v1/admin/users/export', ['justification' => null])
            ->assertUnprocessable()->assertJsonValidationErrors(['justification']);
        $this->assertFalse(AuditLog::query()->where('action', 'user.catalog_exported')->exists());
    }
}
