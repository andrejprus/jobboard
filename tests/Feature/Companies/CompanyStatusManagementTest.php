<?php

namespace Tests\Feature\Companies;

use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyStatusManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lifecycle_is_separate_from_verification_and_removes_public_company_and_vacancy(): void
    {
        $employer = $this->employer();
        $company = $employer->company()->firstOrFail();
        $job = JobListing::factory()->for($company)->create();
        $url = "/api/v1/admin/companies/{$company->id}";

        $this->getJson('/api/v1/admin/companies/quality')->assertUnauthorized();
        Sanctum::actingAs($employer);
        $this->patchJson($url, ['company_status' => 'suspended', 'note' => 'Wrong account'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/companies/quality')->assertOk()->assertJsonPath('data.companies', 1)
            ->assertJsonPath('data.issues.inconsistent_employee_groups', 0);
        $this->patchJson($url, ['company_status' => 'suspended'])->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->patchJson($url, ['company_status' => 'suspended', 'action' => 'verify', 'note' => 'Both updates'])
            ->assertUnprocessable()->assertJsonValidationErrors('action');
        $updated = $this->patchJson($url, ['company_status' => 'suspended', 'note' => 'Suspended during review'])
            ->assertOk()->assertJsonPath('data.company_status', 'suspended');
        $this->assertNotSame('verified', $updated->json('data.verification_status'));
        $this->getJson('/api/v1/admin/companies?company_status=suspended')->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/public/companies/{$company->slug}")->assertNotFound();
        $this->getJson("/api/v1/public/jobs/{$job->slug}")->assertNotFound();
    }
}
