<?php

namespace App\Http\Resources\Candidates;

use App\Enums\Identity\UserRole;
use App\Services\CandidateProfiles\ProfileAssets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

abstract class CandidateDirectoryResource extends JsonResource
{
    private const PROFESSIONAL_FIELDS = [
        'headline', 'about', 'country', 'city', 'specialization', 'profession',
        'additional_professions', 'qualification', 'experience_years', 'industries',
        'technologies', 'achievements', 'recommendations', 'avatar', 'avatar_url',
    ];

    private const PROFESSIONAL_DOCUMENTS = ['about_document', 'achievements_document', 'recommendations_document'];

    protected function summary(array $profile, string $audience, ?int $companyId, bool $includeDocuments = false): array
    {
        unset($profile['avatar'], $profile['avatar_url']);
        if ($this->allowsField('avatar')) {
            $avatar = ProfileAssets::avatarUrl($this->profileData(), $this->id, $audience, $companyId,
                $this->is_demo && $this->avatar_asset_id !== null);
            $profile['avatar'] = $profile['avatar_url'] = $avatar;
        }
        if (! $this->allowsField('work_history')) {
            unset($profile['experience_years']);
        }
        $countryCode = $profile['country_code'] ?? null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => UserRole::Seeker->value,
            'country_code' => $this->when(! empty($profile['country']) && is_string($countryCode) && $countryCode !== '', $countryCode),
            'profile' => Arr::only($profile, $includeDocuments ? [...self::PROFESSIONAL_FIELDS, ...self::PROFESSIONAL_DOCUMENTS] : self::PROFESSIONAL_FIELDS),
            'skills' => $this->whenLoaded('skills', fn ($skills) => $skills->map->only(['id', 'name'])->values()->all(), []),
        ];
    }

    protected function profileData(): array
    {
        return $this->whenLoaded('careerProfile', fn ($profile) => $profile->data, []) ?? [];
    }

    protected function settings(): array
    {
        return $this->whenLoaded('settings', fn ($settings) => $settings->data, []) ?? [];
    }

    protected function allowsField(string $field): bool
    {
        return in_array($field, $this->whenLoaded('visibleFields', default: []), true);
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

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
