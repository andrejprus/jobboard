<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\Fields;
use App\Rules\Identity\SupportedLocale;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\HasFluentRules;

class UpdateProfileRequest extends FormRequest
{
    use HasFluentRules;

    private bool $strictLocale = false;

    public function authorize(): bool
    {
        return $this->user()->can('profile.own');
    }

    protected function prepareForValidation(): void
    {
        $this->strictLocale = $this->exists('preferred_locale');
        $this->replace(ProfileInput::profile($this->all()));
    }

    public function rules(): array
    {
        $rules = ProfileSchema::profileRules();
        if ($this->strictLocale) {
            $rules['locale'] = Fields::text(12)->nullable()->bail()->rule(SupportedLocale::rule());
        }

        return $rules;
    }

    public function after(): array
    {
        return [static function (\Illuminate\Validation\Validator $validator): void {
            foreach (ProfileTaxonomy::catalogErrors($validator->getData(), ProfileSchema::PROFILE_CATALOGS, $validator) as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        }];
    }

    protected function failedValidation(Validator $validator): never
    {
        throw ValidationException::withMessages(ProfileInput::profileErrors($validator->errors()->toArray()));
    }
}
