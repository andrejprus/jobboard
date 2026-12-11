<?php

namespace Tests\Feature\ApiPerformance\Search;

use App\Models\Companies\CompanyProfile;
use App\Models\Jobs\JobListing;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_detail_query_count_does_not_grow_with_additional_workplaces(): void
    {
        $job = JobListing::factory()->published()->create();
        $details = $job->jobFormDetails()->create(['data' => ['location' => ['country' => 'LT']]]);
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $workplaces = [];
        for ($number = 1; $number <= 9; $number++) {
            $city = $this->geographicCity($region, 'Fixture city '.$number);
            $workplaces[] = ['country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id, 'city_name' => $city->name];
        }
        $paths = ["/api/v1/public/jobs/{$job->slug}", "/api/jobs/{$job->slug}"];
        foreach ($paths as $path) {
            $this->getJson($path)->assertOk();
        }
        DB::enableQueryLog();
        try {
            $baseline = [];
            foreach ($paths as $path) {
                app(ManagedLanguage::class)->clearFallbackCache();
                DB::flushQueryLog();
                $this->getJson($path)->assertOk()->assertJsonMissingPath('data.form.additional_locations');
                $baseline[$path] = count(DB::getQueryLog());
            }
            $details->update(['data' => ['location' => ['country' => 'LT'], 'additional_locations' => $workplaces]]);
            foreach ($paths as $path) {
                app(ManagedLanguage::class)->clearFallbackCache();
                DB::flushQueryLog();
                $this->getJson($path)->assertOk()->assertJsonPath('data.form.additional_locations', $workplaces);
                $this->assertCount($baseline[$path], DB::getQueryLog(), $path);
            }
        } finally {
            DB::disableQueryLog();
        }
    }
}
