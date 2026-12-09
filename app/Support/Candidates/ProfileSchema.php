<?php

namespace App\Support\Candidates;

final class ProfileSchema
{
    public const CONTACTS = ['phone', 'website', 'portfolio', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'];

    public const ENTRY_TYPES = ['work', 'education', 'certificate', 'language', 'skill'];

    public static function profileRules(): array
    {
        $rules = [
            'first_name' => 'nullable|string|max:100',
            'last_name' => 'nullable|string|max:100',
            'avatar' => 'nullable|url:http,https|max:2000',
            'headline' => 'nullable|string|max:150',
            'about' => 'nullable|string|max:4000',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:120',
            'locale' => 'nullable|string|regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/',
            'timezone' => 'nullable|timezone',
            'phone' => 'nullable|string|max:50',
            'specialization' => 'nullable|string|max:150',
            'profession' => 'nullable|string|max:150',
            'qualification' => 'nullable|string|max:100',
            'experience_years' => 'nullable|numeric|min:0|max:100',
            'achievements' => 'nullable|string|max:4000',
            'recommendations' => 'nullable|string|max:4000',
            'other_links' => 'nullable|array|max:10',
            'other_links.*' => 'url:http,https|max:2000',
        ];

        foreach (array_diff(self::CONTACTS, ['phone', 'other_links']) as $contact) {
            $rules[$contact] = 'nullable|url:http,https|max:2000';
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
            'category_ids.*' => 'integer|distinct|exists:categories,id',
            'job_type_ids' => 'nullable|array|max:30',
            'job_type_ids.*' => 'integer|distinct|exists:job_types,id',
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
        $place = ['country' => 'nullable|string|max:100', 'city' => 'nullable|string|max:120'];
        $period = ['starts_at' => 'nullable|date_format:Y-m-d', 'ends_at' => 'nullable|date_format:Y-m-d|after_or_equal:starts_at'];
        $proficiency = 'nullable|in:A1,A2,B1,B2,C1,C2,native';

        return match ($type) {
            'work' => [
                'position' => 'required|string|max:150',
                'company' => 'required|string|max:150',
                'job_type_id' => 'nullable|integer|exists:job_types,id',
                'current' => 'nullable|boolean',
                'duties' => 'nullable|string|max:4000',
                'achievements' => 'nullable|string|max:4000',
                'technologies' => 'nullable|array|max:30',
                'technologies.*' => 'required|string|max:150',
                'skill_ids' => 'nullable|array|max:50',
                'skill_ids.*' => 'integer|distinct|exists:skills,id',
                ...$place,
                ...$period,
            ],
            'education' => [
                'institution' => 'required|string|max:150',
                'specialty' => 'nullable|string|max:150',
                'education_level' => 'nullable|string|max:150',
                'description' => 'nullable|string|max:4000',
                'qualification' => 'nullable|string|max:150',
                ...$place,
                ...$period,
            ],
            'certificate' => [
                'name' => 'required|string|max:150',
                'issuer' => 'required|string|max:150',
                'issued_at' => 'nullable|date_format:Y-m-d',
                'expires_at' => 'nullable|date_format:Y-m-d|after_or_equal:issued_at',
                'credential_id' => 'nullable|string|max:150',
                'verification_url' => 'nullable|url:http,https|max:2000',
                'document' => 'nullable|file|mimes:pdf|max:5120',
            ],
            'language' => [
                'language' => 'required|string|max:100',
                'proficiency' => 'required|in:A1,A2,B1,B2,C1,C2,native',
                'speaking' => $proficiency,
                'writing' => $proficiency,
                'reading' => $proficiency,
                'listening' => $proficiency,
                'certified' => 'nullable|boolean',
            ],
            'skill' => [
                'skill_id' => 'required|integer|exists:skills,id',
                'proficiency' => 'nullable|string|max:100',
                'years' => 'nullable|numeric|min:0|max:100',
                'last_used_at' => 'nullable|date_format:Y-m-d|before_or_equal:today',
                'proof_url' => 'nullable|url:http,https|max:2000',
            ],
        };
    }
}
