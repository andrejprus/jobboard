<?php

namespace Tests\Feature;

use App\Models\Geography\Region;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class GeographyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_geography_does_not_write_the_spa_session_cookie(): void
    {
        $response = $this->getJson('/api/v1/countries', $this->spaHeaders());
        $response->assertOk();
        $this->assertSame([], $response->headers->getCookies());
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

    public function test_bounded_branches_search_localization_and_selected_city_context(): void
    {
        [$country, $region, $city] = $this->places();
        DB::table('cities')->insert([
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
        DB::table('regions')->where('id', $region)->update(['is_active' => false]);

        $this->getJson("/api/v1/cities/{$city}")->assertNotFound();
        $this->getJson('/api/v1/locations/search?q=Siauliai')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/geography/countries')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->employer()->create());
        $this->getJson('/api/v1/admin/geography/countries')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson("/api/v1/admin/geography/regions/{$region}/cities")->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/v1/admin/geography/regions/{$region}", ['is_active' => true])->assertOk();
        $this->getJson("/api/v1/cities/{$city}")->assertOk();

        $other = DB::table('countries')->where('code', 'LV')->value('id');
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
        DB::table('cities')->where('id', $city)->update(['sort_order' => 1]);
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
        $this->assertDatabaseHas('cities', ['id' => $city, 'name' => 'Historical place', 'region_id' => $region]);
        $this->assertDatabaseMissing('cities', ['name' => 'New place']);
        $this->assertDatabaseMissing('regions', ['code' => 'LT-NEW']);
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
        $this->assertDatabaseHas('countries', ['id' => $id, 'code' => 'MC', 'code_alpha3' => 'MCO']);
        $this->patchJson($countries.'/'.$id, ['code_alpha3' => null])->assertOk();
        $this->assertDatabaseHas('countries', ['id' => $id, 'code_alpha3' => null]);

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
        $country = DB::table('countries')->where('code', 'LT')->value('id');
        $region = DB::table('regions')->insertGetId([
            'country_id' => $country, 'code' => 'LT-SA', 'name' => 'Šiaulių apskritis',
            'native_name' => 'Šiaulių apskritis', 'type' => 'county', 'slug' => 'siauliu-apskritis',
            'search_name' => 'siauliu apskritis', 'source' => 'test', 'external_id' => 'county',
        ]);
        $city = DB::table('cities')->insertGetId([
            'country_id' => $country, 'region_id' => $region, 'name' => 'Šiauliai', 'native_name' => 'Šiauliai',
            'type' => 'city', 'slug' => 'siauliai', 'search_name' => 'siauliai', 'search_aliases' => ' shavli ',
            'labels' => '{"ru":"Шяуляй"}', 'source' => 'test', 'external_id' => '1',
        ]);

        return [$country, $region, $city];
    }
}
