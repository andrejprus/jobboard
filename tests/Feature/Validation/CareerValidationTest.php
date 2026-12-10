<?php

namespace Tests\Feature\Validation;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\JobCategories\Category;
use App\Models\Resumes\Resume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CareerValidationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_patch_validation_preserves_absent_fields_and_reports_nested_errors(): void
    {
        Sanctum::actingAs($this->seeker());

        $this->patchJson(self::API.'/profile', [
            'first_name' => 'Asta', 'last_name' => 'Petrauskė', 'user_id' => 999,
        ])->assertOk()->assertJsonMissingPath('data.profile.user_id');
        $this->patchJson(self::API.'/profile', ['first_name' => ''])
            ->assertOk()->assertJsonPath('data.profile.first_name', null)->assertJsonPath('data.profile.last_name', 'Petrauskė');
        $this->patchJson(self::API.'/profile', ['preferences' => ['override' => true]])
            ->assertUnprocessable()->assertJsonValidationErrors('preferences');
        $this->patchJson(self::API.'/preferences', ['search_origin' => ['latitude' => 91]])
            ->assertUnprocessable()->assertJsonValidationErrors(['search_origin', 'search_origin.latitude', 'search_origin.longitude']);
    }

    public function test_owned_entries_and_resumes_are_resolved_before_update_validation(): void
    {
        $other = $this->seeker();
        $entry = ProfileEntry::query()->create([
            'user_id' => $other->id, 'type' => 'work', 'data' => ['position' => 'Developer', 'company' => 'Studio'],
        ]);
        $resume = Resume::query()->create(['user_id' => $other->id, 'title' => 'CV', 'language' => 'en', 'visibility' => 'private']);
        Sanctum::actingAs($this->seeker());

        $this->patchJson(self::API.'/profile/entries/'.$entry->id, ['data_json' => '['])
            ->assertNotFound();
        $this->patchJson(self::API.'/resumes/'.$resume->id, ['title' => false])
            ->assertNotFound();
        $this->postJson(self::API.'/profile/entries', ['type' => 'work', 'data_json' => '['])
            ->assertUnprocessable()->assertJsonValidationErrors('data_json');
    }

    public function test_required_fields_and_allowlists_are_preserved_for_nested_resume_content(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $this->postJson(self::API.'/resumes', [
            'title' => 'CV', 'language' => 'en', 'template' => 'classic',
            'content' => ['summary' => 'Developer', 'unexpected' => 'not allowed'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['content', 'content.name']);
        $this->postJson(self::API.'/resumes', ['title' => 'CV', 'language' => 'en'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file', 'content']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_wildcard_existence_errors_identify_the_invalid_input_position(): void
    {
        $category = Category::factory()->create();
        Sanctum::actingAs($this->seeker());

        $this->patchJson(self::API.'/preferences', ['desired_categories' => [$category->id, $category->id + 100]])
            ->assertUnprocessable()->assertJsonValidationErrors(['desired_categories.1'])
            ->assertJsonMissingValidationErrors(['desired_categories.0']);
    }

    public function test_avatar_rejects_an_image_with_a_disallowed_filename_extension(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $image = UploadedFile::fake()->createWithContent('avatar.txt', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aHzcAAAAASUVORK5CYII=',
        ));
        $this->post(self::API.'/profile/avatar', ['avatar' => $image], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('avatar');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_historical_geography_survives_resubmission_and_preserves_catalog_names(): void
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($region, 'Vilnius');
        Sanctum::actingAs($this->seeker());
        $place = ['country_code' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id];
        $this->patchJson(self::API.'/profile', $place)->assertOk()->assertJsonPath('data.profile.city', 'Vilnius');

        $city->update(['is_active' => false]);
        $this->patchJson(self::API.'/profile', $place + ['headline' => 'Engineer', 'city' => 'Override'])
            ->assertOk()->assertJsonPath('data.profile.city', 'Vilnius')->assertJsonPath('data.profile.city_id', $city->id);
        $this->patchJson(self::API.'/profile', ['city' => 'Another override'])->assertOk()
            ->assertJsonPath('data.profile.city', 'Vilnius');
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/profile', $place)->assertUnprocessable()->assertJsonValidationErrors('city_id');
    }

    public function test_an_oversized_active_catalog_list_is_rejected_before_presence_queries(): void
    {
        $ids = Category::factory(21)->create()->modelKeys();
        Sanctum::actingAs($this->seeker());
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->patchJson(self::API.'/preferences', ['desired_categories' => $ids])
                ->assertUnprocessable()->assertJsonValidationErrors('desired_categories');
            $checks = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"categories"')
                && str_contains($query['query'], 'reference_entries'));
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame([], $checks);
    }

    public function test_catalog_checks_do_not_issue_a_query_for_each_list_element(): void
    {
        $ids = Category::factory(15)->create()->modelKeys();
        Sanctum::actingAs($this->seeker());

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $this->patchJson(self::API.'/preferences', ['desired_categories' => $ids])->assertOk();
            $checks = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '"categories"')
                && str_contains($query['query'], 'reference_entries'));
        } finally {
            DB::disableQueryLog();
        }

        $this->assertCount(1, $checks);
    }
}
