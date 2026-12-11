<?php

namespace Tests\Feature;

use App\Actions\Geography\ImportGeographyAction;
use App\Models\CandidateProfiles\Profile;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GeographyImportTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/jobboard-geography-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->path);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);
        parent::tearDown();
    }

    public function test_it_preserves_country_and_city_ids_and_imports_new_settlements_in_the_same_region(): void
    {
        $countryId = Country::where('code', 'LT')->sole()->id;
        $migration = require database_path('migrations/2026_12_21_080000_create_geography_tables.php');
        $migration->down();
        $regionId = ReferenceEntry::query()->insertGetId([
            'kind' => 'regions', 'code' => 'vilnius-county', 'name' => 'Vilniaus apskritis', 'parent_id' => $countryId,
        ]);
        $cityId = ReferenceEntry::query()->insertGetId([
            'kind' => 'cities', 'code' => 'vilnius', 'name' => 'Vilnius', 'parent_id' => $regionId, 'active' => false,
        ]);
        $migration->up();

        $this->fixture(duplicates: false);
        $import = app(ImportGeographyAction::class);
        $import->run($this->path);
        $this->assertSame($countryId, Country::where('code', 'LT')->sole()->id);
        $this->assertSame($regionId, Region::where('code', 'LT-VL')->sole()->id);
        $vilnius = City::where('source', 'fixture')->where('external_id', 'LT-1')->sole();
        $this->assertSame($cityId, $vilnius->id);
        $this->assertFalse($vilnius->is_active);
        $this->assertSame('LT', $vilnius->region->country->code);
        $this->assertSame('LT-VL', $vilnius->region->code);
        $this->fixture();
        $import->run($this->path);
        $this->assertSame(['Vilnius', 'Vilnius'], $vilnius->region->cities()->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, $vilnius->country->cities()->count());
        $this->assertDatabaseMissing(ReferenceEntry::class, ['kind' => 'cities', 'id' => $cityId]);
        $this->assertDatabaseMissing(ReferenceEntry::class, ['kind' => 'countries', 'id' => $countryId]);

        $before = City::orderBy('id')->get()->toArray();
        $report = $import->run($this->path);
        $this->assertSame($before, City::orderBy('id')->get()->toArray());
        $this->assertSame(2, $report['LT']['cities']['unchanged']);
    }

    public function test_direct_legacy_city_gets_an_authoritative_region_before_import(): void
    {
        $this->fixture(duplicates: false);
        config(['geography.dataset_path' => $this->path]);
        $countryId = Country::where('code', 'LT')->sole()->id;
        $migration = require database_path('migrations/2026_12_21_080000_create_geography_tables.php');
        $migration->down();
        $cityId = ReferenceEntry::query()->insertGetId([
            'kind' => 'cities', 'code' => 'vilnius', 'name' => 'Wilno', 'parent_id' => $countryId,
        ]);
        $candidate = User::factory()->seeker()->create();
        Profile::query()->insert([
            'user_id' => $candidate->id, 'data' => json_encode(['country_code' => 'LT', 'city_id' => $cityId], JSON_THROW_ON_ERROR),
        ]);

        $migration->up();
        $city = City::findOrFail($cityId);
        $this->assertSame('LT-VL', $city->region->code);
        $this->assertGreaterThan($cityId, $city->region_id);
        $this->assertDatabaseHas(Profile::class, ['user_id' => $candidate->id, 'data->region_id' => $city->region_id]);

        app(ImportGeographyAction::class)->run($this->path);
        $this->assertSame($cityId, City::where('external_id', 'LT-1')->sole()->id);
    }

    public function test_ambiguous_legacy_geography_rolls_back_without_removing_the_reference(): void
    {
        $this->fixture(moveVilnius: true);
        config(['geography.dataset_path' => $this->path]);
        $countryId = Country::where('code', 'LT')->sole()->id;
        $migration = require database_path('migrations/2026_12_21_080000_create_geography_tables.php');
        $migration->down();
        $cityId = ReferenceEntry::query()->insertGetId([
            'kind' => 'cities', 'code' => 'vilnius', 'name' => 'Vilnius', 'parent_id' => $countryId,
        ]);

        try {
            $migration->up();
            $this->fail('A legacy settlement matched two authoritative regions.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('unique region', $exception->getMessage());
        }

        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'cities', 'id' => $cityId, 'parent_id' => $countryId]);
    }

    public function test_retired_registry_rejects_new_geographic_rows(): void
    {
        $this->expectException(QueryException::class);
        ReferenceEntry::query()->insert(['kind' => 'countries', 'code' => 'lt', 'name' => 'Lithuania']);
    }

    public function test_it_handles_direct_cities_and_rejects_mismatched_countries_in_sql(): void
    {
        $this->fixture();
        app(ImportGeographyAction::class)->run($this->path);

        $vatican = Country::where('code', 'VA')->sole();
        $this->assertSame(0, $vatican->regions()->count());
        $this->assertSame(0, $vatican->cities()->count());
        $this->assertSame('Vatican City', $vatican->directCities()->sole()->name);

        $this->expectException(QueryException::class);
        City::query()->where('external_id', 'LT-1')->update(['country_id' => $vatican->id]);
    }

    public function test_sql_rejects_a_direct_city_in_a_country_with_regions(): void
    {
        $this->fixture();
        app(ImportGeographyAction::class)->run($this->path);
        $this->expectException(QueryException::class);
        City::query()->where('external_id', 'LT-1')->update(['region_id' => null]);
    }

    public function test_sql_protects_city_ids_in_historical_documents(): void
    {
        $this->fixture();
        app(ImportGeographyAction::class)->run($this->path);
        $this->expectException(QueryException::class);
        City::query()->where('external_id', 'LT-1')->delete();
    }

    public function test_dry_run_counts_changes_and_rolls_them_back(): void
    {
        $this->fixture();
        $before = Country::pluck('id', 'code')->all();
        $this->artisan('geography:update', ['--path' => $this->path, '--dry-run' => true, '--json' => true])
            ->expectsOutputToContain('"inserted": 2')
            ->assertSuccessful();
        $this->assertSame($before, Country::pluck('id', 'code')->all());
        $this->assertDatabaseCount(City::class, 0);
    }

    public function test_geo_import_can_preview_and_apply_a_single_country_without_touching_other_branches(): void
    {
        $this->fixture();
        $options = ['--path' => $this->path, '--country' => 'lt', '--json' => true];

        $this->artisan('geography:validate', $options)
            ->expectsOutputToContain('"LT"')
            ->doesntExpectOutputToContain('"VA"')
            ->assertSuccessful();
        $this->assertDatabaseCount(City::class, 0);

        $this->artisan('geography:import', [...$options, '--country' => 'EE', '--dry-run' => true])->assertFailed();
        $this->assertDatabaseCount(City::class, 0);

        $this->artisan('geography:import', $options)->assertSuccessful();
        $ids = City::query()->orderBy('id')->pluck('id', 'external_id')->all();
        $this->assertSame(['LT-1', 'LT-2'], array_keys($ids));
        $this->artisan('geography:update', $options)->assertSuccessful();
        $this->assertSame($ids, City::query()->orderBy('id')->pluck('id', 'external_id')->all());
    }

    public function test_source_correction_reuses_the_city_id_and_updates_saved_parents(): void
    {
        $this->fixture();
        $import = app(ImportGeographyAction::class);
        $import->run($this->path);
        $city = City::where('external_id', 'LT-1')->sole();
        $job = JobListing::factory()->create();
        $candidate = User::factory()->seeker()->create();
        JobFormDetails::query()->insert([
            'job_id' => $job->id, 'data' => json_encode(['location' => [
                'country' => 'LT', 'region_id' => $city->region_id, 'city_id' => '0'.$city->id,
            ]], JSON_THROW_ON_ERROR),
        ]);
        Profile::query()->insert([
            'user_id' => $candidate->id, 'data' => json_encode([
                'country_code' => 'LT', 'region_id' => $city->region_id, 'city_id' => $city->id,
                'job_preferences' => ['preferred_regions' => [$city->region_id], 'preferred_cities' => [$city->id]],
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->fixture(moveVilnius: true);
        $report = $import->run($this->path);
        $newRegion = Region::where('code', 'LT-KU')->sole()->id;
        $city->refresh();
        $this->assertSame($newRegion, $city->region_id);
        $this->assertSame(1, $report['LT']['corrected_links']);
        $this->assertDatabaseHas(JobFormDetails::class, ['job_id' => $job->id, 'data->location->region_id' => $newRegion]);
        $this->assertDatabaseHas(Profile::class, ['user_id' => $candidate->id, 'data->region_id' => $newRegion]);
        $profile = Profile::query()->where('user_id', $candidate->id)->firstOrFail()->data;
        $this->assertContains($newRegion, $profile['job_preferences']['preferred_regions']);
        $this->assertSame([$city->id], $profile['job_preferences']['preferred_cities']);
    }

    public function test_duplicate_source_ids_across_batches_abort_the_whole_import(): void
    {
        $this->fixture(duplicateIdentity: true);
        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('Duplicate geographic settlement')
            ->assertFailed();
        $this->assertDatabaseCount(City::class, 0);
    }

    public function test_bad_parent_aborts_the_whole_validated_import(): void
    {
        $this->fixture(brokenRegion: true);
        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('LT-UNKNOWN')
            ->assertFailed();
        $this->assertDatabaseMissing(Country::class, ['code' => 'VA']);
        $this->assertDatabaseCount(Region::class, 0);
        $this->assertDatabaseCount(City::class, 0);
    }

    public function test_hash_mismatch_aborts_the_import(): void
    {
        $this->fixture();
        File::append($this->path.'/LT/cities.jsonl', "\n");
        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('checksum')
            ->assertFailed();
        $this->assertDatabaseCount(City::class, 0);
    }

    public function test_an_unassigned_country_code_is_rejected_even_without_alpha_three(): void
    {
        $this->fixture(unsupportedCountry: true);

        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('invalid or duplicate country code')
            ->assertFailed();
        $this->assertDatabaseMissing(Country::class, ['code' => 'ZZ']);
        $this->assertDatabaseCount(City::class, 0);
    }

    private function fixture(bool $brokenRegion = false, bool $duplicates = true, bool $moveVilnius = false, bool $duplicateIdentity = false, bool $unsupportedCountry = false): void
    {
        $records = [
            'countries.json' => [
                ['code' => 'LT', 'code_alpha3' => 'LTU', 'name' => 'Lithuania', 'native_name' => 'Lietuva'],
                ['code' => 'VA', 'code_alpha3' => 'VAT', 'name' => 'Vatican City', 'native_name' => 'Città del Vaticano', 'allows_direct_cities' => true],
            ],
            'LT/regions.json' => [
                ['country_code' => 'LT', 'code' => 'LT-VL', 'name' => 'Vilniaus apskritis', 'type' => 'county', 'source' => 'fixture', 'external_id' => 'VL'],
            ],
            'LT/cities.jsonl' => [
                ['country_code' => 'LT', 'region_code' => 'LT-VL', 'name' => 'Vilnius', 'type' => 'city', 'source' => 'fixture', 'external_id' => 'LT-1', 'labels' => ['pl' => 'Wilno']],
                ['country_code' => 'LT', 'region_code' => $brokenRegion ? 'LT-UNKNOWN' : 'LT-VL', 'name' => 'Vilnius', 'type' => 'village', 'source' => 'fixture', 'external_id' => 'LT-2'],
            ],
            'VA/regions.json' => [],
            'VA/cities.json' => [
                ['country_code' => 'VA', 'region_code' => null, 'name' => 'Vatican City', 'type' => 'city', 'source' => 'fixture', 'external_id' => 'VA-1'],
            ],
        ];

        if ($moveVilnius) {
            $records['LT/regions.json'][] = ['country_code' => 'LT', 'code' => 'LT-KU', 'name' => 'Kauno apskritis', 'type' => 'county', 'source' => 'fixture', 'external_id' => 'KU'];
            $records['LT/cities.jsonl'][0]['region_code'] = 'LT-KU';
        }
        if ($duplicateIdentity) {
            $first = $records['LT/cities.jsonl'][0];
            foreach (range(1, 200) as $number) {
                $records['LT/cities.jsonl'][] = [...$first, 'external_id' => (string) $number];
            }
            $records['LT/cities.jsonl'][] = $first;
        }
        if (! $duplicates) {
            array_pop($records['LT/cities.jsonl']);
        }
        if ($unsupportedCountry) {
            $records['countries.json'][] = ['code' => 'ZZ', 'name' => 'Unsupported fixture'];
            $records['ZZ/regions.json'] = [];
            $records['ZZ/cities.json'] = [];
        }

        $files = [];
        foreach ($records as $path => $rows) {
            $destination = $this->path.'/'.$path;
            File::ensureDirectoryExists(dirname($destination));
            $data = str_ends_with($path, '.jsonl')
                ? implode("\n", array_map(json_encode(...), $rows))."\n"
                : json_encode($rows, JSON_THROW_ON_ERROR);
            File::put($destination, $data);
            $files[$path] = ['sha256' => hash('sha256', $data), 'records' => count($rows)];
        }
        File::put($this->path.'/manifest.json', json_encode(['version' => 'fixture-v1', 'files' => $files], JSON_THROW_ON_ERROR));
    }
}
