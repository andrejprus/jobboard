<?php

namespace Tests\Feature\CandidatePreferences;

use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_private_preferences_resolve_legacy_location_codes_and_names(): void
    {
        $candidate = $this->seeker();
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilnius County');
        $city = $this->geographicCity($region, 'First example city');
        $city->update(['code' => null]);
        $named = $this->geographicCity($region, 'N%_ City');
        $this->geographicCity($region, 'N other City')->update(['code' => null]);
        Profile::query()->create(['user_id' => $candidate->id, 'data' => ['preferences' => [
            'countries' => [' lt '], 'cities' => ['CITY-'.$city->id, 'n%_ city', ''],
        ]]]);

        Sanctum::actingAs($candidate);
        $response = $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('data.preferred_countries', ['LT']);
        self::assertEqualsCanonicalizing([$city->id, $named->id], $response->json('data.preferred_cities'));
    }

    public function test_private_preferences_accept_optional_fields_without_overwriting_legacy_data(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $category = Category::factory()->create();
        Profile::query()->create(['user_id' => $candidate->id, 'data' => [
            'headline' => 'Architect', 'preferences' => ['desired_positions' => ['Architect'], 'available_from' => '2027-01-02'],
        ]]);

        $this->getJson(self::API.'/preferences')->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson(self::API.'/preferences')->assertForbidden();

        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('data.desired_job_title', 'Architect')
            ->assertJsonPath('data.availability_date', '2027-01-02');

        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Backend engineer',
            'desired_categories' => [$category->id],
            'expected_salary_min' => '3300.25',
            'expected_salary_max' => '4800',
            'expected_salary_currency' => 'EUR',
            'expected_salary_period' => 'monthly',
            'expected_salary_tax_type' => 'gross',
            'willing_to_travel' => false,
            'remote_work_preference' => 'preferred',
            'job_search_status' => 'open_to_offers',
            'search_origin' => ['latitude' => 54.687, 'longitude' => 25.279],
        ])->assertOk()
            ->assertJsonPath('data.desired_job_title', 'Backend engineer')
            ->assertJsonPath('data.expected_salary_min', '3300.25')
            ->assertJsonPath('data.expected_salary_max', '4800.00')
            ->assertJsonPath('data.willing_to_travel', false)
            ->assertJsonPath('data.willing_to_relocate', null)
            ->assertJsonPath('data.search_origin.latitude', 54.687);

        $data = Profile::query()->where('user_id', $candidate->id)->value('data');
        $this->assertSame('Architect', $data['headline']);
        $this->assertSame(['Architect'], $data['preferences']['desired_positions']);

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('data.desired_job_title', null)
            ->assertJsonPath('data.search_origin', null);

        Sanctum::actingAs($this->employer());
        $this->getJson("/api/v1/employer/candidates/{$candidate->id}")
            ->assertOk()->assertJsonMissingPath('data.profile.job_preferences')->assertJsonMissingPath('data.preferences.search_origin')
            ->assertDontSee('54.687');
    }

    public function test_catalog_choices_and_availability_round_trip(): void
    {
        $candidate = $this->seeker();
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $region = $county->id;
        $city = $this->geographicCity($county, 'Vilnius')->id;
        $industry = $this->reference('industries', 'technology-fixture', 'Technology');
        $this->reference('contract_types', 'permanent-fixture', 'Permanent');
        $employment = JobType::factory()->create();
        Sanctum::actingAs($candidate);

        $patch = [
            'preferred_industries' => [$industry],
            'preferred_countries' => ['LT'],
            'preferred_regions' => [$region],
            'preferred_cities' => [$city],
            'preferred_employment_types' => [$employment->id],
            'preferred_work_modes' => ['hybrid'],
            'preferred_contract_types' => ['permanent-fixture'],
            'preferred_schedule' => 'Monday to Friday',
            'search_radius' => 28,
            'availability_date' => '2027-03-01',
            'notice_period' => 0,
            'willing_to_relocate' => true,
        ];

        $this->patchJson(self::API.'/preferences', $patch)->assertOk()
            ->assertJsonPath("places.regions.$region.country_id", $county->country_id)
            ->assertJsonPath("places.cities.$city.region_id", $region);
        $this->getJson(self::API.'/preferences')->assertOk()->assertJson(['data' => $patch])
            ->assertJsonPath("places.regions.$region.name", 'Vilniaus apskritis')
            ->assertJsonPath("places.cities.$city.name", 'Vilnius');
        $this->patchJson(self::API.'/preferences', ['willing_to_relocate' => null, 'preferred_cities' => []])
            ->assertOk()->assertJsonPath('data.willing_to_relocate', null)->assertJsonPath('data.preferred_cities', []);
    }

    public function test_employer_search_uses_current_and_legacy_preferences_with_the_same_privacy_scope(): void
    {
        $candidate = $this->seeker();
        $legacy = $this->seeker();
        $hidden = $this->seeker();
        $overBudget = $this->seeker();
        $legacyValues = [
            'work_formats' => ['Hybrid'], 'available_from' => '2027-03-01', 'relocate' => true,
            'minimum_salary' => '3500.25', 'currency' => 'eur', 'salary_period' => 'month',
        ];
        Profile::query()->create(['user_id' => $legacy->id, 'data' => ['preferences' => $legacyValues]]);
        Profile::query()->create(['user_id' => $candidate->id, 'data' => ['preferences' => [
            ...$legacyValues, 'available_from' => '2028-01-01', 'work_formats' => ['Remote'], 'relocate' => false,
        ]]]);
        $current = [
            'preferred_work_modes' => ['hybrid'], 'availability_date' => '2027-03-01',
            'willing_to_relocate' => true, 'expected_salary_min' => '3500.25',
            'expected_salary_currency' => 'EUR', 'expected_salary_period' => 'monthly',
        ];
        foreach ([$candidate, $hidden, $overBudget] as $user) {
            Sanctum::actingAs($user);
            $this->patchJson(self::API.'/preferences', [
                ...$current, 'expected_salary_min' => $user->is($overBudget) ? '3500.26' : '3500.25',
            ])->assertOk();
        }
        $hidden->settings()->create(['data' => ['profile_audience' => 'private']]);

        $employer = $this->employer();
        Sanctum::actingAs($employer);
        $url = '/api/v1/employer/candidate-search?'.http_build_query([
            'work_format' => 'hybrid', 'available_by' => '2027-03-01', 'relocate' => 1,
            'salary_max' => '3500.25', 'currency' => 'EUR',
        ]);
        $results = $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->assertEqualsCanonicalizing([$candidate->id, $legacy->id], array_column($results->json('data'), 'id'));
        $results->assertJsonMissingPath('data.0.profile.job_preferences');

        Sanctum::actingAs($legacy);
        $this->patchJson(self::API.'/preferences', ['availability_date' => null, 'preferred_work_modes' => []])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id);
    }

    public function test_employer_matching_uses_written_preferences_without_penalizing_unknown_values(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $city = $this->geographicCity($this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis'), 'Vilnius');
        $job = JobListing::factory()->for($employer->company)->create([
            'country' => 'Lithuania', 'city' => 'Vilnius',
            'matching_requirements' => [
                'work_format' => 'hybrid', 'maximum_salary' => '3500.25', 'salary_currency' => 'EUR', 'salary_period' => 'month',
            ],
        ]);
        JobFormDetails::query()->create(['job_id' => $job->id, 'data' => [
            'location' => ['country' => 'LT', 'city_id' => $city->id],
            'salary' => ['basis' => 'gross'],
        ]]);
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', [
            'preferred_work_modes' => ['hybrid'], 'preferred_cities' => [$city->id],
            'expected_salary_min' => '3500.25', 'expected_salary_currency' => 'EUR',
            'expected_salary_period' => 'monthly', 'expected_salary_tax_type' => 'gross',
        ])->assertOk();

        $url = "/api/v1/employer/jobs/{$job->id}/matches";
        Sanctum::actingAs($employer);
        $this->getJson($url)->assertOk()
            ->assertJsonPath('candidates.data.0.matching.criteria.work_format.score', 1)
            ->assertJsonPath('candidates.data.0.matching.criteria.location.score', 1)
            ->assertJsonPath('candidates.data.0.matching.criteria.salary.score', 1);

        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', ['expected_salary_tax_type' => 'net', 'preferred_work_modes' => []])->assertOk();
        Sanctum::actingAs($employer);
        $this->getJson($url)->assertOk()->assertJsonPath('candidates.data.0.matching.measured_criteria', 1)
            ->assertJsonPath('candidates.data.0.matching.criteria.salary.score', null)
            ->assertJsonPath('candidates.data.0.matching.criteria.work_format.score', null)
            ->assertJsonPath('candidates.data.0.matching.percent', 100);
    }

    public function test_location_hierarchy_and_salary_range_are_validated_across_partial_updates(): void
    {
        $candidate = $this->seeker();
        $vilnius = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis')->id;
        $riga = $this->geographicCity($this->geographicRegion('LV', 'LV-RIX', 'Rīga'), 'Rīga')->id;
        Sanctum::actingAs($candidate);

        $this->patchJson(self::API.'/preferences', [
            'preferred_countries' => ['LT'], 'preferred_regions' => [$vilnius],
            'expected_salary_min' => '2500.00', 'expected_salary_currency' => 'EUR', 'expected_salary_period' => 'monthly',
        ])->assertOk();

        $this->patchJson(self::API.'/preferences', ['preferred_cities' => [$riga], 'expected_salary_max' => '2400.99'])
            ->assertUnprocessable()->assertJsonValidationErrors(['preferred_cities.0', 'expected_salary_max']);

        $this->patchJson(self::API.'/preferences', ['preferred_contract_types' => ['missing'], 'search_origin' => ['latitude' => 55]])
            ->assertUnprocessable()->assertJsonValidationErrors(['preferred_contract_types.0', 'search_origin.longitude']);

        $this->getJson(self::API.'/preferences')->assertOk()
            ->assertJsonPath('data.preferred_cities', [])->assertJsonPath('data.expected_salary_max', null);
    }

    public function test_structured_preferences_rank_matching_jobs_and_leave_unavailable_job_details_neutral(): void
    {
        $candidate = $this->seeker();
        $match = $this->job('Backend engineer', [
            'work_format' => 'remote',
            'salary' => ['min' => '3200.00', 'max' => '4700.00', 'period' => 'monthly', 'currency' => 'EUR', 'basis' => 'gross', 'visible' => true],
            'conditions' => ['starts_on' => today()->addDays(30)->toDateString(), 'travel_percent' => 0, 'schedule' => 'Flexible hours'],
        ]);
        $legacy = $this->job('Backend engineer without structured data', null);
        $mismatch = $this->job('Backend engineer with travel', [
            'work_format' => 'onsite',
            'salary' => ['min' => '1200.00', 'max' => '1700.00', 'period' => 'monthly', 'currency' => 'EUR', 'basis' => 'gross', 'visible' => true],
            'conditions' => ['starts_on' => today()->addDays(1)->toDateString(), 'travel_percent' => 60, 'schedule' => 'Night shifts'],
        ]);
        $this->job('Designer', []);
        $this->job('Backend engineer on a closed listing', [], ['status' => 'closed']);

        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Backend engineer',
            'preferred_work_modes' => ['remote'],
            'remote_work_preference' => 'preferred',
            'preferred_schedule' => 'Flexible',
            'expected_salary_min' => '3000',
            'expected_salary_max' => '5000',
            'expected_salary_currency' => 'EUR',
            'expected_salary_period' => 'monthly',
            'expected_salary_tax_type' => 'gross',
            'availability_date' => today()->addDays(10)->toDateString(),
            'willing_to_travel' => false,
        ])->assertOk();

        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('data.1.id', $legacy->id)
            ->assertJsonPath('data.2.id', $mismatch->id);

        $this->patchJson(self::API.'/preferences', ['job_search_status' => 'temporarily_unavailable'])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_radius_changes_ranking_by_actual_distance_and_does_not_infer_missing_coordinates(): void
    {
        $candidate = $this->seeker();
        $nearby = $this->job('Backend engineer nearby', ['location' => ['latitude' => 54.689, 'longitude' => 25.280]]);
        $outside = $this->job('Backend engineer far away', ['location' => ['latitude' => 52.23, 'longitude' => 21.01]]);
        $unknown = $this->job('Backend engineer without coordinates', ['location' => []]);
        Sanctum::actingAs($candidate);

        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Backend engineer',
            'search_radius' => 20, 'search_origin' => ['latitude' => 54.687, 'longitude' => 25.279],
        ])->assertOk();

        $this->getJson(self::API.'/recommendations')->assertOk()
            ->assertJsonPath('data.0.id', $nearby->id)
            ->assertJsonPath('data.1.id', $unknown->id)
            ->assertJsonPath('data.2.id', $outside->id);
    }

    public function test_empty_preferences_allow_recent_vacancies_until_the_candidate_pauses_recommendations(): void
    {
        Sanctum::actingAs($this->seeker());
        $older = $this->job('Earlier vacancy', null, ['published_at' => now()->subDays(2)]);
        $recent = $this->job('Recent vacancy', null, ['published_at' => now()->subDay()]);
        $this->job('Closed vacancy', null, ['status' => 'closed', 'published_at' => now()]);

        foreach ([null, 'open_to_offers', 'active_search'] as $status) {
            $this->patchJson(self::API.'/preferences', ['job_search_status' => $status])->assertOk();
            $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 2)
                ->assertJsonPath('data.0.id', $recent->id)->assertJsonPath('data.1.id', $older->id);
        }
        foreach (['temporarily_unavailable', 'not_interested'] as $status) {
            $this->patchJson(self::API.'/preferences', ['job_search_status' => $status])->assertOk();
            $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 0);
        }
    }

    public function test_blank_location_preferences_do_not_query_any_geographic_catalog(): void
    {
        Sanctum::actingAs($this->seeker());
        DB::enableQueryLog();
        try {
            $this->getJson(self::API.'/preferences')->assertOk()->assertJsonPath('places', [
                'countries' => [], 'regions' => [], 'cities' => [],
            ]);
            $geographicQueries = array_filter(DB::getQueryLog(), fn (array $entry) => preg_match('/from "(countries|regions|cities)"/', $entry['query']));
            $this->assertSame([], array_values(array_column($geographicQueries, 'query')));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_catalog_industry_contract_and_required_business_travel_affect_recommendations(): void
    {
        $industry = $this->reference('industries', 'technology-careers-fixture', 'Technology Careers');
        $this->reference('contract_types', 'permanent-careers-fixture', 'Permanent Careers');
        $employer = $this->employer();
        $company = $employer->company;
        $company->publicProfile()->updateOrCreate([], ['industry' => 'Technology Careers']);
        $match = $this->job('Engineer matching the settings', [
            'conditions' => ['contract_type' => 'permanent-careers-fixture', 'business_travel_required' => false],
        ], ['company_id' => $company->id]);
        $travel = $this->job('Engineer travelling', [
            'conditions' => ['contract_type' => 'Permanent Careers', 'business_travel_required' => true],
        ], ['company_id' => $company->id]);
        $neutral = $this->job('Engineer with unspecified type of contract', null);

        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Engineer',
            'preferred_industries' => [$industry], 'preferred_contract_types' => ['permanent-careers-fixture'],
            'willing_to_travel' => false,
        ])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('data.1.id', $travel->id)
            ->assertJsonPath('data.2.id', $neutral->id);

        $this->patchJson(self::API.'/preferences', ['willing_to_travel' => true])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('data.0.id', $travel->id);
    }

    public function test_recommendations_prefer_canonical_company_industry_and_read_legacy_labels_only_without_an_id(): void
    {
        $industry = $this->reference('industries', 'technology-industry-fixture', 'Technology Industry');
        $other = $this->reference('industries', 'food-industry-fixture', 'Food Industry');
        $canonical = $this->employer()->company;
        $canonical->publicProfile()->updateOrCreate([], ['industry_id' => $industry]);
        $matching = $this->job('Canonical industry', null, ['company_id' => $canonical->id]);
        $legacy = $this->employer()->company;
        $legacy->publicProfile()->updateOrCreate([], ['industry' => 'Technology Industry']);
        $older = $this->job('Legacy industry', null, ['company_id' => $legacy->id]);
        $conflict = $this->employer()->company;
        $conflict->publicProfile()->updateOrCreate([], ['industry_id' => $other, 'industry' => 'Technology Industry']);
        $this->job('Different canonical industry', null, ['company_id' => $conflict->id]);

        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', ['preferred_industries' => [$industry]])->assertOk();
        $ids = $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 2)->json('data.*.id');
        $this->assertEqualsCanonicalizing([$matching->id, $older->id], $ids);
    }

    public function test_remote_country_limit_overrides_the_employers_listed_office_country(): void
    {
        $eligible = $this->job('Engineer can work from Lithuania', [
            'work_format' => 'remote', 'location' => ['country' => 'DE', 'remote_countries' => ['LT']],
        ]);
        $this->job('Engineer can only work from Germany', [
            'work_format' => 'remote', 'location' => ['country' => 'LT', 'remote_countries' => ['DE']],
        ], ['country' => 'Lithuania']);
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', ['preferred_countries' => ['LT']])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $eligible->id);
    }

    public function test_radius_uses_directory_coordinates_for_one_chosen_city_and_the_vacancy_city(): void
    {
        $region = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $center = $this->geographicCity($region, 'Vilnius');
        $center->update(['latitude' => 54.68, 'longitude' => 25.28]);
        $nearby = $this->geographicCity($region, 'Nearby');
        $nearby->update(['latitude' => 54.70, 'longitude' => 25.29]);
        $outside = $this->geographicCity($region, 'Distant');
        $outside->update(['latitude' => 55.82, 'longitude' => 24.94]);
        $near = $this->job('Engineer with city coordinates', ['location' => ['city_id' => $nearby->id]]);
        $far = $this->job('Engineer outside the radius', ['location' => ['city_id' => $outside->id]]);
        $unknown = $this->job('Engineer with unknown city', null);

        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Engineer', 'preferred_cities' => [$center->id], 'search_radius' => 20,
        ])->assertOk()->assertJsonPath('data.search_origin', null);
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.1.id', $unknown->id)->assertJsonPath('data.2.id', $far->id);
    }

    public function test_directory_uses_numeric_experience_and_canonical_employment_overrides(): void
    {
        $employment = JobType::factory()->create();
        $candidate = $this->seeker();
        $hidden = $this->seeker();
        $hidden->settings()->create(['data' => ['profile_audience' => 'private']]);
        $legacy = ['job_type_ids' => [(string) $employment->id]];
        $profile = Profile::query()->create(['user_id' => $candidate->id, 'data' => [
            'experience_years' => '2.75', 'preferences' => $legacy,
        ]]);
        foreach ([$this->seeker()->id => '10', $this->seeker()->id => null, $hidden->id => '2.75'] as $user => $experience) {
            Profile::query()->create(['user_id' => $user, 'data' => [
                'experience_years' => $experience, 'preferences' => $legacy,
            ]]);
        }

        Sanctum::actingAs($this->employer());
        $search = '/api/v1/employer/candidate-search?'.http_build_query([
            'experience' => 2.7, 'experience_max' => 2.9, 'employment_type_id' => $employment->id,
        ]);
        $this->getJson($search)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $candidate->id)
            ->assertJsonMissingPath('data.0.profile.directory_employment_types');

        $profile->update(['data' => [...$profile->data, 'job_preferences' => ['preferred_employment_types' => null]]]);
        $this->getJson($search)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_recommendations_order_by_the_sum_of_matching_signals(): void
    {
        $type = JobType::factory()->create();
        $category = Category::factory()->create();
        $titleMatch = $this->job('Platform architect', null);
        $combinedMatch = $this->job('Infrastructure engineer', ['work_format' => 'remote'], [
            'job_type_id' => $type->id, 'category_id' => $category->id,
        ]);

        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Platform architect', 'desired_categories' => [$category->id],
            'preferred_employment_types' => [$type->id], 'remote_work_preference' => 'preferred',
        ])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $combinedMatch->id)->assertJsonPath('data.1.id', $titleMatch->id)
            ->assertJsonMissingPath('data.0.preference_score');
    }

    public function test_radius_crosses_the_antimeridian_and_uses_updated_job_coordinates(): void
    {
        $near = $this->job('Engineer across the antimeridian', ['location' => ['latitude' => 0, 'longitude' => -179.99]], [
            'published_at' => now()->subDay(),
        ]);
        $far = $this->job('Engineer farther away', ['location' => ['latitude' => 0, 'longitude' => -178]], [
            'published_at' => now()->subDays(2),
        ]);
        $unknown = $this->job('Engineer without a location', null, ['published_at' => now()->subDays(3)]);
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', [
            'desired_job_title' => 'Engineer', 'search_radius' => 20,
            'search_origin' => ['latitude' => 0, 'longitude' => 179.99],
        ])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('data.0.id', $near->id)
            ->assertJsonPath('data.1.id', $unknown->id)->assertJsonPath('data.2.id', $far->id);

        $near->jobFormDetails()->firstOrFail()->update(['data' => ['location' => ['latitude' => 0, 'longitude' => -177]]]);
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('data.0.id', $unknown->id)
            ->assertJsonPath('data.1.id', $near->id)->assertJsonPath('data.2.id', $far->id);
    }

    private function job(string $title, ?array $form, array $attributes = []): JobListing
    {
        $job = JobListing::factory()->create(['title' => $title, 'status' => 'active', ...$attributes]);
        if ($form !== null) {
            JobFormDetails::query()->create(['job_id' => $job->id, 'data' => $form]);
        }

        return $job;
    }

    private function reference(string $kind, string $code, string $name, ?int $parent = null): int
    {
        return ReferenceEntry::query()->forceCreate([
            'kind' => $kind, 'code' => $code, 'name' => $name, 'parent_id' => $parent,
            'active' => true,
        ])->getKey();
    }
}
