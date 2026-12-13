<?php

namespace Tests\Feature;

use App\Actions\Geography\ImportGeographyAction;
use App\Models\Geography\Region;
use App\Services\Geography\ImportGeographyDataset;
use App\Support\Geography\GeographyNames;
use Database\Seeders\CountriesSeeder;
use Database\Seeders\RegionLabelsSeeder;
use Database\Seeders\RegionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RegionLabelsTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['en', 'lt', 'lv', 'et', 'pl', 'ru', 'uk', 'de', 'fr', 'es', 'it', 'pt'];

    public function test_all_released_regions_avoid_english_administrative_suffixes_outside_english(): void
    {
        $dataset = new ImportGeographyDataset(database_path('data/geography'));
        $count = 0;
        foreach ($dataset->countries() as $country => $data) {
            foreach ($dataset->regions($country) as $row) {
                $count++;
                foreach (self::LOCALES as $locale) {
                    $value = GeographyNames::regionLabel((object) $row, $locale);
                    $this->assertNotSame('', trim($value));
                    if ($locale !== 'en') {
                        $this->assertDoesNotMatchRegularExpression('/\b(county|council|municipality|city|state of|governorate)\b|\bdistrict$/iu', $value, $locale.' '.$row['code']);
                    }
                    if ($country === 'LT' && $locale === 'lt') {
                        $this->assertSame($row['native_name'], $value);
                    }
                }
            }
        }
        $this->assertSame(1324, $count);
    }

    public function test_discovery_html_breadcrumbs_and_lookup_share_the_selected_language_and_canonical_name(): void
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $region->update(['labels' => ['en' => 'Vilnius County', 'ru' => 'Вильнюсский уезд', 'lt' => ' ']]);
        $place = $this->geographicCity($region, 'Vilnius');
        $country = $region->country_id;
        $api = '/api/v1/public/job-discovery/';
        $this->get("/job-locations/countries/$country?lang=lt")->assertOk()
            ->assertSeeText('Vilniaus apskritis')->assertDontSeeText('Vilnius County');
        $this->get("/job-locations/regions/$region->id?lang=lt")->assertOk()
            ->assertSeeText('Vilniaus apskritis')->assertDontSeeText('Vilnius County');
        $this->getJson($api.'countries/'.$country, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.children.0.name', 'Vilniaus apskritis');
        $this->getJson($api.'cities/'.$place->id, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.hierarchy.1.name', 'Vilniaus apskritis');
        $this->getJson($api.'regions/'.$region->id, ['Accept-Language' => 'en'])->assertOk()
            ->assertJsonPath('data.hierarchy.1.name', 'Vilnius County');
        $this->getJson('/api/v1/public/references/regions?locale=lt&ids[]='.$region->id)->assertOk()
            ->assertJsonPath('data.0.name', 'Vilniaus apskritis');
        $this->getJson('/api/v1/locations/search?locale=lt-LT&kind=region&q=Vilniaus')->assertOk()
            ->assertJsonPath('data.0.name', 'Vilniaus apskritis');
        $this->getJson('/api/v1/countries/LT/regions?locale=ru')->assertOk()
            ->assertJsonPath('data.0.name', 'Вильнюсский уезд');
        $this->getJson('/api/v1/cities/'.$place->id.'?locale=lt')->assertOk()
            ->assertJsonPath('data.region.name', 'Vilniaus apskritis');
    }

    public function test_offline_label_refresh_keeps_editorial_names_and_rebuilds_search_without_replacing_records(): void
    {
        config(['geography.dataset_path' => database_path('data/geography')]);
        $this->seed([CountriesSeeder::class, RegionsSeeder::class]);
        $vienna = Region::query()->where('code', 'AT-9')->sole();
        $vienna->update(['labels' => ['en' => 'State of Vienna', 'pt' => 'Viana', 'lv' => 'Rediģēts nosaukums'], 'search_aliases' => '']);
        $other = Region::query()->where('code', 'LT-PN')->sole();
        $other->update(['labels' => ['lt' => 'Administratoriaus pavadinimas'], 'is_active' => false, 'sort_order' => 127]);
        $this->seed(RegionLabelsSeeder::class);
        $vienna->refresh();
        $this->assertSame('Viena', $vienna->labels['lt']);
        $this->assertSame('Viena', $vienna->labels['pt']);
        $this->assertSame('Rediģēts nosaukums', $vienna->labels['lv']);
        $this->getJson('/api/v1/locations/search?kind=region&locale=lt&q=Viena')->assertOk()
            ->assertJsonFragment(['id' => $vienna->id, 'name' => 'Viena']);
        $this->getJson('/api/v1/public/job-discovery/countries/'.$vienna->country_id, ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonFragment(['id' => $vienna->id, 'name' => 'Viena']);
        $this->assertFalse($other->refresh()->is_active);
        $this->assertSame(127, $other->sort_order);
        $this->assertSame('Administratoriaus pavadinimas', $other->labels['lt']);
        $import = app(ImportGeographyAction::class);
        $report = $import->run(seed: $import->regionLabels(...));
        $this->assertSame(0, array_sum(array_column(array_column($report, 'regions'), 'updated')));
        $this->seed(RegionsSeeder::class);
        $this->assertSame('Rediģēts nosaukums', $vienna->refresh()->labels['lv']);
        $this->assertSame('Administratoriaus pavadinimas', $other->refresh()->labels['lt']);
    }
}
