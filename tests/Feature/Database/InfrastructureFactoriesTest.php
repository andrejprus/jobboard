<?php

namespace Tests\Feature\Database;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Messaging\MessageAttachment;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InfrastructureFactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_geography_factories_create_searchable_settlements_in_both_hierarchies(): void
    {
        $city = City::factory()->create(['name' => 'Lintų Miestas', 'labels' => ['de' => 'Finkenstadt']]);
        $region = $city->region;
        $country = $city->country;
        $this->assertTrue($region->country->is($country));
        $this->assertTrue($country->cities()->firstOrFail()->is($city));
        $this->assertFalse($country->directCities()->exists());
        $this->getJson('/api/v1/locations/search?q=Finkenstadt&locale=de')
            ->assertOk()->assertJsonPath('data.0.id', $city->id)->assertJsonPath('data.0.name', 'Finkenstadt');

        $directCountry = Country::factory()->create(['allows_direct_cities' => true]);
        $directCity = City::factory()->directlyIn($directCountry)->create();
        $this->assertNull($directCity->region);
        $this->assertTrue($directCountry->directCities()->firstOrFail()->is($directCity));
        $this->assertFalse($directCountry->cities()->exists());
        $this->getJson('/api/v1/countries?code='.$directCountry->code)
            ->assertOk()->assertJsonPath('data.0.cities_count', 1)->assertJsonPath('data.0.regions_count', 0);
    }

    public function test_country_and_region_must_match_at_the_database_boundary(): void
    {
        $region = Region::factory()->create();
        $other = Country::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');
        City::factory()->for($region)->create(['country_id' => $other->id]);
    }

    public function test_attachment_factory_preserves_order_privacy_and_cascade(): void
    {
        $later = MessageAttachment::factory()->create(['position' => 1]);
        $message = $later->message;
        $earlier = MessageAttachment::factory()->for($message)->create();
        $this->assertTrue($earlier->message->is($message));
        $this->assertSame([$earlier->id, $later->id], $message->attachments()->pluck('id')->all());
        $this->assertArrayNotHasKey('storage_path', $earlier->toArray());

        $message->delete();
        $this->assertModelMissing($earlier);
        $this->assertModelMissing($later);
    }

    public function test_attachment_positions_are_unique_per_message(): void
    {
        $attachment = MessageAttachment::factory()->create();
        $anotherMessageAttachment = MessageAttachment::factory()->create();
        $this->assertSame($attachment->position, $anotherMessageAttachment->position);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('UNIQUE constraint failed: message_attachments.message_id, message_attachments.position');
        MessageAttachment::factory()->for($attachment->message)->create();
    }

    public function test_setting_factories_resolve_the_same_values_as_the_application(): void
    {
        $updater = User::factory()->admin()->create();
        $this->assertTrue(PlatformSetting::get('registration_enabled'));
        $platform = PlatformSetting::factory()->for($updater, 'updater')->create(['value' => false]);
        $this->assertTrue($platform->updater->is($updater));
        $this->assertFalse(PlatformSetting::get('registration_enabled'));

        $candidate = UserSetting::factory()->create(['data' => ['notify_messages' => false]])->user;
        $this->assertSame('candidate', $candidate->cabinet());
        $this->assertFalse(UserSetting::resolve($candidate)['notify_messages']);
        $this->assertTrue(UserSetting::resolve($candidate)['notify_application_updates']);
    }
}
