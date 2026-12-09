<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use App\Support\Geography\ImportGeographyAction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $regionId = DB::table('reference_entries')->insertGetId([
            'kind' => 'regions', 'code' => 'vilnius-county', 'name' => 'Vilniaus apskritis', 'parent_id' => $countryId,
        ]);
        $cityId = DB::table('reference_entries')->insertGetId([
            'kind' => 'cities', 'code' => 'vilnius', 'name' => 'Vilnius', 'parent_id' => $regionId, 'active' => false,
        ]);
        $migration->up();

        $this->fixture();
        $import = app(ImportGeographyAction::class);
        $import->run($this->path);
        $this->assertSame($countryId, Country::where('code', 'LT')->sole()->id);
        $this->assertSame($regionId, Region::where('code', 'LT-VL')->sole()->id);
        $vilnius = City::where('source', 'fixture')->where('external_id', 'LT-1')->sole();
        $this->assertSame($cityId, $vilnius->id);
        $this->assertFalse($vilnius->is_active);
        $this->assertSame('LT', $vilnius->region->country->code);
        $this->assertSame('LT-VL', $vilnius->region->code);
        $this->assertSame(['Vilnius', 'Vilnius'], $vilnius->region->cities()->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, $vilnius->country->cities()->count());
        $this->assertDatabaseMissing('reference_entries', ['kind' => 'cities', 'id' => $cityId]);
        $this->assertDatabaseMissing('reference_entries', ['kind' => 'countries', 'id' => $countryId]);

        $before = City::orderBy('id')->get()->toArray();
        $report = $import->run($this->path);
        $this->assertSame($before, City::orderBy('id')->get()->toArray());
        $this->assertSame(2, $report['LT']['cities']['unchanged']);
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
        DB::table('cities')->where('external_id', 'LT-1')->update(['country_id' => $vatican->id]);
    }

    public function test_sql_rejects_a_direct_city_in_a_country_with_regions(): void
    {
        $this->fixture();
        app(ImportGeographyAction::class)->run($this->path);
        $this->expectException(QueryException::class);
        DB::table('cities')->where('external_id', 'LT-1')->update(['region_id' => null]);
    }

    public function test_sql_protects_city_ids_in_historical_documents(): void
    {
        $this->fixture();
        app(ImportGeographyAction::class)->run($this->path);
        $this->expectException(QueryException::class);
        DB::table('cities')->where('external_id', 'LT-1')->delete();
    }

    public function test_dry_run_counts_changes_and_rolls_them_back(): void
    {
        $this->fixture();
        $before = Country::pluck('id', 'code')->all();
        $this->artisan('geography:update', ['--path' => $this->path, '--dry-run' => true, '--json' => true])
            ->expectsOutputToContain('"inserted": 2')
            ->assertSuccessful();
        $this->assertSame($before, Country::pluck('id', 'code')->all());
        $this->assertDatabaseCount('cities', 0);
    }

    public function test_bad_parent_aborts_the_whole_validated_import(): void
    {
        $this->fixture(brokenRegion: true);
        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('LT-UNKNOWN')
            ->assertFailed();
        $this->assertDatabaseMissing('countries', ['code' => 'VA']);
        $this->assertDatabaseCount('regions', 0);
        $this->assertDatabaseCount('cities', 0);
    }

    public function test_hash_mismatch_aborts_the_import(): void
    {
        $this->fixture();
        File::append($this->path.'/LT/cities.jsonl', "\n");
        $this->artisan('geography:update', ['--path' => $this->path])
            ->expectsOutputToContain('checksum')
            ->assertFailed();
        $this->assertDatabaseCount('cities', 0);
    }

    private function fixture(bool $brokenRegion = false): void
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
                ['country_code' => 'LT', 'region_code' => 'LT-VL', 'name' => 'Vilnius', 'type' => 'city', 'source' => 'fixture', 'external_id' => 'LT-1'],
                ['country_code' => 'LT', 'region_code' => $brokenRegion ? 'LT-UNKNOWN' : 'LT-VL', 'name' => 'Vilnius', 'type' => 'village', 'source' => 'fixture', 'external_id' => 'LT-2'],
            ],
            'VA/regions.json' => [],
            'VA/cities.json' => [
                ['country_code' => 'VA', 'region_code' => null, 'name' => 'Vatican City', 'type' => 'city', 'source' => 'fixture', 'external_id' => 'VA-1'],
            ],
        ];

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
