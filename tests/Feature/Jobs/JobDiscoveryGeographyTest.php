<?php

namespace Tests\Feature\Jobs;

use App\Models\Geography\Country;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\UztVacancy;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class JobDiscoveryGeographyTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/public/job-discovery/';

    public function test_geographic_pages_show_only_current_matching_open_data_alongside_local_jobs(): void
    {
        $this->withoutVite();
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($county, 'Vilnius');
        for ($i = 0; $i < 25; $i++) {
            $this->geographicCity($county, 'A'.$i);
        }
        $today = now(UztVacancy::ZONE);
        foreach (['Vilniaus miesto', 'Trakų rajono', 'Kauno miesto', 'Vilniaus miesto', 'Vilniaus miesto'] as $i => $name) {
            UztVacancy::query()->create([
                'number' => 'DV-99900'.$i, 'title' => 'Discovery offer '.$i, 'employer' => 'Fixture',
                'municipality' => $name.' sav.', 'summary' => 'Skelbimas', 'listed' => $i !== 3,
                'published_on' => $today->copy()->subWeek()->toDateString(),
                'expires_on' => $today->copy()->subDays($i === 4 ? 1 : 0)->toDateString(),
            ]);
        }
        $this->getJson(self::API.'regions/'.$county->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 2)->assertJsonCount(0, 'data.latest_jobs')
            ->assertJsonCount(2, 'data.uzt.data')->assertJsonPath('data.uzt.total', 2)
            ->assertJsonCount(24, 'data.children')->assertJsonPath('data.children.0.id', $city->id);
        $second = $this->getJson(self::API.'regions/'.$county->id.'?page=2')->assertOk()
            ->assertJsonCount(2, 'data.children')->json('data.children');
        self::assertNotContains($city->id, array_column($second, 'id'));
        $this->getJson(self::API.'regions/'.$county->id.'?directory=1')->assertOk()
            ->assertJsonCount(26, 'data.children')->assertJsonPath('data.last_page', 1);
        $this->get('/job-locations/regions/'.$county->id.'?page=2')->assertStatus(301);
        $this->get('/job-locations/regions/'.$county->id.'?lang=lt')->assertOk()
            ->assertDontSee('rel="next"', false)->assertSee('/job-locations/cities/'.$second[1]['id'])->assertSee('Discovery offer 0')->assertSee('Discovery offer 1')->assertSee('itemNr=DV-999000')
            ->assertDontSee('Discovery offer 2')->assertDontSee('Discovery offer 3')->assertDontSee('Discovery offer 4');
        $this->getJson(self::API.'cities/'.$city->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 1)->assertJsonPath('data.uzt.data.0.number', 'DV-999000');
        $local = JobListing::factory()->published()->create(['country' => 'LT']);
        $local->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LT', 'region_id' => $county->id, 'city_id' => $city->id,
        ]]]);
        $this->getJson(self::API.'regions/'.$county->id)->assertOk()
            ->assertJsonPath('data.jobs_count', 3)->assertJsonPath('data.latest_jobs.0.id', $local->id);
        $country = $this->getJson(self::API.'countries/'.$county->country_id)->assertOk()
            ->assertJsonPath('data.jobs_count', 4)->json('data');
        self::assertSame(3, collect($country['children'])->firstWhere('id', $county->id)['jobs_count']);
    }

    public function test_full_region_lists_every_visible_place_even_when_only_one_has_a_job(): void
    {
        $this->withoutVite();
        $region = $this->geographicRegion('LT', 'LT-LIST', 'Directory County');
        $city = $this->geographicCity($region, 'Šalčininkai');
        $hidden = $this->geographicCity($region, 'Hidden Town');
        $hidden->update(['is_active' => false]);
        for ($i = 1; $i <= 1024; $i++) {
            $this->geographicCity($region, 'Village '.$i);
        }
        $local = JobListing::factory()->published()->create(['country' => 'LT']);
        $local->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id,
        ]]]);

        $data = $this->getJson(self::API.'regions/'.$region->id.'?directory=1')->assertOk()
            ->assertJsonPath('data.last_page', 1)->assertJsonCount(1025, 'data.children')
            ->assertJsonPath('data.children.0.jobs_count', 1)->json('data.children');
        self::assertNotContains($hidden->id, array_column($data, 'id'));
        self::assertCount(1025, array_unique(array_column($data, 'id')));
        $html = $this->get('/job-locations/regions/'.$region->id.'?lang=lt')->assertOk()
            ->assertSee('href="#location-Š"', false)->assertSee('id="location-Š"', false)
            ->assertSee('Village 1024')->assertDontSee('Hidden Town')->assertDontSee('rel="next"', false);
        $document = HTMLDocument::createFromString($html->getContent(), LIBXML_NOERROR, 'UTF-8');
        self::assertCount(1025, $document->querySelectorAll('main .location-index a.discovery-branch'));
        self::assertCount(1025, $document->querySelectorAll('main .location-index .discovery-branch-count'));
        self::assertCount(1024, $document->querySelectorAll('main .location-index .discovery-branch-count[data-active="false"]'));
    }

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
        $this->assertSame([$structured->id, $legacy->id], $region->country->discoveryJobs()->get()->sortBy('id')->values()->modelKeys());
        $this->assertSame([$structured->id], $region->discoveryJobs()->pluck('id')->all());
    }
}
