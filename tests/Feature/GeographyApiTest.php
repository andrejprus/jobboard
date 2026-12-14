<?php

namespace Tests\Feature;

use App\Enums\Identity\AdminLevel;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class GeographyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_location_pages_keep_every_kind_when_names_and_ids_overlap(): void
    {
        $name = 'Shared catalogue location';
        $attributes = ['name' => $name, 'search_name' => 'shared catalogue location', 'sort_order' => 3];
        $country = Country::factory()->create($attributes + ['id' => 850]);
        $region = Region::factory()->for($country)->create($attributes + ['id' => 850]);
        City::factory()->for($country)->for($region)->create($attributes + ['id' => 850]);

        foreach (['city', 'country', 'region'] as $index => $kind) {
            $this->getJson('/api/v1/locations/search?'.http_build_query(['q' => $name, 'per_page' => 1, 'page' => $index + 1]))
                ->assertOk()->assertJsonPath('data.0.kind', $kind)->assertJsonPath('data.0.id', 850)
                ->assertJsonPath('meta.total', 3);
        }
    }

    public function test_public_geography_does_not_write_the_spa_session_cookie(): void
    {
        $response = $this->getJson('/api/v1/countries', $this->spaHeaders());
        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_city_search_matches_the_start_of_an_internal_word_and_a_localized_alias(): void
    {
        $country = Country::factory()->create();
        $region = Region::factory()->for($country)->create();
        $city = City::factory()->for($country)->for($region)->create([
            'name' => 'Nova Aurora',
            'search_name' => 'nova aurora',
            'search_aliases' => ' new dawn ',
        ]);

        foreach (['Aur', 'Daw', 'Nova Aur'] as $term) {
            $this->getJson('/api/v1/locations/search?'.http_build_query(['kind' => 'city', 'q' => $term]))
                ->assertOk()->assertJsonPath('data.0.id', $city->id);
        }
        $this->getJson('/api/v1/locations/search?kind=city&q=urora')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_country_picker_reuses_a_database_cache_page_with_child_counts(): void
    {
        config(['cache.default' => 'database']);
        $this->places();
        $url = '/api/v1/countries?page=1&per_page=25&locale=en';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('data.0.regions_count', 1)->json();
        $second = $this->getJson($url)->assertOk()->assertJsonPath('data.0.cities_count', 1)->json();

        $this->assertSame($first, $second);
    }

    public function test_geography_reads_do_not_consume_the_write_or_export_rate_limits(): void
    {
        $country = Country::factory()->create(['code' => 'IS', 'name' => 'Iceland']);
        $path = '/api/v1/admin/geography';
        Sanctum::actingAs($this->admin());
        foreach (range(1, 26) as $page) {
            $this->getJson($path.'/countries?page='.$page)->assertOk();
        }
        $this->patchJson($path.'/countries/'.$country->id, ['sort_order' => 17])->assertOk();
        foreach (range(1, 4) as $attempt) {
            $response = $this->get($path.'/export?country=IS')->assertOk()->assertDownload();
            $this->assertStringContainsString('Iceland', $response->streamedContent());
        }
        $this->getJson($path.'/export?country=IS')->assertTooManyRequests();
        $this->getJson($path.'/countries')->assertOk();
    }

    public function test_admin_can_request_deep_catalog_pages_without_increasing_the_page_size(): void
    {
        Sanctum::actingAs($this->admin());
        $path = '/api/v1/admin/geography/locations/search?kind=city';
        $this->getJson($path.'&page=20529&per_page=50')->assertOk()
            ->assertJsonPath('meta.current_page', 20529)->assertJsonCount(0, 'data');
        $this->getJson($path.'&page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($path.'&page='.PHP_INT_MAX)->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson($path.'&page=20529&per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
        $this->getJson('/api/v1/locations/search?kind=city&page=20529')
            ->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_country_export_keeps_its_branch_and_protects_spreadsheet_cells(): void
    {
        $country = Country::factory()->create();
        $region = $this->geographicRegion($country->code, 'NORTH', 'North');
        $place = $this->geographicCity($region, 'Vilnius');
        $place->update(['native_name' => '=Sheet1!A1', 'is_active' => false]);
        Country::factory()->create(['name' => 'Another country']);

        $path = '/api/v1/admin/geography/export?country='.$country->code;
        $this->getJson($path)->assertUnauthorized();
        Sanctum::actingAs($this->admin());
        $csv = $this->get($path)->assertOk()->assertDownload()->streamedContent();
        $lines = explode("\n", trim($csv));
        $this->assertCount(4, $lines);
        $city = str_getcsv($lines[3], escape: '');
        $this->assertSame(['city', (string) $place->id, $country->code, 'NORTH', 'Vilnius', "'=Sheet1!A1"], array_slice($city, 0, 6));
        $this->assertSame('0', $city[7]);
        $this->assertStringNotContainsString('Another country', $csv);
    }

    public function test_admin_search_filters_each_kind_by_its_own_status_and_keeps_parent_context(): void
    {
        $country = Country::factory()->create(['name' => 'Aurora', 'is_active' => false]);
        $region = $this->geographicRegion($country->code, 'AUR', 'Aurora');
        $region->update(['is_active' => false]);
        $active = $this->geographicCity($region, 'Aurora central');
        $inactive = $this->geographicCity($region, 'Aurora east');
        $inactive->update(['is_active' => false]);
        $this->geographicCity($region, 'Elsewhere')->update(['is_active' => false]);

        Sanctum::actingAs($this->admin());
        $search = '/api/v1/admin/geography/locations/search?q=Aurora';
        $this->getJson($search)->assertOk()->assertJsonPath('meta.total', 4);
        $first = $this->getJson($search.'&is_active=0&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.kind', 'country')->assertJsonPath('data.0.id', $country->id);
        $second = $this->getJson($first->json('links.next'))->assertOk()
            ->assertJsonPath('meta.total', 3)->assertJsonPath('data.0.kind', 'region')
            ->assertJsonPath('data.0.country.code', $country->code)->assertJsonPath('data.0.country.is_active', false);
        $this->getJson($second->json('links.next'))->assertOk()
            ->assertJsonPath('data.0.id', $inactive->id)->assertJsonPath('data.0.kind', 'city')
            ->assertJsonPath('data.0.is_active', false)->assertJsonPath('links.next', null);

        $this->getJson($search.'&kind=city&is_active=1')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $active->id)->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('data.0.region.id', $region->id)->assertJsonPath('data.0.region.is_active', false)
            ->assertJsonPath('data.0.country.code', $country->code)->assertJsonPath('data.0.country.is_active', false);
        $this->getJson($search.'&kind=region&is_active=1')->assertOk()->assertJsonCount(0, 'data');
        foreach (['/api/v1', '/api/v1/public'] as $prefix) {
            $this->getJson($prefix.'/locations/search?q=Aurora&is_active=0')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson($prefix.'/locations/search?q=Aurora&is_active=1')->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_admin_branch_status_filters_are_isolated_from_cached_public_counts_after_edits(): void
    {
        config(['cache.default' => 'database']);
        [$country, $region, $city] = $this->places();
        $other = $this->geographicCity(Region::findOrFail($region), 'Northern village');
        $other->update(['is_active' => false]);
        $public = '/api/v1/countries?code=LT';
        $admin = '/api/v1/admin/geography';
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.cities_count', 1);
        Sanctum::actingAs($this->admin());
        $this->getJson($admin.'/countries?code=LT&is_active=1')->assertOk()->assertJsonPath('data.0.cities_count', 2);
        $this->getJson($admin.'/countries?code=LT&is_active=0')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($public.'&is_active=0')->assertOk()->assertJsonPath('data.0.cities_count', 1);

        $this->patchJson($admin."/regions/{$region}", ['is_active' => false])->assertOk();
        $this->getJson($admin.'/countries/LT/regions?is_active=0')->assertOk()
            ->assertJsonPath('data.0.id', $region)->assertJsonPath('data.0.cities_count', 2);
        $this->getJson($admin.'/countries/LT/regions?is_active=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($public)->assertOk()->assertJsonPath('data.0.regions_count', 0)->assertJsonPath('data.0.cities_count', 0);
        $this->getJson("/api/v1/regions/{$region}/cities?is_active=1")->assertNotFound();

        foreach (["/regions/{$region}/cities", "/countries/{$country}/cities"] as $path) {
            $this->getJson($admin.$path.'?is_active=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $city);
            $this->getJson($admin.$path.'?is_active=0&type=city')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
            $this->getJson($admin.$path.'?is_active=0&id='.$city)->assertOk()->assertJsonCount(0, 'data');
        }
    }

    public function test_admin_status_filters_require_reference_permissions_and_a_valid_boolean(): void
    {
        $search = '/api/v1/admin/geography/locations/search';
        $this->getJson($search.'?is_active=0')->assertUnauthorized();
        Sanctum::actingAs($this->admin(AdminLevel::Technical));
        $this->getJson($search.'?is_active=0')->assertForbidden();
        Sanctum::actingAs($this->admin(AdminLevel::Moderator));
        foreach (['is_active=2', 'is_active=false', 'is_active=', 'is_active[]=0'] as $invalid) {
            $this->getJson($search.'?'.$invalid)->assertUnprocessable()->assertJsonValidationErrors('is_active');
        }
        $this->getJson('/api/v1/admin/geography/countries/LT/cities?is_active=no')
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->getJson($search.'?is_active=0')->assertOk();
    }

    public function test_only_geography_editors_receive_original_descriptions_and_city_timezone_after_saving(): void
    {
        [$country, $region, $city] = $this->places();
        Sanctum::actingAs($this->admin());
        foreach ([
            ['countries', Country::class, $country],
            ['regions', Region::class, $region],
            ['cities', City::class, $city],
        ] as [$kind, $model, $id]) {
            $model::findOrFail($id)->update(['description_labels' => ['lt' => 'Vietos aprašymas']]);
            $source = 'Original description for '.$kind;
            $changes = ['description' => $source];
            if ($kind === 'cities') {
                $changes['timezone'] = 'Europe/Vilnius';
            }
            $path = "/{$kind}/{$id}?locale=lt";
            $admin = '/api/v1/admin/geography'.$path;
            $this->patchJson($admin, $changes)->assertOk()->assertJsonPath('data.canonical_description', $source);
            $this->assertDatabaseHas($model, ['id' => $id, ...$changes]);
            $detail = $this->getJson($admin)->assertOk()->assertJsonPath('data.canonical_description', $source)
                ->assertJsonPath('data.description', 'Vietos aprašymas');
            if ($kind === 'cities') {
                $detail->assertJsonPath('data.timezone', 'Europe/Vilnius');
            }
            $this->getJson('/api/v1'.$path)->assertOk()->assertJsonPath('data.description', 'Vietos aprašymas')
                ->assertJsonMissingPath('data.canonical_description')->assertJsonMissingPath('data.timezone');
        }

        $search = '/locations/search?kind=city&id='.$city;
        $this->getJson('/api/v1/admin/geography'.$search)->assertOk()->assertJsonPath('data.0.timezone', 'Europe/Vilnius')
            ->assertJsonPath('data.0.country.canonical_description', 'Original description for countries')
            ->assertJsonPath('data.0.region.canonical_description', 'Original description for regions');
        $this->getJson('/api/v1/public'.$search)->assertOk()->assertJsonMissingPath('data.0.timezone')
            ->assertJsonMissingPath('data.0.country.canonical_description')->assertJsonMissingPath('data.0.region.canonical_description');

        $cityPath = '/api/v1/admin/geography/cities/'.$city;
        $this->patchJson($cityPath, ['description' => null, 'timezone' => null])->assertOk();
        $this->assertDatabaseHas(City::class, ['id' => $city, 'description' => null, 'timezone' => null]);
        $this->getJson($cityPath.'?locale=lt')->assertOk()->assertJsonStructure(['data' => ['canonical_description', 'timezone']])
            ->assertJsonPath('data.canonical_description', null)->assertJsonPath('data.timezone', null)
            ->assertJsonPath('data.description', 'Vietos aprašymas');
    }

    public function test_bounded_branches_search_localization_and_selected_city_context(): void
    {
        [$country, $region, $city] = $this->places();
        City::query()->insert([
            'country_id' => $country, 'region_id' => $region, 'name' => 'Anykščiai', 'native_name' => 'Anykščiai',
            'type' => 'city', 'slug' => 'anyksciai', 'search_name' => 'anyksciai', 'source' => 'test', 'external_id' => '2',
        ]);

        $this->getJson('/api/v1/countries/LT/regions')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cities_count', 2)->assertJsonMissingPath('data.0.cities');
        $this->getJson("/api/v1/regions/{$region}/cities?per_page=1")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/regions/{$region}/cities?id={$city}")->assertOk()->assertJsonPath('data.0.id', $city);
        $this->getJson('/api/v1/locations/search?q=Siauliai&locale=ru')->assertOk()
            ->assertJsonPath('data.0.name', 'Шяуляй')->assertJsonPath('data.0.native_name', 'Šiauliai');
        $this->getJson('/api/v1/locations/search?q=Shavli')->assertOk()->assertJsonPath('data.0.id', $city);
        $this->getJson("/api/v1/cities/{$city}")->assertOk()->assertJsonPath('data.region.id', $region)
            ->assertJsonPath('data.country.code', 'LT');
        $this->getJson('/api/v1/countries?per_page=500')->assertUnprocessable();
    }

    public function test_inactive_ancestors_are_enforced_and_admin_can_restore_them(): void
    {
        [$country, $region, $city] = $this->places();
        Region::query()->where('id', $region)->update(['is_active' => false]);

        $this->getJson("/api/v1/cities/{$city}")->assertNotFound();
        $this->getJson('/api/v1/locations/search?q=Siauliai')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/geography/countries')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->employer()->create());
        $this->getJson('/api/v1/admin/geography/countries')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson("/api/v1/admin/geography/regions/{$region}/cities")->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/v1/admin/geography/regions/{$region}", ['is_active' => true])->assertOk();
        $this->getJson("/api/v1/cities/{$city}")->assertOk();

        $other = Country::query()->where('code', 'LV')->first(['id'])?->getRawOriginal('id');
        $this->postJson('/api/v1/admin/geography/cities', [
            'name' => 'Test', 'country_id' => $other, 'region_id' => $region, 'type' => 'city',
        ])->assertUnprocessable()->assertJsonValidationErrors('region_id');
        $this->postJson('/api/v1/admin/geography/cities', [
            'name' => 'Test', 'country_id' => $country, 'region_id' => $region, 'type' => 'city',
            'latitude' => -91, 'longitude' => 181, 'timezone' => 'Not/A_Timezone', 'population' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude', 'timezone', 'population']);
    }

    public function test_search_supports_display_order_and_keeps_alphabetical_order_for_existing_clients(): void
    {
        [, $region, $city] = $this->places();
        $other = $this->geographicCity(Region::findOrFail($region), 'Amber fixture');
        City::query()->where('id', $city)->update(['sort_order' => 1]);
        $other->update(['sort_order' => 2]);

        $base = '/api/v1/locations/search?kind=city&per_page=1';
        $this->getJson($base)->assertOk()->assertJsonPath('data.0.id', $other->id);
        $this->getJson($base.'&sort=name')->assertOk()->assertJsonPath('data.0.id', $other->id);
        $this->getJson($base.'&sort=default')->assertOk()->assertJsonPath('data.0.id', $city);
        $this->getJson($base.'&sort=default&page=2')->assertOk()->assertJsonPath('data.0.id', $other->id);
    }

    public function test_direct_microstate_and_cached_countries_change_after_admin_update(): void
    {
        Sanctum::actingAs($this->admin());
        $monaco = $this->postJson('/api/v1/admin/geography/countries', [
            'code' => 'MC', 'code_alpha3' => 'MCO', 'name' => 'Monaco', 'allows_direct_cities' => true,
        ])->assertCreated()->json('data.id');
        $city = $this->postJson('/api/v1/admin/geography/cities', [
            'name' => 'Monaco', 'country_id' => $monaco, 'type' => 'city',
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/v1/countries?code=MC')->assertOk()->assertJsonPath('data.0.cities_count', 1)
            ->assertJsonPath('data.0.regions_count', 0);
        $this->getJson("/api/v1/cities/{$city}")->assertOk()->assertJsonPath('data.region', null)
            ->assertJsonPath('data.country.code', 'MC');
        $this->patchJson("/api/v1/admin/geography/countries/{$monaco}", ['is_active' => false])->assertOk();
        $this->getJson('/api/v1/countries?code=MC')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/cities/{$city}")->assertNotFound();
    }

    public function test_new_geography_requires_active_parents_and_existing_records_remain_editable(): void
    {
        [$country, $region, $city] = $this->places();
        Sanctum::actingAs($this->admin());

        $newCity = ['country_id' => $country, 'region_id' => $region, 'name' => 'New place', 'type' => 'city'];
        $this->patchJson("/api/v1/admin/geography/regions/{$region}", ['is_active' => false])->assertOk();
        $this->postJson('/api/v1/admin/geography/cities', $newCity)
            ->assertUnprocessable()->assertJsonValidationErrors('region_id');

        $this->patchJson("/api/v1/admin/geography/countries/{$country}", ['is_active' => false])->assertOk();
        $this->postJson('/api/v1/admin/geography/regions', [
            'country_id' => $country, 'code' => 'LT-NEW', 'name' => 'New region', 'type' => 'region',
        ])->assertUnprocessable()->assertJsonValidationErrors('country_id');

        $this->patchJson("/api/v1/admin/geography/cities/{$city}", ['name' => 'Historical place'])->assertOk();
        $this->assertDatabaseHas(City::class, ['id' => $city, 'name' => 'Historical place', 'region_id' => $region]);
        $this->assertDatabaseMissing(City::class, ['name' => 'New place']);
        $this->assertDatabaseMissing(Region::class, ['code' => 'LT-NEW']);
    }

    public function test_country_alpha_three_code_must_match_its_country(): void
    {
        Sanctum::actingAs($this->admin());
        $countries = '/api/v1/admin/geography/countries';
        $input = ['code' => 'MC', 'name' => 'Monaco'];

        $this->postJson($countries, [...$input, 'code_alpha3' => 'ZZZ'])
            ->assertUnprocessable()->assertJsonValidationErrors('code_alpha3');
        $id = $this->postJson($countries, [...$input, 'code_alpha3' => 'mco'])
            ->assertCreated()->json('data.id');
        $this->patchJson($countries.'/'.$id, ['code_alpha3' => 'AND'])
            ->assertUnprocessable()->assertJsonValidationErrors('code_alpha3');
        $this->assertDatabaseHas(Country::class, ['id' => $id, 'code' => 'MC', 'code_alpha3' => 'MCO']);
        $this->patchJson($countries.'/'.$id, ['code_alpha3' => null])->assertOk();
        $this->assertDatabaseHas(Country::class, ['id' => $id, 'code_alpha3' => null]);

        $kosovo = $this->postJson($countries, ['code' => 'XK', 'name' => 'Kosovo'])
            ->assertCreated()->json('data.id');
        $this->patchJson($countries.'/'.$kosovo, ['code_alpha3' => 'XKX'])
            ->assertUnprocessable()->assertJsonValidationErrors('code_alpha3');
    }

    public function test_company_location_resolves_ids_and_checking_ownership_precedes_writes(): void
    {
        [, $region, $city] = $this->places();
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);
        $this->patchJson('/api/v1/employer/company', ['country_code' => 'LV', 'region_id' => $region, 'city_id' => $city])
            ->assertUnprocessable()->assertJsonValidationErrors(['region_id', 'city_id']);
        $this->patchJson('/api/v1/employer/company', ['country_code' => 'lt', 'region_id' => $region, 'city_id' => $city])
            ->assertOk()->assertJsonPath('data.profile.country_code', 'LT')->assertJsonPath('data.profile.city_id', $city);
        $this->patchJson('/api/v1/employer/company?company_id='.$other->company->id, ['country_code' => 'LV'])
            ->assertForbidden();
        $this->patchJson('/api/v1/employer/company', ['country_code' => 'LV'])
            ->assertOk()->assertJsonPath('data.profile.region_id', null)->assertJsonPath('data.profile.city_id', null);
    }

    public function test_public_job_geography_filters_keep_unambiguous_legacy_records(): void
    {
        [, $region, $city] = $this->places();
        $owner = $this->employer();
        $structured = JobListing::factory()->for($owner->company)->create([
            'country' => 'Lithuania', 'city' => 'Šiauliai', 'status' => 'active',
        ]);
        JobFormDetails::create(['job_id' => $structured->id, 'data' => [
            'location' => ['country' => 'LT', 'region_id' => $region, 'city_id' => $city],
        ]]);
        JobListing::factory()->for($owner->company)->create([
            'country' => 'Lithuania', 'city' => 'Šiauliai', 'status' => 'active',
        ]);
        JobListing::factory()->for($owner->company)->create([
            'country' => 'Latvia', 'city' => 'Rīga', 'status' => 'active',
        ]);

        $this->getJson("/api/v1/public/jobs?country_code=LT&region_id={$region}&city_id={$city}")
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/public/jobs?country_code=LV&region_id={$region}&city_id={$city}")
            ->assertUnprocessable()->assertJsonValidationErrors(['region_id', 'city_id']);
    }

    private function places(): array
    {
        $country = Country::query()->where('code', 'LT')->first(['id'])?->getRawOriginal('id');
        $region = Region::query()->insertGetId([
            'country_id' => $country, 'code' => 'LT-SA', 'name' => 'Šiaulių apskritis',
            'native_name' => 'Šiaulių apskritis', 'type' => 'county', 'slug' => 'siauliu-apskritis',
            'search_name' => 'siauliu apskritis', 'source' => 'test', 'external_id' => 'county',
        ]);
        $city = City::query()->insertGetId([
            'country_id' => $country, 'region_id' => $region, 'name' => 'Šiauliai', 'native_name' => 'Šiauliai',
            'type' => 'city', 'slug' => 'siauliai', 'search_name' => 'siauliai', 'search_aliases' => ' shavli ',
            'labels' => '{"ru":"Шяуляй"}', 'source' => 'test', 'external_id' => '1',
        ]);

        return [$country, $region, $city];
    }
}
