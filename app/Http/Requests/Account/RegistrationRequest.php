<?php

namespace App\Http\Requests\Account;

use App\Models\PlatformSetting;
use App\Support\Account\AccountEmail;
use App\Support\Account\Passwords;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return PlatformSetting::get('registration_enabled');
    }

    protected function failedAuthorization(): never
    {
        abort(403, 'Registration is currently closed.');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name')) && $this->route('signup_audience') === null) {
            $parts = preg_split('/\s+/u', trim($this->input('name')), 2) ?: [];
            $this->mergeIfMissing(['first_name' => $parts[0] ?? null, 'last_name' => $parts[1] ?? null]);
        }

        foreach (['email', 'country_code', 'company_country_code'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => Str::lower(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $country = Rule::exists('reference_entries', 'code')->where('kind', 'countries')->where('active', true);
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
            'terms_accepted' => ['required', 'accepted'],
            'marketing_opt_in' => ['sometimes', 'boolean'],
        ];
        if ($this->route('signup_audience') === null) {
            $rules['role'] = ['required', Rule::in(['seeker', 'employer'])];
        }
        if ($this->isEmployerRegistration()) {
            $rules += [
                'company_name' => ['required', 'string', 'max:150'],
                'company_country_code' => ['required', 'string', 'size:2', 'alpha:ascii', $country],
                'registration_number' => ['required', 'string', 'max:64', 'regex:/^[\pL\pN][\pL\pN .\/-]{0,63}$/u'],
                'phone' => ['required', 'string', 'max:32', 'regex:/^\+?[0-9][0-9 ()-]{5,30}[0-9]$/'],
            ];
        }

        return $rules;
    }

    public function isEmployerRegistration(): bool
    {
        return ($this->route('signup_audience') ?? $this->input('role')) === 'employer';
    }
}
