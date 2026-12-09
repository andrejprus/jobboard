<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class GeographyApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_bounded_branches_search_localization_and_selected_city_context(): void
    {
        [$country, $region, $city] = $this->places();
        DB::table('cities')->insert([
            'country_id' => $country, 'region_id' => $region, 'name' => 'Anykščiai', 'native_name' => 'Anykščiai',
            'slug' => 'anyksciai', 'search_name' => 'anyksciai', 'source' => 'test', 'external_id' => '2',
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
            'slug' => 'siauliai', 'search_name' => 'siauliai', 'search_aliases' => ' shavli ',
            'labels' => '{"ru":"Шяуляй"}', 'source' => 'test', 'external_id' => '1',
        ]);

        return [$country, $region, $city];
    }
}
