<?php

namespace App\Http\Resources\Candidates;

use App\Services\CandidateProfiles\ProfileAssets;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class CandidateDirectoryResource extends JsonResource
{
    private const PROFESSIONAL_FIELDS = [
        'headline', 'about', 'country', 'city', 'specialization', 'profession',
        'additional_professions', 'qualification', 'experience_years', 'industries',
        'technologies', 'achievements', 'recommendations', 'avatar',
    ];

    private const CONTACT_FIELDS = [
        'phone', 'website', 'portfolio', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links',
    ];

    public function __construct(
        $resource,
        private readonly bool $employer = true,
        private readonly bool $detailed = false,
        private readonly ?int $companyId = null,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $settings = $this->resource->settings?->data ?? [];
        $profile = $this->resource->careerProfile?->data ?? [];
        $audience = $this->employer ? 'employer' : 'public';
        $profile['avatar'] = ProfileAssets::avatarUrl($profile, $this->id, $audience, $this->companyId);
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'role' => 'seeker',
            'profile' => Arr::only($profile, self::PROFESSIONAL_FIELDS),
            'skills' => $this->skills->map->only(['id', 'name'])->values()->all(),
        ];

        if ($this->employer && ($settings['show_contact_to_employers'] ?? false)) {
            $data['email'] = $profile['contact_email'] ?? $this->email;
        }
        if ($this->employer && $this->detailed) {
            $data['contacts'] = Arr::only($profile, array_intersect(self::CONTACT_FIELDS, (array) ($settings['visible_contacts'] ?? [])));
            $data['interactions'] = $this->whenLoaded('companyApplications', fn () => $this->resource->companyApplications
                ->map(fn ($application) => [
                    'id' => $application->id,
                    'job_id' => $application->job_id,
                    'job_title' => $application->job->title,
                    'status' => $application->withdrawn_at ? 'withdrawn' : $application->status,
                    'created_at' => $application->created_at?->toIso8601String(),
                ]));
            $data['preferences'] = Arr::only(is_array($profile['preferences'] ?? null) ? $profile['preferences'] : $profile, [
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
                    $data['preferences'][$target] = $stored[$source];
                }
            }
            if (array_key_exists('desired_job_title', $stored)) {
                $data['preferences']['desired_positions'] = array_values(array_filter([$stored['desired_job_title']]));
            }
        }
        if ($this->detailed) {
            $fields = [
                'work' => ['company', 'position', 'job_type_id', 'country', 'city', 'starts_at', 'ends_at', 'current', 'description', 'duties', 'achievements', 'technologies', 'skill_ids'],
                'education' => ['institution', 'specialty', 'education_level', 'country', 'city', 'starts_at', 'ends_at', 'ongoing', 'qualification', 'description'],
                'certificate' => ['name', 'issuer', 'issued_at', 'expires_at', 'does_not_expire', 'verification_url'],
                'language' => ['language', 'language_code', 'proficiency', 'speaking', 'writing', 'reading', 'listening', 'certified'],
                'skill' => ['skill_id', 'proficiency', 'years', 'last_used_at', 'proof_url'],
            ];
            $data['history'] = $this->resource->careerEntries
                ->filter(fn ($entry) => isset($fields[$entry->type]) && ($entry->type !== 'work' || ($settings['show_work_history'] ?? true)))
                ->sortBy(fn ($entry) => [$entry->sort_order ?? PHP_INT_MAX, $entry->id])
                ->map(fn ($entry) => ['id' => $entry->id, 'type' => $entry->type, ...Arr::only($entry->data, $fields[$entry->type])])
                ->values()->all();
            $visibility = $this->employer ? ['public', 'employers'] : ['public'];
            $data['portfolio'] = $this->resource->careerEntries
                ->filter(fn ($entry) => $entry->type === 'portfolio' && in_array($entry->data['visibility'] ?? 'private', $visibility, true))
                ->map(fn ($entry) => ProfileAssets::portfolioProjection($entry, $audience, $this->companyId))
                ->values()->all();
        }
        if ($this->resource->relationLoaded('matchEvidence')) {
            $data['matching'] = $this->resource->getRelation('matchEvidence');
        }
        if (isset($this->resource->skills_count)) {
            $data['skills_count'] = (int) $this->resource->skills_count;
        }

        return $data;
    }
}
