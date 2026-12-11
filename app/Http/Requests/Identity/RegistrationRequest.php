<?php

namespace App\Http\Requests\Identity;

use App\Data\Identity\RegistrationData;
use App\Enums\Identity\Cabinet;
use App\Enums\Identity\UserRole;
use App\Http\Resources\Support\MessageResource;
use App\Models\Geography\Country;
use App\Models\Settings\PlatformSetting;
use App\Rules\Companies\ValidCompanyRegistrationNumber;
use App\Rules\Fields;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\Identity\SupportedLocale;
use App\Rules\ValidPhoneNumber;
use App\Services\Identity\Passwords;
use App\Support\Identity\AccountEmail;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class RegistrationRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return PlatformSetting::get('registration_enabled');
    }

    protected function failedAuthorization(): never
    {
        throw new HttpResponseException((new MessageResource(__('jobboard_validation.registration_closed')))
            ->response($this)->setStatusCode(403));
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
                $value = trim($this->input($field));
                $this->merge([$field => str_ends_with($field, 'country') || $field === 'country_code'
                    ? Str::upper($value) : Str::lower($value)]);
            }
        }
    }

    public function rules(): array
    {
        $country = fn () => Fields::countryCode()->bail()->exists(Country::class, 'code',
            fn (Exists $rule) => $rule->where('is_active', true));
        $rules = [
            'first_name' => Fields::text(100)->required(),
            'last_name' => Fields::text(100)->required(),
            'email' => Fields::email()->required()->bail()->rule(
                static function (string $attribute, string $value, Closure $fail): void {
                    if (AccountEmail::query($value)->exists()) {
                        $fail(__('jobboard_validation.duplicate_email'));
                    }
                }
            ),
            'password' => Passwords::rules(),
            'preferred_locale' => Fields::text(SupportedLocale::MAX_LENGTH)->required()->bail()->rule(SupportedLocale::rule()),
            'country_code' => $this->isEmployerRegistration() ? $country()->required() : $country()->nullable(),
            'region_id' => Fields::id()->nullable()->rule(Rule::prohibitedIf($this->isEmployerRegistration())),
            'city_id' => Fields::id()->nullable()->rule(Rule::prohibitedIf($this->isEmployerRegistration())),
            'terms_accepted' => FluentRule::field()->required()->rule('accepted'),
            'terms_version' => Fields::text(64)->nullable()->rule('regex:/^[a-f0-9]{64}$/D'),
            'marketing_consent' => FluentRule::boolean()->sometimes(),
        ];
        if ($this->route('signup_audience') === null) {
            $rules['role'] = FluentRule::enum(UserRole::class)->required();
        }
        if ($this->isEmployerRegistration()) {
            $rules += [
                'company_name' => Fields::text(150)->required(),
                'company_country' => $country()->required(),
                'company_region_id' => Fields::id()->nullable(),
                'company_city_id' => Fields::id()->nullable(),
                'company_registration_number' => Fields::text(64)->nullable()->bail()->rule(new ValidCompanyRegistrationNumber),
                'work_email' => Fields::email()->nullable()->rule('string'),
                'phone' => Fields::text(32)->nullable()->rule(new ValidPhoneNumber(
                    is_string($this->input('company_country')) ? $this->input('company_country') : null
                )),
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

            $input = $validator->validated();
            $prefix = $this->isEmployerRegistration() ? 'company_' : '';
            $region = $input[$prefix.'region_id'] ?? null;
            $city = $input[$prefix.'city_id'] ?? null;
            if ($region === null && $city === null) {
                return;
            }

            $place = ValidLocationHierarchy::check(
                $input[$prefix === '' ? 'country_code' : 'company_country'] ?? null, $region, $city,
            );
            foreach ($place['errors'] as $field => $message) {
                $validator->errors()->add($field === 'country' ? ($prefix === '' ? 'country_code' : 'company_country') : $prefix.$field, $message);
            }
        }];
    }

    public function isEmployerRegistration(): bool
    {
        $audience = $this->route('signup_audience');

        return $audience === null
            ? $this->input('role') === UserRole::Employer->value
            : $audience === Cabinet::Employer->value;
    }

    public function registration(): RegistrationData
    {
        $cabinet = $this->isEmployerRegistration() ? Cabinet::Employer : Cabinet::Candidate;

        return RegistrationData::fromValidated($this->validated(), $cabinet, $this->routeIs('auth.register.*'));
    }
}
