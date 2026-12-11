<?php

namespace Tests\Feature\Jobs;

use App\Models\Geography\Country;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobDiscoveryGeographyTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/job-discovery/';

    public function test_country_counts_respect_structured_precedence_and_legacy_names(): void
    {
        $country = Country::factory()->create([
            'code' => 'XY', 'name' => 'Archive Country', 'native_name' => 'Archive Native',
            'labels' => ['lt' => 'Archyvo šalis'], 'sort_order' => 2,
        ]);
        $outside = Country::factory()->create(['code' => 'XZ', 'sort_order' => 1]);
        $county = $this->geographicRegion('XY', 'XY-01', 'Archive County');
        $city = $this->geographicCity($county, 'Archive City');
        foreach ([$country->code, $country->name, $country->native_name] as $legacyCountry) {
            JobListing::factory()->published()->create(['country' => $legacyCountry, 'city' => $city->name]);
        }
        JobListing::factory()->published()->create(['country' => 'XY', 'city' => $city->name])
            ->jobFormDetails()->create(['data' => ['location' => ['country' => 'XZ']]]);
        JobListing::factory()->published()->create(['country' => 'XZ', 'city' => 'City from the old value'])
            ->jobFormDetails()->create(['data' => ['location' => [
                'country' => 'XY', 'region_id' => (string) $county->id, 'city_id' => (string) $city->id,
            ]]]);
        JobListing::factory()->published()->create(['country' => 'XY', 'expires_at' => now()->subDay()]);

        $this->getJson(self::API.'countries', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.children.0.id', $country->id)->assertJsonPath('data.children.0.name', 'Archyvo šalis')
            ->assertJsonPath('data.children.0.country_code', $country->code)
            ->assertJsonPath('data.children.0.jobs_count', 4)
            ->assertJsonPath('data.children.1.id', $outside->id)->assertJsonPath('data.children.1.jobs_count', 1);
        $this->getJson(self::API.'countries/'.$country->id)->assertOk()
            ->assertJsonPath('data.children.0.id', $county->id)->assertJsonPath('data.children.0.jobs_count', 1)
            ->assertJsonPath('data.cities.0.id', $city->id)->assertJsonPath('data.cities.0.jobs_count', 4);
        $this->getJson(self::API.'regions/'.$county->id)->assertOk()
            ->assertJsonPath('data.children.0.id', $city->id)->assertJsonPath('data.children.0.jobs_count', 4);
    }

    public function test_eager_geography_relationships_match_the_same_jobs_as_the_directory(): void
    {
        $region = $this->geographicRegion('LT', 'LT-DIR', 'Directory County');
        $first = $this->geographicCity($region, 'First City');
        $second = $this->geographicCity($region, 'Second City');
        $structured = JobListing::factory()->published()->create(['city' => $second->name, 'country' => 'LV']);
        $structured->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LT', 'region_id' => $region->id, 'city_id' => $first->id,
        ]]]);
        $legacy = JobListing::factory()->published()->create(['city' => $second->name, 'country' => 'LT']);

        $related = $region->cities()->with('regionalDiscoveryJobs')->get()->keyBy('id');
        $this->assertSame([$structured->id], $related[$first->id]->regionalDiscoveryJobs->modelKeys());
        $this->assertSame([$legacy->id], $related[$second->id]->regionalDiscoveryJobs->modelKeys());
        $this->assertSame([$structured->id, $legacy->id], $region->country->discoveryJobs()->orderBy('id')->get()->modelKeys());
        $this->assertSame([$structured->id], $region->discoveryJobs()->get()->modelKeys());
    }
}
