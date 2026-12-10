<?php

namespace Tests\Feature\ApiPerformance\Search;

use App\Models\Companies\CompanyProfile;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class JobDetailQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_detail_routes_read_the_renderable_company_document_without_loading_its_model(): void
    {
        $job = JobListing::factory()->create();
        $document = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'About']]]]];
        $company = $job->company;
        $company->update(['description' => 'About']);
        $company->publicProfile()->create(['description_document' => $document]);

        $profilesHydrated = 0;
        Event::listen('eloquent.retrieved: '.CompanyProfile::class, function () use (&$profilesHydrated): void {
            $profilesHydrated++;
        });

        foreach (['/api/v1/public/jobs', '/api/jobs'] as $path) {
            $this->getJson("{$path}/{$job->slug}")->assertOk()
                ->assertJsonPath('data.company.description_document', $document);
            $this->getJson($path)->assertOk()->assertJsonMissingPath('data.0.company.description_document');
        }
        $this->assertSame(0, $profilesHydrated);

        $company->update(['description' => 'Plain text']);
        foreach (['/api/v1/public/jobs', '/api/jobs'] as $path) {
            $this->getJson("{$path}/{$job->slug}")->assertOk()
                ->assertJsonPath('data.company.description', 'Plain text')
                ->assertJsonMissingPath('data.company.description_document');
        }
    }

    public function test_the_document_is_omitted_for_a_company_without_markup_and_deleted_jobs_are_not_found(): void
    {
        $job = JobListing::factory()->create();

        foreach (['/api/v1/public/jobs', '/api/jobs'] as $path) {
            $this->getJson("{$path}/{$job->slug}")->assertOk()->assertJsonMissingPath('data.company.description_document');
        }

        $job->company->delete();
        foreach (['/api/v1/public/jobs', '/api/jobs'] as $path) {
            $this->getJson("{$path}/{$job->slug}")->assertNotFound();
        }
    }
}
