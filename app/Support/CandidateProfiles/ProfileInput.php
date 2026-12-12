<?php

namespace App\Support\CandidateProfiles;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ProfileInput
{
    private const PROFILE_ALIASES = [
        'professional_summary' => 'about', 'professional_summary_document' => 'about_document',
        'preferred_locale' => 'locale', 'email' => 'contact_email',
        'website_url' => 'website', 'portfolio_url' => 'portfolio', 'linkedin_url' => 'linkedin',
        'github_url' => 'github', 'gitlab_url' => 'gitlab', 'additional_professional_links' => 'other_links',
    ];

    private const ENTRY_ALIASES = [
        'work' => [
            'company_name' => 'company', 'job_title' => 'position', 'employment_type_id' => 'job_type_id',
            'employment_type' => 'job_type_id', 'skills' => 'skill_ids',
            'start_date' => 'starts_at', 'end_date' => 'ends_at', 'currently_working' => 'current', 'responsibilities' => 'duties',
            'responsibilities_document' => 'duties_document',
        ],
        'education' => [
            'institution_name' => 'institution', 'degree' => 'education_level', 'field_of_study' => 'specialty', 'start_date' => 'starts_at',
            'end_date' => 'ends_at', 'currently_studying' => 'ongoing', 'language_code' => 'locale',
        ],
        'certificate' => ['issue_date' => 'issued_at', 'expiration_date' => 'expires_at', 'credential_url' => 'verification_url', 'certificate_file' => 'document'],
        'language' => [
            'overall_level' => 'proficiency', 'proficiency_level' => 'proficiency', 'speaking_level' => 'speaking',
            'writing_level' => 'writing', 'reading_level' => 'reading', 'listening_level' => 'listening',
        ],
        'skill' => ['level' => 'proficiency', 'proficiency_level' => 'proficiency', 'years_of_experience' => 'years'],
        'portfolio' => ['skills' => 'skill_ids'],
    ];

    public static function profile(array $input): array
    {
        $input = self::aliases($input, self::PROFILE_ALIASES);
        if (isset($input['phone']) && is_string($input['phone'])) {
            $input['phone'] = preg_replace('/[\s().-]/u', '', $input['phone']);
        }
        if (isset($input['country_code']) && is_string($input['country_code'])) {
            $input['country_code'] = mb_strtolower($input['country_code']);
        }

        return $input;
    }

    public static function profileProjection(array $data): array
    {
        $data = Arr::except($data, ['avatar_path', 'avatar_mime', 'timezone', 'cover_file', 'cover_url']);
        foreach (self::PROFILE_ALIASES as $external => $internal) {
            if (array_key_exists($internal, $data)) {
                $data[$external] = $data[$internal];
            }
        }

        return $data;
    }

    public static function entry(string $type, array $data): array
    {
        $data = self::aliases($data, self::ENTRY_ALIASES[$type] ?? []);
        if ($type === 'work' && is_array($data['achievements'] ?? null)) {
            if (! array_key_exists('achievement_items', $data)) {
                $data['achievement_items'] = $data['achievements'];
            }
            unset($data['achievements']);
        }
        if ($type === 'skill') {
            if (! array_key_exists('last_used_at', $data) && array_key_exists('last_used_date', $data)) {
                $data['last_used_at'] = $data['last_used_date'];
            }
            foreach (ProfileEvidence::GROUPS as $group => [$legacy]) {
                if (! array_key_exists($group, $data) && array_key_exists($legacy, $data)) {
                    $data[$group] = $data[$legacy] === null ? [] : [$data[$legacy]];
                }
            }
        }
        foreach (['current', 'ongoing', 'does_not_expire', 'certified', 'remove_document', 'remove_image'] as $flag) {
            if (array_key_exists($flag, $data) && in_array($data[$flag], [true, false, 1, 0, '1', '0'], true)) {
                $data[$flag] = filter_var($data[$flag], FILTER_VALIDATE_BOOL);
            }
        }

        if (isset($data['language_code']) && is_string($data['language_code'])) {
            $data['language_code'] = mb_strtolower($data['language_code']);
        }

        return $data;
    }

    public static function entryProjection(string $type, array $data): array
    {
        $visible = Arr::except($data, ['document_path', 'document_name', 'document', 'attachment_files']);
        if ($type === 'work' && is_array($data['achievements_document'] ?? null)
            && ($items = WorkAchievements::items($data['achievements_document'])) !== null) {
            $visible['achievement_items'] = $items;
        }
        foreach (self::ENTRY_ALIASES[$type] ?? [] as $external => $internal) {
            if (array_key_exists($internal, $visible)) {
                $visible[$external] = $visible[$internal];
            }
        }
        if ($type === 'skill') {
            if (array_key_exists('last_used_at', $data)) {
                $visible['last_used_date'] = $data['last_used_at'];
            }
            foreach (ProfileEvidence::GROUPS as $group => [$legacy]) {
                $visible[$group] = ProfileEvidence::ids($data, $group, $legacy);
            }
        }

        return $visible;
    }

    public static function profileErrors(array $errors): array
    {
        $aliases = array_flip(self::PROFILE_ALIASES);
        foreach ($errors as $path => $messages) {
            $segments = explode('.', $path, 2);
            if (isset($aliases[$segments[0]])) {
                $segments[0] = $aliases[$segments[0]];
                $errors[implode('.', $segments)] = $messages;
            }
        }

        return $errors;
    }

    public static function entryErrors(string $type, array $errors): ValidationException
    {
        foreach ($errors as $path => $messages) {
            [$field, $suffix] = array_pad(explode('.', $path, 2), 2, null);
            foreach (array_keys(self::ENTRY_ALIASES[$type] ?? [], $field, true) as $alias) {
                $errors[$suffix === null ? $alias : $alias.'.'.$suffix] = $messages;
            }
            if ($type === 'skill' && isset(ProfileEvidence::GROUPS[$field])) {
                $errors[ProfileEvidence::GROUPS[$field][0]] ??= $messages;
            }
            if ($type === 'skill' && $field === 'last_used_at') {
                $errors['last_used_date'] = $messages;
            }
        }

        return ValidationException::withMessages($errors);
    }

    private static function aliases(array $input, array $aliases): array
    {
        foreach ($aliases as $external => $internal) {
            if (array_key_exists($external, $input)) {
                $input[$internal] = $input[$external];
                unset($input[$external]);
            }
        }

        return $input;
    }
}
