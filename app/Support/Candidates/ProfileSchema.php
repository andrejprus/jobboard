<?php

namespace App\Support\Candidates;

final class ProfileSchema
{
    public const CONTACTS = ['phone', 'website', 'portfolio', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'];

    public const ENTRY_TYPES = ['work', 'education', 'certificate', 'language', 'skill', 'portfolio'];

    public static function profileRules(): array
    {
        $rules = [
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'avatar' => 'nullable|url:http,https|max:2000',
            'headline' => 'nullable|string|max:150',
            'about' => 'nullable|string|max:5000',
            'contact_email' => 'nullable|email:rfc|max:254',
            'country_code' => 'nullable|string|max:8',
            'region_id' => 'nullable|integer|min:1',
            'city_id' => 'nullable|integer|min:1',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:120',
            'locale' => 'nullable|string|regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/',
            'timezone' => 'nullable|timezone',
            'phone' => ['nullable', 'regex:/^\+[1-9][0-9]{6,14}$/'],
            'specialization' => 'nullable|string|max:150',
            'profession' => 'nullable|string|max:150',
            'qualification' => 'nullable|string|max:100',
            'experience_years' => 'nullable|numeric|min:0|max:100',
            'achievements' => 'nullable|string|max:4000',
            'recommendations' => 'nullable|string|max:4000',
            'other_links' => 'nullable|array|max:10',
            'other_links.*' => ['url:http,https', 'max:2000', ProfileInput::domain()],
        ];

        foreach (array_diff(self::CONTACTS, ['phone', 'other_links']) as $contact) {
            $domain = match ($contact) {
                'linkedin' => ProfileInput::domain('linkedin.com', 'www.linkedin.com'),
                'github' => ProfileInput::domain('github.com', 'www.github.com'),
                'gitlab' => ProfileInput::domain('gitlab.com', 'www.gitlab.com'),
                default => ProfileInput::domain(),
            };
            $rules[$contact] = ['nullable', 'url:http,https', 'max:2000', $domain];
        }

        foreach (['additional_professions', 'technologies', 'industries'] as $field) {
            $rules[$field] = 'nullable|array|max:30';
            $rules[$field.'.*'] = 'required|string|max:150';
        }

        $preferences = [
            'radius_km' => 'nullable|integer|min:0|max:1000',
            'minimum_salary' => 'nullable|numeric|min:0|max:1000000000',
            'desired_salary' => 'nullable|numeric|min:0|max:1000000000',
            'currency' => 'nullable|string|size:3|alpha:ascii',
            'salary_period' => 'nullable|in:hour,month,year',
            'schedule' => 'nullable|string|max:200',
            'travel' => 'nullable|boolean',
            'relocate' => 'nullable|boolean',
            'available_from' => 'nullable|date_format:Y-m-d',
            'category_ids' => 'nullable|array|max:30',
            'category_ids.*' => ['integer', 'distinct', ProfileTaxonomy::activeNative('categories', 'categories')],
            'job_type_ids' => 'nullable|array|max:30',
            'job_type_ids.*' => ['integer', 'distinct', ProfileTaxonomy::activeNative('job_types', 'employment_types')],
        ];

        foreach (['desired_positions', 'industries', 'countries', 'cities', 'work_formats'] as $field) {
            $preferences[$field] = 'nullable|array|max:30';
            $preferences[$field.'.*'] = 'required|string|max:150';
        }

        $keys = array_filter(array_keys($preferences), fn (string $key) => ! str_contains($key, '.'));
        $rules['preferences'] = 'array:'.implode(',', $keys);
        foreach ($preferences as $field => $rule) {
            $rules['preferences.'.$field] = $rule;
        }

        return $rules;
    }

    public static function entryRules(string $type): array
    {
        $place = [
            'country' => 'nullable|string|max:100', 'city' => 'nullable|string|max:120',
            'country_code' => 'nullable|string|max:8', 'region_id' => 'nullable|integer|min:1', 'city_id' => 'nullable|integer|min:1',
        ];
        $period = ['starts_at' => 'nullable|date_format:Y-m-d', 'ends_at' => 'nullable|date_format:Y-m-d'];
        $proficiency = 'nullable|in:A1,A2,B1,B2,C1,C2,native';
        $skills = ['skill_ids' => 'nullable|array|max:50', 'skill_ids.*' => ['integer', 'distinct', ProfileTaxonomy::activeNative('skills', 'skills')]];

        return match ($type) {
            'work' => [
                'position' => 'required|string|max:150',
                'company' => 'required|string|max:150',
                'job_type_id' => ['nullable', 'integer', ProfileTaxonomy::activeNative('job_types', 'employment_types')],
                'current' => 'nullable|boolean',
                'description' => 'nullable|string|max:5000',
                'duties' => 'nullable|string|max:5000',
                'achievements' => 'nullable|string|max:5000',
                'technologies' => 'nullable|array|max:30',
                'technologies.*' => 'required|string|max:150',
                ...$place,
                ...$period,
                'starts_at' => 'required|date_format:Y-m-d',
                ...$skills,
            ],
            'education' => [
                'institution' => 'required|string|max:200',
                'specialty' => 'nullable|string|max:150',
                'education_level' => 'nullable|string|max:150',
                'description' => 'nullable|string|max:5000',
                'qualification' => 'nullable|string|max:150',
                'ongoing' => 'nullable|boolean',
                'locale' => ['nullable', 'regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/'],
                ...$place,
                ...$period,
            ],
            'certificate' => [
                'name' => 'required|string|max:150',
                'issuer' => 'required|string|max:150',
                'issued_at' => 'nullable|date_format:Y-m-d',
                'expires_at' => 'nullable|date_format:Y-m-d',
                'does_not_expire' => 'nullable|boolean',
                'credential_id' => 'nullable|string|max:150',
                'verification_url' => ['nullable', 'url:http,https', 'max:2000', ProfileInput::domain()],
                'document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
                'remove_document' => 'sometimes|boolean',
            ],
            'language' => [
                'language' => 'required_without:language_code|nullable|string|max:100',
                'language_code' => ['nullable', 'regex:/^[a-z]{2,3}(-[a-z]{2,4})?$/'],
                'proficiency' => 'required|in:A1,A2,B1,B2,C1,C2,native',
                'speaking' => $proficiency,
                'writing' => $proficiency,
                'reading' => $proficiency,
                'listening' => $proficiency,
                'certified' => 'nullable|boolean',
                'certificate_id' => 'nullable|integer|min:1',
            ],
            'skill' => [
                'skill_id' => ['required', 'integer', ProfileTaxonomy::activeNative('skills', 'skills')],
                'proficiency' => 'nullable|string|max:100',
                'years' => 'nullable|numeric|min:0|max:100',
                'last_used_at' => 'nullable|date_format:Y-m-d|before_or_equal:today',
                'proof_url' => ['nullable', 'url:http,https', 'max:2000', ProfileInput::domain()],
                'certificate_id' => 'nullable|integer|min:1',
                'portfolio_id' => 'nullable|integer|min:1',
            ],
            'portfolio' => [
                'title' => 'required|string|max:150',
                'description' => 'nullable|string|max:5000',
                'project_url' => ['nullable', 'url:http,https', 'max:2000', ProfileInput::domain()],
                'repository_url' => ['nullable', 'url:http,https', 'max:2000', ProfileInput::domain()],
                'completed_at' => 'nullable|date_format:Y-m-d|before_or_equal:today',
                'visibility' => 'required|in:private,employers,public',
                'image' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:5120',
                'attachments' => 'nullable|array|max:8',
                'attachments.*' => 'file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
                'remove_image' => 'sometimes|boolean',
                'remove_asset_ids' => 'nullable|array|max:8',
                'remove_asset_ids.*' => 'required|uuid|distinct',
                ...$skills,
            ],
        };
    }
}
