<?php

namespace Tests\Feature\Jobs;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Jobs\UztVacancy;
use App\Queries\Jobs\UztGeography;
use App\Queries\Jobs\UztSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class UztGeographyTest extends TestCase
{
    use RefreshDatabase;

    private function listing(string $municipality, array $fields = []): UztVacancy
    {
        $today = now(UztVacancy::ZONE);

        return UztVacancy::query()->create($fields + [
            'number' => (string) Str::uuid(), 'title' => 'Vairuotojas', 'employer' => 'Bandomoji įmonė',
            'municipality' => $municipality, 'summary' => 'Vietiniai reisai', 'listed' => true,
            'published_on' => $today->toDateString(), 'expires_on' => $today->toDateString(),
        ]);
    }

    public function test_region_search_and_api_keep_city_separate_from_district_and_apply_other_filters(): void
    {
        $vilnius = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($vilnius, 'Vilnius');
        $kaunas = $this->geographicRegion('LT', 'LT-KU', 'Kauno apskritis');
        $one = $this->listing('Vilniaus miesto sav.', ['title' => 'Sandėlininkas']);
        $this->listing('Vilniaus rajono sav.');
        $this->listing('Elektrėnų sav.');
        $this->listing('Švenčionių r. sav.');
        $this->listing('Trakų rajono savivaldybė');
        $this->listing('Kauno miesto sav.');
        $this->listing('Vilniaus miesto sav.', ['listed' => false]);
        $this->listing('Vilniaus miesto sav.', ['expires_on' => now(UztVacancy::ZONE)->subDay()->toDateString()]);
        $this->listing('Vilniaus miesto sav.', ['published_on' => now(UztVacancy::ZONE)->addDay()->toDateString()]);
        $filters = ['country_code' => 'LT', 'region_id' => $vilnius->id];
        $search = app(UztSearch::class);
        $page = $search->page($filters, 1, 2);
        $this->assertSame(5, $page->total());
        $this->assertCount(2, $page->items());
        $this->assertCount(1, $search->page($filters, 3, 2)->items());
        $this->assertSame([$one->id], $search->page($filters + ['q' => 'Sandėlininkas'], 1)->pluck('id')->all());
        $this->assertSame([$one->id], $search->page(['city_id' => $city->id], 1)->pluck('id')->all());
        $this->assertSame(0, $search->page(['region_id' => $kaunas->id, 'city_id' => $city->id], 1)->total());
        $this->assertNull($search->page(['country_code' => 'LV', 'region_id' => $vilnius->id], 1));
        $this->assertSame(0, $search->page($filters + ['work_mode' => 'remote'], 1)->total());
        $url = '/api/v1/public/jobs?'.http_build_query($filters);
        $this->getJson($url)->assertOk()->assertJsonPath('uzt.total', 5)->assertJsonMissing(['municipality' => 'Kauno miesto sav.']);
        $this->getJson($url.'&city_id='.$city->id)->assertOk()->assertJsonPath('uzt.total', 1)
            ->assertJsonPath('uzt.data.0.number', $one->number);
        $this->assertEquals([
            'countries' => [$vilnius->country_id => 6],
            'regions' => [$vilnius->id => 5, $kaunas->id => 1],
            'cities' => [$city->id => 1],
        ], app(UztGeography::class)->counts());
    }

    public function test_every_municipality_belongs_to_one_county_and_no_separate_district_is_a_city(): void
    {
        $districts = [
            'LT-AL' => 'Alytaus Lazdijų Varėnos',
            'LT-KL' => 'Klaipėdos Kretingos Skuodo Šilutės',
            'LT-KU' => 'Jonavos Kaišiadorių Kauno Kėdainių Prienų Raseinių',
            'LT-MR' => 'Šakių Vilkaviškio',
            'LT-PN' => 'Biržų Kupiškio Panevėžio Pasvalio Rokiškio',
            'LT-SA' => 'Akmenės Joniškio Kelmės Pakruojo Radviliškio Šiaulių',
            'LT-TA' => 'Jurbarko Šilalės Tauragės',
            'LT-TE' => 'Mažeikių Plungės Telšių',
            'LT-UT' => 'Anykščių Ignalinos Molėtų Utenos Zarasų',
            'LT-VL' => 'Šalčininkų Širvintų Švenčionių Trakų Ukmergės Vilniaus',
        ];
        $other = [
            'LT-AL' => ['Alytaus miesto', 'Druskininkų'], 'LT-KL' => ['Klaipėdos miesto', 'Neringos', 'Palangos miesto'],
            'LT-KU' => ['Birštono', 'Kauno miesto'], 'LT-MR' => ['Kalvarijos', 'Kazlų Rūdos', 'Marijampolės'],
            'LT-PN' => ['Panevėžio miesto'], 'LT-SA' => ['Šiaulių miesto'], 'LT-TA' => ['Pagėgių'],
            'LT-TE' => ['Rietavo'], 'LT-UT' => ['Visagino'], 'LT-VL' => ['Elektrėnų', 'Vilniaus miesto'],
        ];
        $seats = [
            'LT-AL' => 'Alytus', 'LT-KL' => 'Klaipėda', 'LT-KU' => 'Kaunas',
            'LT-PN' => 'Panevėžys', 'LT-SA' => 'Šiauliai', 'LT-VL' => 'Vilnius',
        ];
        $expected = [];
        foreach ($districts as $code => $names) {
            $region = $this->geographicRegion('LT', $code, 'County '.$code);
            if (isset($seats[$code])) {
                $this->geographicCity($region, $seats[$code]);
            }
            $areas = array_map(fn (string $area) => $area.' rajono', explode(' ', $names));
            foreach ([...$areas, ...$other[$code]] as $area) {
                $listing = $this->listing($area.' sav.');
                $expected[$region->id][] = $listing->municipality;
            }
        }
        $counts = app(UztGeography::class)->counts();
        $this->assertSame(60, array_sum($counts['regions']));
        $this->assertSame(6, array_sum($counts['cities']));
        foreach ($expected as $id => $names) {
            $page = app(UztSearch::class)->page(['country_code' => 'LT', 'region_id' => $id], 1);
            $this->assertSame(count($names), $counts['regions'][$id]);
            $this->assertEqualsCanonicalizing($names, $page->pluck('municipality')->all());
        }
    }

    public function test_all_counties_use_the_same_municipalities_as_the_tree_in_constant_queries(): void
    {
        $examples = [
            'LT-AL' => ['Alytus', 'Alytaus miesto sav.'],
            'LT-KL' => ['Palanga', 'Palangos miesto sav.'],
            'LT-KU' => ['Kaunas', 'Kauno m. sav.'],
            'LT-MR' => ['Kazlų Rūda', 'Kazlų Rūdos sav.'],
            'LT-PN' => ['Biržai', 'Biržų rajono sav.'],
            'LT-SA' => ['Šiauliai', 'Šiaulių miesto sav.'],
            'LT-TA' => ['Pagėgiai', 'Pagėgių sav.'],
            'LT-TE' => ['Mažeikiai', 'Mažeikių rajono sav.'],
            'LT-UT' => ['Visaginas', 'Visagino sav.'],
            'LT-VL' => ['Ukmergė', 'Ukmergės rajono sav.'],
        ];
        $filters = [];
        foreach ($examples as $code => [$name, $municipality]) {
            $region = $this->geographicRegion('LT', $code, 'County '.$code);
            $city = $this->geographicCity($region, $name);
            $this->listing($municipality);
            $filters[$municipality] = ['country_code' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id];
        }
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $counts = app(UztGeography::class)->counts();
        $this->assertLessThanOrEqual(4, $queries);
        $this->assertSame(10, array_sum($counts['countries']));
        foreach ($filters as $name => $filter) {
            $this->assertSame(1, $counts['regions'][$filter['region_id']]);
            $this->assertSame(1, $counts['cities'][$filter['city_id']]);
            $this->assertSame([$name], app(UztSearch::class)->page($filter, 1)->pluck('municipality')->all());
        }
    }

    public function test_namesakes_disabled_locations_and_unrecognized_addresses_never_match_a_branch(): void
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $other = $this->geographicRegion('LT', 'LT-PN', 'Panevėžio apskritis');
        $city = $this->geographicCity($region, 'Vilnius');
        $village = City::factory()->for($region)->create(['name' => 'Vilnius', 'type' => 'village', 'slug' => 'village-vilnius']);
        $namesake = $this->geographicCity($other, 'Vilnius');
        $this->listing('Vilniaus miesto sav.');
        $this->listing('Vilniaus miesto sav. papildoma');
        $this->listing('Nežinoma sav.');
        $search = app(UztSearch::class);
        $tree = app(UztGeography::class);
        $this->assertSame([$city->id => 1], $tree->counts()['cities']);
        foreach ([$namesake, $village] as $location) {
            $this->assertSame(0, $search->page(['city_id' => $location->id], 1)->total());
        }
        $city->update(['is_active' => false]);
        $this->assertSame(0, $search->page(['city_id' => $city->id], 1)->total());
        $this->assertSame([], $tree->counts()['cities']);
        $city->update(['is_active' => true]);
        $region->update(['is_active' => false]);
        $this->assertSame(0, $search->page(['city_id' => $city->id], 1)->total());
        $this->assertSame([], $tree->counts()['regions']);
        Country::query()->where('code', 'LT')->update(['is_active' => false]);
        $this->assertSame([], $tree->counts()['countries']);
        $this->assertSame(0, $search->page(['country_code' => 'LT'], 1)->total());
    }
}
