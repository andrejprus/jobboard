<?php

namespace App\Services\Jobs;

use Illuminate\Support\Arr;

/** Convert feed evidence to canonical fields before staging, never persisting free-form requirements or contact details. */
final readonly class ExternalVacancyProjection
{
    private const PUBLIC_FACTS = [
        'employment_type', 'work_mode', 'schedule_type', 'contract_type', 'experience_level',
        'no_experience', 'experience_required', 'internship', 'relocation', 'visa_sponsorship', 'business_travel_required',
        'driving_license_required', 'driving_licenses', 'access_to_own_car', 'openings', 'weekly_hours', 'salary_type',
        'scope_min_percent', 'scope_max_percent', 'accommodation_provided', 'commute_paid', 'meals_provided',
    ];

    public function __construct(private ExternalReferenceMatcher $references) {}

    /** @param array<string,mixed> $row */
    public function encode(string $country, array $row): string
    {
        $facts = $row['facts'] ?? ExternalVacancyFacts::extract($country, $row);
        $text = trim($row['title'].' '.($facts['_text'] ?? $row['summary'] ?? ''));
        $links = $this->references->match($country, $facts, $text, $row['profession_id'] ?? null);
        $values = Arr::only($facts, self::PUBLIC_FACTS) + $links;

        return json_encode((object) $values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
