<?php

namespace App\Http\Requests\Users;

use App\Data\Users\ManagedAccountFields;
use App\Models\Geography\Country;
use App\Models\Settings\PlatformSetting;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\Fields;
use App\Rules\Identity\SupportedLocale;
use App\Rules\ValidCurrencyAmount;
use App\Services\Audit\AuditLogger;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Identity\AccountEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class ManagedUserRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('country_code'))) {
            $this->merge(['country_code' => strtoupper(trim($this->input('country_code')))]);
        }
        if (is_string($this->input('email'))) {
            $this->merge(['email' => AccountEmail::normalize($this->input('email'))]);
        }
        if (is_string($phone = $this->input('profile.phone'))) {
            $this->merge(['profile' => [...$this->input('profile'), 'phone' => preg_replace('/[\s().-]/u', '', $phone)]]);
        }
    }

    public function rules(): array
    {
        $profile = Arr::except(ProfileSchema::profileRules($this->exists('profile.headline')
            ? PlatformSetting::candidateHeadlineMax() : PlatformSetting::CANDIDATE_HEADLINE_MAX),
            ['first_name', 'last_name', 'avatar', 'country', 'city', 'country_code', 'locale']);

        return [
            'first_name' => Fields::text(100)->required(),
            'last_name' => Fields::text(100)->required(),
            'email' => Fields::email()->sometimes()->required()->rule('prohibits:role,admin_level,is_admin'),
            'preferred_locale' => Fields::text(SupportedLocale::MAX_LENGTH)->nullable()->bail()->rule(SupportedLocale::rule()),
            'country_code' => Fields::countryCode()->nullable()->bail()->exists(Country::class, 'code',
                fn (Exists $rule) => $rule->where('is_active', true)),
            'profile' => FluentRule::array(ProfileSchema::fieldNames($profile))->children($profile),
            'justification' => Fields::text(AuditLogger::MAX_JUSTIFICATION_LENGTH)
                ->min(AuditLogger::MIN_JUSTIFICATION_LENGTH)->nullable(),
            'role' => FluentRule::field()->prohibited(),
            'is_admin' => FluentRule::field()->prohibited(),
            'admin_level' => FluentRule::field()->prohibited(),
            'email_verified_at' => FluentRule::field()->prohibited(),
            'marketing_opt_in' => FluentRule::field()->prohibited(),
            'terms_accepted_at' => FluentRule::field()->prohibited(),
            'password' => FluentRule::field()->prohibited(),
            'blocked_at' => FluentRule::field()->prohibited(),
            'account_deleted_at' => FluentRule::field()->prohibited(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $user = $this->route('user');
            if ($user instanceof User && $this->filled('email') && ! $validator->errors()->has('email')
                && AccountEmail::query($this->input('email'))->whereKeyNot($user->getKey())->exists()) {
                $validator->errors()->add('email', __('jobboard_validation.duplicate_email'));
            }

            if ($validator->errors()->isNotEmpty() || ! $this->has('profile')) {
                return;
            }
            $data = $validator->validated()['profile'];
            $stored = $user instanceof User && $user->isSeeker() ? $user->careerProfile()->value('data') ?? [] : [];
            if ($user instanceof User && array_intersect(array_keys($data), ManagedAccountFields::CONTACTS)
                && ! $this->filled('justification')) {
                $validator->errors()->add('justification', __('validation.required', ['attribute' => __('validation.attributes.justification')]));
            }
            $errors = [
                ...ProfileTaxonomy::catalogErrors($data, ProfileSchema::PROFILE_CATALOGS),
                ...ProfileTaxonomy::referenceErrors($data, ProfileSchema::PROFESSIONAL_REFERENCES, $stored, $validator),
            ];
            foreach ($errors as $key => $message) {
                $validator->errors()->add('profile.'.$key, $message);
            }

            // Currency validation in the candidate form uses a relative field path.
            if (isset($data['preferences'])) {
                $preferences = array_replace($stored['preferences'] ?? [], $data['preferences']);
                $salaries = validator($preferences, [
                    'minimum_salary' => ['nullable', new ValidCurrencyAmount('currency')],
                    'desired_salary' => ['nullable', new ValidCurrencyAmount('currency')],
                ]);
                foreach ($salaries->errors()->messages() as $key => $messages) {
                    $validator->errors()->add('profile.preferences.'.$key, $messages[0]);
                }
            }
        }];
    }

    public function fields(): ManagedAccountFields
    {
        $data = $this->validated();
        if (isset($data['profile'])) {
            $profile = $data['profile'];
            if (isset($profile['industry_ids'])) {
                $profile['industry_ids'] = array_map(intval(...), $profile['industry_ids']);
            }
            $data['profile'] = RichTextDocument::withPlainFields($profile, ProfileSchema::PROFILE_NARRATIVE_LIMITS, 'profile.');
        }

        return new ManagedAccountFields($data);
    }
}
