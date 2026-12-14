<?php

namespace App\Http\Resources\CandidateProfiles\Candidate;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class WorkPreferencesResource extends UnwrappedResource
{
    public function __construct(array $preferences, private readonly array $places)
    {
        parent::__construct($preferences);
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => Arr::only($this->resource, [
                'desired_job_title', 'desired_categories', 'desired_subcategory_codes', 'desired_profession_codes', 'preferred_industries', 'preferred_countries',
                'preferred_regions', 'preferred_cities', 'search_radius', 'search_origin',
                'preferred_employment_types', 'preferred_work_modes', 'preferred_contract_types', 'preferred_schedule',
                'expected_salary_min', 'expected_salary_max', 'expected_salary_currency', 'expected_salary_period',
                'expected_salary_tax_type', 'availability_date', 'notice_period', 'willing_to_relocate',
                'willing_to_travel', 'remote_work_preference', 'job_search_status',
            ]),
            // These are lookups by country code or record ID, including numeric keys.
            'places' => array_map(static fn (array $places): array|object => $places === [] ? [] : (object) $places,
                Arr::only($this->places, ['countries', 'regions', 'cities'])),
        ];
    }
}
