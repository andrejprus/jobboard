<?php

namespace App\Http\Resources\Candidates;

use App\Services\CandidateProfiles\ProfileAssets;
use Illuminate\Support\Arr;

abstract class CandidateDetailResource extends CandidateDirectoryResource
{
    private const ENTRY_FIELDS = [
        'work' => [
            'company', 'position', 'job_type_id', 'country', 'city', 'starts_at', 'ends_at', 'current',
            'description', 'description_document', 'duties', 'duties_document', 'achievements', 'achievements_document', 'technologies', 'skill_ids',
        ],
        'education' => [
            'institution', 'specialty', 'education_level', 'country', 'city', 'starts_at', 'ends_at', 'ongoing', 'qualification',
            'description', 'description_document',
        ],
        'certificate' => ['name', 'issuer', 'issued_at', 'expires_at', 'does_not_expire', 'verification_url'],
        'language' => ['language', 'language_code', 'proficiency', 'speaking', 'writing', 'reading', 'listening', 'certified'],
        'skill' => ['skill_id', 'proficiency', 'years', 'last_used_at', 'proof_url'],
    ];

    protected function details(string $audience, ?int $companyId): array
    {
        return [
            'history' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => isset(self::ENTRY_FIELDS[$entry->type]))
                ->sortBy(fn ($entry) => [$entry->sort_order ?? PHP_INT_MAX, $entry->id])
                ->map(fn ($entry) => ['id' => $entry->id, 'type' => $entry->type, ...Arr::only($entry->data, self::ENTRY_FIELDS[$entry->type])])
                ->values()->all(), []),
            'portfolio' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => $entry->type === 'portfolio')
                ->map(fn ($entry) => ProfileAssets::portfolioProjection($entry, $audience, $companyId))
                ->values()->all(), []),
        ];
    }

    protected function contacts(array $profile, bool $employer): array
    {
        $fields = $employer ? array_intersect(
            ['website', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'],
            (array) ($this->settings()['visible_contacts'] ?? []),
        ) : [];

        if ($this->allowsField('phone')) {
            $fields[] = 'phone';
        }
        if ($this->allowsField('portfolio')) {
            $settings = $this->settings();
            $visibility = $settings['field_visibility']['portfolio'] ?? 'inherit';
            if ($visibility !== 'inherit' || ($employer && in_array('portfolio', (array) ($settings['visible_contacts'] ?? []), true))) {
                $fields[] = 'portfolio';
            }
        }

        return Arr::only($profile, $fields);
    }

    protected function preferences(array $profile, bool $salaryOnly = false): array
    {
        $preferences = Arr::only(is_array($profile['preferences'] ?? null) ? $profile['preferences'] : $profile, [
            'desired_positions', 'category_ids', 'industries', 'countries', 'cities', 'radius_km',
            'job_type_ids', 'work_formats', 'schedule', 'minimum_salary', 'desired_salary',
            'currency', 'salary_period', 'travel', 'relocate', 'available_from',
        ]);
        $stored = $profile['job_preferences'] ?? [];
        foreach ([
            'desired_categories' => 'category_ids', 'preferred_work_modes' => 'work_formats',
            'expected_salary_min' => 'minimum_salary', 'expected_salary_max' => 'desired_salary',
            'expected_salary_currency' => 'currency', 'expected_salary_period' => 'salary_period',
            'availability_date' => 'available_from', 'preferred_schedule' => 'schedule',
            'willing_to_relocate' => 'relocate', 'willing_to_travel' => 'travel',
        ] as $source => $target) {
            if (array_key_exists($source, $stored)) {
                $preferences[$target] = $stored[$source];
            }
        }
        if (array_key_exists('desired_job_title', $stored)) {
            $preferences['desired_positions'] = array_values(array_filter([$stored['desired_job_title']]));
        }

        $salary = ['minimum_salary', 'desired_salary', 'currency', 'salary_period'];
        if (! $this->allowsField('salary_expectations')) {
            return $salaryOnly ? [] : Arr::except($preferences, $salary);
        }

        return $salaryOnly ? Arr::only($preferences, $salary) : $preferences;
    }
}
