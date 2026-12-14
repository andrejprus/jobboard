<?php

namespace Tests\Feature\Jobs;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Jobs\JobListing;
use App\Queries\Jobs\JobDiscoveryGeography;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HomeCityRankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_combined_totals_promote_mixed_cities_below_the_local_cutoff_and_preserve_ties(): void
    {
        $region = $this->geographicRegion('LT', 'LT-RANK', 'Ranking');
        $foreign = Country::factory()->create();
        $abroad = $this->geographicRegion($foreign->code, 'FOREIGN', 'Foreign');
        $external = $this->geographicCity($abroad, 'Shared name');
        $leader = $this->geographicCity($region, 'Shared name');
        $second = $this->geographicCity($region, 'Second');
        $mixed = $this->geographicCity($region, 'Mixed');
        foreach (['LT', $region->country->name, $region->country->native_name] as $country) {
            JobListing::factory()->published()->create(['country' => $country, 'city' => $leader->name]);
        }
        JobListing::factory()->published()->count(2)->create(['country' => 'LT', 'city' => $second->name]);
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'city' => $leader->name]);
        $job->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LT', 'region_id' => $region->id, 'city_id' => (string) $mixed->id,
        ]]]);
        $query = app(JobDiscoveryGeography::class);
        $filter = static fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, false);
        $totals = [$mixed->id => 3, $external->id => 2];
        $this->assertSame([$mixed->id => 4, $leader->id => 3],
            $query->popularCities($filter, $totals, 2)->pluck('jobs_count', 'id')->all());
        $this->assertSame([$mixed->id => 4, $leader->id => 3, $second->id => 2],
            $query->popularCities($filter, [$mixed->id => 3])->pluck('jobs_count', 'id')->all());
        $this->assertSame([$mixed->id => 4, $leader->id => 3, $second->id => 2, $external->id => 2],
            $query->popularCities($filter, $totals)->pluck('jobs_count', 'id')->all());
        $totals[$external->id] = 4;
        $this->assertSame([$external->id, $mixed->id], $query->popularCities($filter, $totals, 2)->modelKeys());
        $job->update(['expires_at' => now()]);
        $this->assertSame([$leader->id => 3, $second->id => 2],
            $query->popularCities($filter)->pluck('jobs_count', 'id')->all());
    }

    public function test_inactive_ancestors_ambiguous_names_and_unpublished_jobs_do_not_displace_visible_cities(): void
    {
        $region = $this->geographicRegion('LT', 'LT-ONE', 'First');
        $other = $this->geographicRegion('LT', 'LT-TWO', 'Second');
        $country = Country::factory()->create(['is_active' => false]);
        $abroad = $this->geographicCity($this->geographicRegion($country->code, 'ABROAD', 'Foreign'), 'Abroad');
        $hidden = $this->geographicCity($region, 'Hidden');
        $hidden->update(['is_active' => false]);
        $first = $this->geographicCity($region, 'Namesake');
        $second = $this->geographicCity($other, 'Namesake');
        $other->update(['is_active' => false]);
        $visible = $this->geographicCity($region, 'Visible');
        JobListing::factory()->published()->create(['country' => 'LT', 'city' => $first->name]);
        $job = JobListing::factory()->published()->create(['country' => 'LT', 'city' => $visible->name, 'published_at' => now()->addDay()]);
        $query = app(JobDiscoveryGeography::class);
        $filter = static fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, true);
        $totals = [$second->id => 12, $hidden->id => 11, $abroad->id => 10, $visible->id => 1, $first->id => 1];
        $this->assertSame([$first->id => 1, $visible->id => 1],
            $query->popularCities($filter, $totals, 2)->pluck('jobs_count', 'id')->all());
        $job->update(['published_at' => now()->subMinute()]);
        $cities = $query->popularCities($filter, $totals, 2);
        $this->assertSame([$visible->id => 2, $first->id => 1], $cities->pluck('jobs_count', 'id')->all());
        $this->assertSame('LT', $cities->first()->getAttribute('country_code'));
        $this->assertSame($region->id, $cities->first()->region_id);
    }

    public function test_external_growth_does_not_expand_local_job_counts_or_load_extra_city_cards(): void
    {
        $region = $this->geographicRegion('LT', 'LT-COUNT', 'Counts');
        $city = $this->geographicCity($region, 'Local');
        JobListing::factory()->published()->create()->jobFormDetails()->create(['data' => ['location' => [
            'country' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id,
        ]]]);
        $totals = [];
        foreach (range(1, 100) as $number) {
            $totals[$this->geographicCity($region, 'External '.$number)->id] = 1;
        }
        $query = app(JobDiscoveryGeography::class);
        $filter = static fn (Builder $jobs) => JobListing::constrainDiscovery($jobs, false);
        $queries = 0;
        $counted = $loaded = [];
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        City::retrieved(static function (City $row) use (&$counted, &$loaded): void {
            if (isset($row->jobs_count)) {
                $counted[] = $row->id;
            }
            if (isset($row->name)) {
                $loaded[] = $row->id;
            }
        });
        $small = $query->popularCities($filter, array_slice($totals, 0, 3, true), 3);
        $this->assertSame([$city->id], $counted);
        $baseline = $queries;
        $queries = 0;
        $counted = $loaded = [];
        $expanded = $query->popularCities($filter, array_reverse($totals, true), 3);
        $this->assertSame([$city->id, ...array_slice(array_keys($totals), 0, 2)], $small->modelKeys());
        $this->assertSame($small->modelKeys(), $expanded->modelKeys());
        $this->assertEqualsCanonicalizing($expanded->modelKeys(), $loaded);
        $this->assertSame([$city->id], $counted);
        $this->assertSame($baseline, $queries);
    }
}
