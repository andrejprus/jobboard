<?php

namespace Tests\Feature\Jobs;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class JobSearchCenterTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_JOBS = '/api/v1/public/jobs';

    private const CANDIDATE = '/api/v1/candidate';

    public function test_salary_order_only_includes_public_comparable_amounts(): void
    {
        $lower = $this->vacancy(['min' => '2000.01', 'max' => '2500']);
        $higher = $this->vacancy(['min' => '2400', 'max' => '3000']);
        $this->vacancy(['min' => '9000', 'currency' => 'USD']);
        $this->vacancy(['min' => '9000', 'period' => 'yearly']);
        $this->vacancy(['min' => '9000', 'visible' => false]);
        $this->vacancy(['min' => '2700']);

        $params = http_build_query([
            'salary_currency' => 'EUR', 'salary_period' => 'monthly',
            'salary_min' => '2200', 'salary_max' => '2600', 'sort' => 'salary_desc',
        ]);

        $this->getJson(self::PUBLIC_JOBS.'?'.$params)->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $higher->id)->assertJsonPath('data.1.id', $lower->id);

        $this->getJson(self::PUBLIC_JOBS.'?sort=salary_asc')->assertUnprocessable()
            ->assertJsonValidationErrors(['salary_currency', 'salary_period']);
        $this->getJson(self::PUBLIC_JOBS.'?salary_currency=EUR&salary_period=monthly&salary_min=100.001')
            ->assertUnprocessable()->assertJsonValidationErrors('salary_min');
    }

    public function test_candidate_search_and_saved_filters_match_public_search(): void
    {
        $matching = $this->vacancy([], ['work_format' => 'remote', 'experience_min' => 0, 'location' => ['visa_sponsorship' => true]]);
        $this->vacancy([], ['work_format' => 'remote', 'experience_min' => 2, 'location' => ['visa_sponsorship' => true]]);
        $this->vacancy([], ['work_format' => 'remote', 'location' => ['visa_sponsorship' => true]]);
        $params = ['work_mode' => 'remote', 'no_experience' => '1', 'visa_sponsorship' => '1', 'sort' => 'latest'];
        $query = http_build_query($params);

        $this->getJson(self::PUBLIC_JOBS.'?'.$query)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);
        $this->actingAs(User::factory()->seeker()->create());
        $this->getJson(self::CANDIDATE.'/jobs?'.$query)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);
        $this->postJson(self::CANDIDATE.'/saved-searches', ['title' => 'Search', ...$params])
            ->assertCreated()->assertJsonPath('data.filters.no_experience', '1')
            ->assertJsonPath('data.filters.work_mode', 'remote');
    }

    public function test_saved_searches_reach_matches_on_both_sides_of_a_batch_boundary(): void
    {
        $owner = User::factory()->seeker()->create();
        $this->actingAs($owner);
        $endpoint = self::CANDIDATE.'/saved-searches';
        foreach (range(1, 51) as $index) {
            $this->postJson($endpoint, ['title' => 'Search '.$index, 'q' => 'keyword'.str_pad((string) $index, 3, '0', STR_PAD_LEFT)])->assertCreated();
        }
        $this->getJson($endpoint)->assertOk()->assertJsonPath('meta.total', 51);
        $this->vacancy([])->update(['title' => 'keyword001']);
        $this->vacancy([])->update(['title' => 'keyword051']);
        $this->vacancy([])->update(['title' => 'unrelated']);
        $this->getJson(self::CANDIDATE.'/saved-matches')->assertOk()->assertJsonPath('meta.total', 2);
        $this->actingAs(User::factory()->seeker()->create());
        $this->getJson(self::CANDIDATE.'/saved-matches')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_saved_search_filters_are_replaced_in_place_and_only_by_the_owner(): void
    {
        $endpoint = self::CANDIDATE.'/saved-searches';
        $owner = User::factory()->seeker()->create();
        $this->actingAs($owner);
        $id = $this->postJson($endpoint, ['title' => 'My search', 'search' => 'php', 'has_salary' => true])
            ->assertCreated()->json('data.id');
        $url = $endpoint.'/'.$id;
        $update = ['q' => 'Laravel', 'work_mode' => 'hybrid'];

        $this->putJson($url, ['q' => str_repeat('x', 151)])->assertUnprocessable();
        $this->getJson($endpoint)->assertJsonPath('data.0.filters.search', 'php');
        $this->actingAs(User::factory()->seeker()->create());
        $this->putJson($url, $update)->assertNotFound();
        $this->actingAs($owner);
        foreach (range(1, 2) as $attempt) {
            $this->putJson($url, $update)->assertOk()->assertJsonPath('data.id', $id)
                ->assertJsonPath('data.title', 'My search')->assertJsonPath('data.filters.q', 'Laravel')
                ->assertJsonMissingPath('data.filters.search')->assertJsonMissingPath('data.filters.has_salary');
        }
        $this->getJson($endpoint)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.filters.work_mode', 'hybrid');
        $this->putJson($url, [])->assertOk()->assertJsonCount(0, 'data.filters');
    }

    public function test_radius_matches_other_cities_and_rejects_missing_center(): void
    {
        $country = Country::factory()->create(['code' => 'XY', 'allows_direct_cities' => true]);
        $center = City::factory()->for($country)->create(['latitude' => 54.69, 'longitude' => 25.28, 'region_id' => null]);
        $neighbor = City::factory()->for($country)->create(['latitude' => 54.60, 'longitude' => 25.14, 'region_id' => null]);
        $far = City::factory()->for($country)->create(['latitude' => 55.70, 'longitude' => 21.14, 'region_id' => null]);
        $withoutCoordinates = City::factory()->for($country)->create(['latitude' => null, 'longitude' => null, 'region_id' => null]);

        $nearby = $this->vacancy([], ['location' => ['country' => 'XY', 'city_id' => $neighbor->id]]);
        $this->vacancy([], ['location' => ['country' => 'XY', 'city_id' => $far->id]]);
        $this->vacancy([], ['location' => ['country' => 'XY']]);

        $this->getJson(self::PUBLIC_JOBS."?country_code=XY&city_id={$center->id}&radius_km=20")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $nearby->id);
        $this->getJson(self::PUBLIC_JOBS.'?radius_km=20')->assertUnprocessable()->assertJsonValidationErrors('radius_km');
        $this->getJson(self::PUBLIC_JOBS."?country_code=XY&city_id={$withoutCoordinates->id}&radius_km=20")
            ->assertUnprocessable()->assertJsonValidationErrors('radius_km');
    }

    public function test_radius_uses_complete_valid_coordinates_and_wraps_the_date_line(): void
    {
        $country = Country::factory()->create(['code' => 'XY', 'allows_direct_cities' => true]);
        $center = City::factory()->for($country)->create(['latitude' => 0, 'longitude' => 179.85, 'region_id' => null]);
        $neighbor = City::factory()->for($country)->create(['latitude' => 0, 'longitude' => -179.95, 'region_id' => null]);
        $inactive = City::factory()->for($country)->create(['latitude' => 0, 'longitude' => -179.95, 'region_id' => null, 'is_active' => false]);
        $form = ['country' => 'XY', 'city_id' => $neighbor->id];
        $fallback = $this->vacancy([], ['location' => ['latitude' => 75, ...$form]]);
        $explicit = $this->vacancy([], ['location' => ['latitude' => '0.0', 'longitude' => '179.95', ...$form]]);
        $this->vacancy([], ['location' => ['latitude' => 0, 'longitude' => 1, ...$form]]);
        $this->vacancy([], ['location' => ['latitude' => 'invalid', 'longitude' => 179.95, ...$form]]);
        $this->vacancy([], ['location' => ['country' => 'XY', 'city_id' => $inactive->id]]);

        $result = $this->getJson(self::PUBLIC_JOBS."?country_code=XY&city_id={$center->id}&radius_km=25")
            ->assertOk()->assertJsonPath('meta.total', 2)->json('data');
        $this->assertEqualsCanonicalizing([$fallback->id, $explicit->id], array_column($result, 'id'));
    }

    public function test_saved_matches_batch_profession_and_radius_lookups(): void
    {
        $this->freezeTime();
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Operations']);
        $profession = $catalog->write('professions', null, ['name' => 'Platform engineer', 'parent_id' => $category->registry_id]);
        $catalog->write('positions', null, [
            'name' => 'System engineer', 'parent_id' => $profession->id, 'labels' => ['lt' => 'Auditas 100%_A'],
        ]);
        $country = Country::factory()->create(['code' => 'XY', 'allows_direct_cities' => true]);
        $east = City::factory()->for($country)->create(['latitude' => 0, 'longitude' => 0, 'region_id' => null]);
        $west = City::factory()->for($country)->create(['latitude' => 0, 'longitude' => -30, 'region_id' => null]);
        $this->actingAs(User::factory()->seeker()->create());
        $filters = ['country_code' => 'XY', 'city_id' => $east->id, 'radius_km' => 25, 'profession_id' => $profession->id];
        $save = self::CANDIDATE.'/saved-searches';
        $this->postJson($save, ['title' => 'East search', ...$filters])->assertCreated();

        $easternJob = $this->vacancy([], ['location' => ['country' => 'XY', 'city_id' => (string) $east->id]]);
        $easternJob->update(['title' => 'Vyresnysis auditas 100%_a']);
        $westernJob = $this->vacancy([], ['location' => ['country' => 'XY', 'latitude' => 0, 'longitude' => -30]]);
        $westernJob->update(['title' => 'Senior platform engineer']);
        $irrelevant = $this->vacancy([], ['location' => ['country' => 'XY', 'city_id' => $west->id]]);
        $irrelevant->update(['title' => 'Platform security architect']);

        $matches = self::CANDIDATE.'/saved-matches';
        $this->getJson($matches)->assertOk()->assertJsonPath('data.0.id', $easternJob->id);
        $baseline = $this->countQueries(fn () => $this->getJson($matches)->assertOk()->assertJsonPath('meta.total', 1));

        for ($number = 1; $number <= 9; $number++) {
            $this->postJson($save, ['title' => 'West search '.$number, ...$filters, 'city_id' => $west->id])->assertCreated();
        }
        $expanded = $this->countQueries(fn () => $this->getJson($matches)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $westernJob->id)->assertJsonPath('data.1.id', $easternJob->id));
        $this->assertSame($baseline, $expanded);
    }

    public function test_relevance_and_latest_use_stable_bounded_pages(): void
    {
        $exact = $this->vacancy([], ['summary' => 'Exact title']);
        $exact->update(['title' => 'Platform engineer', 'published_at' => now()->subDays(3)]);
        $partial = $this->vacancy([], ['summary' => 'Title contains search']);
        $partial->update(['title' => 'Senior platform engineer', 'published_at' => now()->subDays(2)]);
        $recent = JobListing::factory()->count(10)->create([
            'title' => 'Engineering vacancy',
            'description' => 'Apply as a platform engineer',
            'published_at' => now()->subDay(),
        ]);
        $query = self::PUBLIC_JOBS.'?q=platform+engineer';

        $this->getJson($query)->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('meta.total', 12)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.id', $exact->id)->assertJsonPath('data.1.id', $partial->id);
        $this->getJson($query.'&sort=latest')->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.id', $recent->last()->id);
        $this->getJson($query.'&sort=latest&page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $partial->id)->assertJsonPath('data.1.id', $exact->id);
    }

    public function test_relevance_ranks_literal_exact_and_partial_titles_before_description_matches(): void
    {
        $exact = JobListing::factory()->published()->create(['title' => 'platform_100%', 'published_at' => now()->subDays(3)]);
        $partial = JobListing::factory()->published()->create(['title' => 'Senior PLATFORM_100%', 'published_at' => now()->subDays(2)]);
        $description = JobListing::factory()->published()->create([
            'title' => 'Generic vacancy', 'description' => 'Our opening is Platform_100%.',
        ]);
        JobListing::factory()->published()->create(['title' => 'PlatformX100ABC']);

        $result = $this->getJson(self::PUBLIC_JOBS.'?'.http_build_query(['q' => 'Platform_100%']))
            ->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        $this->assertSame([$exact->id, $partial->id, $description->id], array_column($result, 'id'));
    }

    public function test_publication_order_uses_creation_time_for_legacy_jobs(): void
    {
        $earlier = JobListing::factory()->published()->create(['published_at' => now()->subDays(3)]);
        $legacy = JobListing::factory()->published()->create(['published_at' => null, 'created_at' => now()->subDays(2)]);
        $later = JobListing::factory()->published()->create(['published_at' => now()->subDay()]);

        $query = self::PUBLIC_JOBS.'?sort=';
        $this->getJson($query.'latest')->assertOk()->assertJsonPath('data.0.id', $later->id)
            ->assertJsonPath('data.1.id', $legacy->id)->assertJsonPath('data.2.id', $earlier->id);
        $this->getJson($query.'oldest')->assertOk()->assertJsonPath('data.0.id', $earlier->id)
            ->assertJsonPath('data.1.id', $legacy->id)->assertJsonPath('data.2.id', $later->id);
        $legacy->update(['published_at' => now()]);
        $this->getJson($query.'latest')->assertOk()->assertJsonPath('data.0.id', $legacy->id);
    }

    public function test_structured_filters_match_active_references_and_all_selected_values(): void
    {
        $matching = $this->vacancy([], [
            'career_level' => 'junior', 'education_level' => 'bachelor',
            'benefit_codes' => ['health_insurance'],
            'languages' => [['language' => 'en'], ['language' => 'lt']],
            'location' => ['relocation' => true],
        ]);
        $type = JobType::factory()->create(['name' => 'Internship', 'slug' => 'internship']);
        $matching->company->forceFill(['verified_at' => now()])->save();
        $matching->update(['title' => 'Platform Engineering Intern', 'job_type_id' => $type->id, 'published_at' => now()->subHours(6)]);
        $skills = Skill::factory()->count(2)->create();
        $matching->skills()->attach($skills->modelKeys());

        $category = ReferenceEntry::query()->insertGetId([
            'kind' => 'categories', 'code' => 'engineering-fixture', 'name' => 'Engineering', 'native_id' => $matching->category_id,
        ]);
        $subcategory = ReferenceEntry::query()->insertGetId([
            'kind' => 'subcategories', 'code' => 'platform-fixture', 'name' => 'Platform', 'parent_id' => $category,
        ]);
        $profession = ReferenceEntry::query()->insertGetId([
            'kind' => 'professions', 'code' => 'platform-fixture', 'name' => 'Site Reliability Engineer', 'parent_id' => $subcategory,
        ]);
        ReferenceEntry::query()->insert([
            'kind' => 'positions', 'code' => 'platform-intern-fixture', 'name' => 'Platform Engineering Intern', 'parent_id' => $profession,
        ]);
        $form = $matching->jobFormDetails;
        $form->update(['data' => [...$form->data, 'subcategory_id' => $subcategory]]);
        $other = $this->vacancy([], [...$form->data, 'languages' => [['language' => 'en']]]);
        $other->update(['company_id' => $matching->company_id, 'category_id' => $matching->category_id, 'title' => $matching->title, 'job_type_id' => $type->id]);
        $other->skills()->attach($skills->first()->id);

        $params = http_build_query([
            'profession_id' => $profession, 'category_id' => $matching->category_id, 'subcategory_id' => $subcategory,
            'company_id' => $matching->company_id, 'experience_level' => 'junior', 'education_level' => 'bachelor',
            'skills' => $skills->modelKeys(), 'languages' => ['en', 'lt'], 'benefits' => ['health_insurance'],
            'relocation' => 1, 'internship' => 1, 'verified_company' => 1, 'published_within' => 1, 'only_new' => 1,
        ]);
        $this->getJson(self::PUBLIC_JOBS.'?'.$params)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $matching->id);
        $this->getJson(self::PUBLIC_JOBS.'?skills[0][key]=1&languages[0][key]=en&benefits[0][key]=test')
            ->assertUnprocessable()->assertJsonValidationErrors(['skills.0', 'languages.0', 'benefits.0']);
        $this->getJson(self::PUBLIC_JOBS.'?category_id='.$other->category_id.'&subcategory_id[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors('subcategory_id');

        $this->getJson('/api/v1/public/companies?id='.$matching->company_id)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $matching->company_id);
        $this->getJson('/api/v1/public/references/professions?ids[]='.$profession)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $profession);
    }

    public function test_required_driving_licences_exclude_preferred_ones_and_numeric_hours_filter_consistently(): void
    {
        $licence = ReferenceEntry::query()->where('kind', 'certifications')->where('code', 'driving-licence-b')->sole()->id;
        $conditions = ['conditions' => ['weekly_hours' => '37.5']];
        $job = $this->vacancy([], $conditions + ['required_certification_ids' => [$licence]]);
        $this->vacancy([], $conditions + ['preferred_certification_ids' => [$licence]]);
        $this->getJson(self::PUBLIC_JOBS.'?max_weekly_hours=38&driving_license_required=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $job->id);
        $this->getJson(self::PUBLIC_JOBS.'?max_weekly_hours=37')->assertOk()->assertJsonPath('meta.total', 0);
    }

    private function vacancy(array $salary, array $details = []): JobListing
    {
        $job = JobListing::factory()->create();
        $job->jobFormDetails()->create(['data' => [
            'salary' => $salary + ['currency' => 'EUR', 'period' => 'monthly', 'visible' => true],
            ...$details,
        ]]);

        return $job;
    }

    private function countQueries(callable $request): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        try {
            $request();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
