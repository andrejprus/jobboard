<?php

namespace App\Http\Requests\Account;

use App\Models\PlatformSetting;
use App\Rules\ValidLocationHierarchy;
use App\Support\Account\AccountEmail;
use App\Support\Account\Passwords;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PlatformSetting::get('registration_enabled');
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException(response()->json(['message' => 'Registration is currently closed.'], 403));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name')) && $this->route('signup_audience') === null) {
            $parts = preg_split('/\s+/u', trim($this->input('name')), 2) ?: [];
            $this->mergeIfMissing(['first_name' => $parts[0] ?? null, 'last_name' => $parts[1] ?? null]);
        }

        foreach ([
            'company_country' => 'company_country_code',
            'company_registration_number' => 'registration_number',
            'marketing_consent' => 'marketing_opt_in',
        ] as $field => $legacy) {
            if ($this->has($legacy)) {
                $this->mergeIfMissing([$field => $this->input($legacy)]);
            }
        }

        foreach (['email', 'country_code', 'company_country', 'work_email'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Str::lower(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $country = Rule::exists('countries', 'code')->where('is_active', true);
        foreach (['country_code', 'company_country'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtoupper($this->input($field))]);
            }
        }
        $rules = [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                'bail', 'required', 'email', 'max:255',
                function (string $attribute, string $value, Closure $fail): void {
                    if (AccountEmail::query($value)->exists()) {
                        $fail('An account already uses this email address.');
                    }
                },
            ],
            'password' => Passwords::rules(),
            'preferred_locale' => ['required', 'string', 'max:12', Rule::exists('managed_languages', 'code')->where('active', true)],
            'country_code' => ['required', 'string', 'size:2', 'alpha:ascii', $country],
            'region_id' => [$this->isEmployerRegistration() ? 'prohibited' : 'nullable', 'integer', 'min:1'],
            'city_id' => [$this->isEmployerRegistration() ? 'prohibited' : 'nullable', 'integer', 'min:1'],
            'terms_accepted' => ['required', 'accepted'],
            'marketing_consent' => ['sometimes', 'boolean'],
        ];
        if ($this->route('signup_audience') === null) {
            $rules['role'] = ['required', Rule::in(['seeker', 'employer'])];
        }
        if ($this->isEmployerRegistration()) {
            $rules += [
                'company_name' => ['required', 'string', 'max:150'],
                'company_country' => ['required', 'string', 'size:2', 'alpha:ascii', $country],
                'company_region_id' => ['nullable', 'integer', 'min:1'],
                'company_city_id' => ['nullable', 'integer', 'min:1'],
                'company_registration_number' => ['nullable', 'string', 'max:64', 'regex:/^[\pL\pN][\pL\pN .\/-]{0,63}$/u'],
                'work_email' => ['nullable', 'string', 'email', 'max:255'],
                'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9][0-9 ()-]{5,30}[0-9]$/'],
            ];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $prefix = $this->isEmployerRegistration() ? 'company_' : '';
            $place = ValidLocationHierarchy::check(
                $this->input($prefix === '' ? 'country_code' : 'company_country'),
                $this->input($prefix.'region_id'), $this->input($prefix.'city_id'),
            );
            foreach ($place['errors'] as $field => $message) {
                $validator->errors()->add($prefix.$field, $message);
            }
        }];
    }

    public function isEmployerRegistration(): bool
    {
        return ($this->route('signup_audience') ?? $this->input('role')) === 'employer';
    }
}
