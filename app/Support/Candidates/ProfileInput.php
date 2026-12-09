<?php

namespace App\Support\Candidates;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class ProfileInput
{
    private const PROFILE_ALIASES = ['professional_summary' => 'about', 'preferred_locale' => 'locale', 'email' => 'contact_email'];

    private const ENTRY_ALIASES = [
        'work' => [
            'company_name' => 'company', 'job_title' => 'position', 'employment_type_id' => 'job_type_id',
            'start_date' => 'starts_at', 'end_date' => 'ends_at', 'currently_working' => 'current', 'responsibilities' => 'duties',
        ],
        'education' => [
            'degree' => 'education_level', 'field_of_study' => 'specialty', 'start_date' => 'starts_at',
            'end_date' => 'ends_at', 'currently_studying' => 'ongoing', 'language_code' => 'locale',
        ],
        'certificate' => ['issue_date' => 'issued_at', 'expiration_date' => 'expires_at', 'credential_url' => 'verification_url'],
        'language' => ['overall_level' => 'proficiency'],
        'skill' => ['level' => 'proficiency', 'years_of_experience' => 'years', 'last_used_date' => 'last_used_at'],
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
        $data = Arr::except($data, ['avatar_path', 'avatar_mime']);
        foreach (array_diff_key(self::PROFILE_ALIASES, ['email' => 'email']) as $external => $internal) {
            if (array_key_exists($internal, $data)) {
                $data[$external] = $data[$internal];
            }
        }

        return $data;
    }

    public static function entry(string $type, array $data): array
    {
        $data = self::aliases($data, self::ENTRY_ALIASES[$type] ?? []);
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
        $visible = Arr::except($data, ['document_path', 'document_name', 'attachment_files']);
        foreach (self::ENTRY_ALIASES[$type] ?? [] as $external => $internal) {
            if (array_key_exists($internal, $visible)) {
                $visible[$external] = $visible[$internal];
            }
        }

        return $visible;
    }

    public static function profileErrors(array $errors): array
    {
        foreach (array_diff_key(self::PROFILE_ALIASES, ['email' => 'email']) as $external => $internal) {
            if (isset($errors[$internal])) {
                $errors[$external] = $errors[$internal];
            }
        }

        return $errors;
    }

    public static function entryErrors(string $type, array $errors): ValidationException
    {
        foreach (self::ENTRY_ALIASES[$type] ?? [] as $external => $internal) {
            if (isset($errors[$internal])) {
                $errors[$external] = $errors[$internal];
            }
        }

        return ValidationException::withMessages($errors);
    }

    public static function domain(string ...$hosts): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($hosts): void {
            $parts = is_string($value) ? parse_url($value) : false;
            if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || ($hosts !== [] && ! in_array(strtolower($parts['host']), $hosts, true))) {
                $fail($hosts === [] ? 'Enter a valid HTTP or HTTPS address.' : 'Enter an address on '.implode(' or ', $hosts).'.');
            }
        };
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
