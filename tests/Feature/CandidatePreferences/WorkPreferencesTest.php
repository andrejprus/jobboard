<?php

namespace Tests\Feature\CandidatePreferences;

use App\Models\Candidate\Profile;
use App\Models\Category;
use App\Models\JobFormDetails;
use App\Models\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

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
    }

    public function test_location_hierarchy_and_salary_range_are_validated_across_partial_updates(): void
    {
        $candidate = $this->seeker();
        $lithuania = DB::table('reference_entries')->where(['kind' => 'countries', 'code' => 'lt'])->value('id');
        $latvia = DB::table('reference_entries')->where(['kind' => 'countries', 'code' => 'lv'])->value('id');
        $vilnius = $this->reference('regions', 'vilnius-region', 'Vilnius region', $lithuania);
        $riga = $this->reference('cities', 'riga', 'Riga', $latvia);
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
            'conditions' => ['starts_on' => '2027-05-01', 'travel_percent' => 0, 'schedule' => 'Flexible hours'],
        ]);
        $legacy = $this->job('Backend engineer without structured data', null);
        $mismatch = $this->job('Backend engineer with travel', [
            'work_format' => 'onsite',
            'salary' => ['min' => '1200.00', 'max' => '1700.00', 'period' => 'monthly', 'currency' => 'EUR', 'basis' => 'gross', 'visible' => true],
            'conditions' => ['starts_on' => '2027-01-01', 'travel_percent' => 60, 'schedule' => 'Night shifts'],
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
            'availability_date' => '2027-02-01',
            'willing_to_travel' => false,
        ])->assertOk();

        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.id', $match->id)
            ->assertJsonPath('data.1.id', $legacy->id)
            ->assertJsonPath('data.2.id', $mismatch->id);

        $this->patchJson(self::API.'/preferences', ['job_search_status' => 'temporarily_unavailable'])->assertOk();
        $this->getJson(self::API.'/recommendations')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_radius_filters_by_actual_distance_and_does_not_infer_missing_coordinates(): void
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

    private function job(string $title, ?array $form, array $attributes = []): JobListing
    {
        $job = JobListing::factory()->create(['title' => $title, 'status' => 'active', ...$attributes]);
        if ($form !== null) {
            JobFormDetails::query()->create(['job_id' => $job->id, 'data' => $form]);
        }

        return $job;
    }

    private function reference(string $kind, string $code, string $name, int $parent): int
    {
        return DB::table('reference_entries')->insertGetId([
            'kind' => $kind, 'code' => $code, 'name' => $name, 'parent_id' => $parent,
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
